<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Agent\PoolTools;
use App\Application\Ports\Clock;
use App\Application\Ports\CodiAvailability;
use App\Application\Ports\EventPublisher;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\NotificationReader;
use App\Application\Ports\PaymentAccountProbe;
use App\Application\Ports\PaymentGateway;
use App\Application\Ports\PaymentLedger;
use App\Application\Ports\PaymentMatcher;
use App\Application\Ports\PaymentRequestRepository;
use App\Application\Ports\PoolRepository;
use App\Application\Ports\ServiceHealth;
use App\Application\Ports\SlotDirectory;
use App\Application\Ports\StrayPaymentRepository;
use App\Application\Ports\UnitOfWork;
use App\Application\Ports\WebhookInbox;
use App\Application\Reconciliation\RuleMatcher;
use App\Application\UseCases\AssistOrganizer;
use App\Application\UseCases\DiagnosePey;
use App\Application\UseCases\DraftDedication;
use App\Application\UseCases\HandlePaymentNotification;
use App\Application\UseCases\OpenPool;
use App\Application\UseCases\ReconcilePayments;
use App\Application\UseCases\RequestPayment;
use App\Domain\PaymentRequest;
use App\Infrastructure\Agent\ScriptedAgentModel;
use App\Infrastructure\Agent\ScriptedCardWriter;
use App\Infrastructure\Agent\ScriptedPaymentMatcher;
use App\Infrastructure\Events\LaravelEventPublisher;
use App\Infrastructure\Muse\MuseAgentModel;
use App\Infrastructure\Muse\MuseCardWriter;
use App\Infrastructure\Muse\MuseClient;
use App\Infrastructure\Muse\MusePaymentMatcher;
use App\Infrastructure\Persistence\DbPaymentLedger;
use App\Infrastructure\Persistence\DbPaymentRequestRepository;
use App\Infrastructure\Persistence\DbPoolRepository;
use App\Infrastructure\Persistence\DbSlotDirectory;
use App\Infrastructure\Persistence\DbStrayPaymentRepository;
use App\Infrastructure\Persistence\DbUnitOfWork;
use App\Infrastructure\Persistence\DbWebhookInbox;
use App\Infrastructure\Pey\CodiSwitch;
use App\Infrastructure\Pey\HttpWebhookDelivery;
use App\Infrastructure\Pey\NoAccountProbe;
use App\Infrastructure\Pey\ObservedPaymentGateway;
use App\Infrastructure\Pey\PeyAccountProbe;
use App\Infrastructure\Pey\PeyHttpGateway;
use App\Infrastructure\Pey\PeyNotificationReader;
use App\Infrastructure\Pey\PeySimulator;
use App\Infrastructure\Pey\StandardWebhooks;
use App\Infrastructure\Pey\WebhookDelivery;
use App\Infrastructure\System\CacheServiceHealth;
use App\Infrastructure\System\SystemClock;
use App\Infrastructure\System\UlidGenerator;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Raíz de composición: aquí, y solo aquí, se decide qué adaptador implementa cada puerto.
 * El dominio y la aplicación no saben si corren con Pey real o con el simulador.
 */
final class CuadraServiceProvider extends ServiceProvider
{
    /** Secreto SOLO para el simulador en desarrollo y pruebas (no protege dinero real). */
    public const string DEV_WEBHOOK_SECRET = 'whsec_Y3VhZHJhLXNpbXVsYWRvci1zb2xvLWRlc2Fycm9sbG8=';

    /**
     * Límites al pedir un cobro (ADR 0005): por IP (alto: en un restaurante o un foro muchos celulares
     * comparten red) y notificaciones al MISMO celular (nadie inunda de cobros el teléfono de otra
     * persona). La llave del celular es un HMAC: el número no queda en la caché.
     *
     * Vive en boot() y no en el callback `then:` de las rutas: con rutas en caché ese callback no corre
     * (lección de Telón, ADR 0015 de ese proyecto).
     *
     * @return list<Limit>
     */
    public static function payLimits(Request $request): array
    {
        $ip = (string) $request->ip();
        $limits = [Limit::perMinute(max(1, (int) config('cuadra.pay_rate_per_minute')))->by("pay:{$ip}")];
        $digits = substr((string) preg_replace('/\D+/', '', (string) $request->input('phone')), -10);
        if ($request->input('channel') === 'push' && strlen($digits) === 10) {
            $key = hash_hmac('sha256', $digits, (string) config('app.key'));
            $limits[] = Limit::perMinutes(10, max(1, (int) config('cuadra.push_per_phone_per_10_minutes')))
                ->by("phone:{$key}")
                ->response(fn () => response()->json(
                    ['error' => 'Ya enviamos varios cobros a ese celular. Espera unos minutos o paga con el QR.'],
                    429,
                ));
        }

        return $limits;
    }

    public function boot(): void
    {
        RateLimiter::for('payments', fn (Request $request): array => self::payLimits($request));
        RateLimiter::for('agent', fn (Request $request): Limit => Limit::perMinute(max(1, (int) config('cuadra.agent.rate_per_minute')))
            ->by('agent:'.$request->ip())
            ->response(fn () => response()->json(['error' => 'Muchos pedidos seguidos. Espera un minuto y vuelve a intentar.'], 429)));
    }

    public function register(): void
    {
        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->singleton(IdGenerator::class, UlidGenerator::class);
        $this->app->bind(ConnectionInterface::class, fn (Application $app) => $app->make('db')->connection());

        $this->app->bind(PoolRepository::class, DbPoolRepository::class);
        $this->app->bind(PaymentRequestRepository::class, DbPaymentRequestRepository::class);
        $this->app->bind(PaymentLedger::class, DbPaymentLedger::class);
        $this->app->bind(WebhookInbox::class, DbWebhookInbox::class);
        $this->app->bind(StrayPaymentRepository::class, DbStrayPaymentRepository::class);
        $this->app->bind(SlotDirectory::class, DbSlotDirectory::class);
        $this->app->bind(UnitOfWork::class, DbUnitOfWork::class);
        $this->app->bind(EventPublisher::class, LaravelEventPublisher::class);

        $this->app->singleton(StandardWebhooks::class, fn () => new StandardWebhooks(
            self::webhookSecret(),
            (int) config('cuadra.pey.webhook_tolerance_seconds'),
        ));
        $this->app->bind(NotificationReader::class, PeyNotificationReader::class);
        $this->app->bind(WebhookDelivery::class, fn (Application $app) => new HttpWebhookDelivery(
            $app->make(Http::class),
            self::simulatorWebhookUrl(),
        ));
        $this->app->singleton(ServiceHealth::class, CacheServiceHealth::class);
        $this->app->bind(CodiSwitch::class, fn (Application $app) => new CodiSwitch(
            (string) config('cuadra.pey.codi'),
            $app->make(ServiceHealth::class),
            $app->make(Clock::class),
            (int) config('cuadra.pey.codi_recheck_seconds'),
        ));
        $this->app->bind(CodiAvailability::class, CodiSwitch::class);
        $this->app->bind(PaymentAccountProbe::class, fn (Application $app) => self::isLive()
            ? new PeyAccountProbe(
                $app->make(Http::class),
                (string) config('cuadra.pey.base_url'),
                (string) config('cuadra.pey.api_key'),
                (int) config('cuadra.pey.timeout_seconds'),
            )
            : new NoAccountProbe);
        $this->app->bind(DiagnosePey::class, fn (Application $app) => new DiagnosePey(
            $app->make(PaymentAccountProbe::class),
            $app->make(ServiceHealth::class),
            self::isLive(),
            config('cuadra.pey.codi') === 'off',
            is_string(config('cuadra.pey.bank_account_id')) ? (string) config('cuadra.pey.bank_account_id') : null,
        ));
        $this->app->bind(PaymentGateway::class, fn (Application $app) => new ObservedPaymentGateway(
            self::isLive()
                ? new PeyHttpGateway(
                    $app->make(Http::class),
                    (string) config('cuadra.pey.base_url'),
                    (string) config('cuadra.pey.api_key'),
                    (int) config('cuadra.pey.timeout_seconds'),
                )
                : $app->make(PeySimulator::class),
            $app->make(ServiceHealth::class),
        ));

        // Agente (ADR 0008): Muse con respaldo guionado, o solo el guionado (sin red).
        $this->app->singleton(MuseClient::class, fn (Application $app) => new MuseClient(
            $app->make(Http::class),
            (string) config('cuadra.muse.api_key'),
            (string) config('cuadra.muse.base_url'),
            (string) config('cuadra.muse.model'),
            (string) config('cuadra.muse.reasoning_effort'),
            (float) config('cuadra.muse.timeout_seconds'),
        ));
        $this->app->bind(AssistOrganizer::class, fn (Application $app) => new AssistOrganizer(
            self::usesMuse() ? new MuseAgentModel($app->make(MuseClient::class)) : new ScriptedAgentModel,
            new ScriptedAgentModel,
            $app->make(PoolTools::class),
            max(1, (int) config('cuadra.agent.max_rounds')),
        ));
        // Conciliación (ADR 0010): Muse ordena candidatos reales; sin Muse, las mismas reglas.
        $this->app->bind(PaymentMatcher::class, fn (Application $app) => self::usesMuse()
            ? new MusePaymentMatcher($app->make(MuseClient::class))
            : new ScriptedPaymentMatcher(new RuleMatcher));

        $this->app->bind(DraftDedication::class, fn (Application $app) => new DraftDedication(
            $app->make(PoolRepository::class),
            self::usesMuse() ? new MuseCardWriter($app->make(MuseClient::class)) : new ScriptedCardWriter,
            new ScriptedCardWriter,
        ));

        // Escalares de configuración para los casos de uso (binding contextual).
        $this->app->when(RequestPayment::class)->needs('$chargeTtlSeconds')->giveConfig('cuadra.pey.charge_ttl_seconds');
        $this->app->when(RequestPayment::class)->needs('$publicUrl')->giveConfig('app.url');
        $this->app->when(OpenPool::class)->needs('$defaultHoldMinutes')->giveConfig('cuadra.hold_minutes');
        $this->app->when(HandlePaymentNotification::class)->needs('$confirmWithProvider')->giveConfig('cuadra.pey.confirm_with_provider');
        $this->app->when(ReconcilePayments::class)->needs('$graceSeconds')->giveConfig('cuadra.pey.reconcile_grace_seconds');
        $this->app->when(ReconcilePayments::class)->needs('$onError')->give(fn () => function (PaymentRequest $request, \Throwable $e): void {
            Log::warning('Conciliación falló', ['paymentRequestId' => $request->id, 'error' => $e->getMessage()]);
        });
    }

    public static function isLive(): bool
    {
        return config('cuadra.pey.mode') === 'live';
    }

    public static function usesMuse(): bool
    {
        return config('cuadra.agent.model') === 'muse';
    }

    /** Destino de los avisos del simulador: la red interna si se configuró, si no APP_URL. */
    public static function simulatorWebhookUrl(): string
    {
        $url = (string) config('cuadra.pey.simulator_webhook_url');

        return $url !== '' ? $url : rtrim((string) config('app.url'), '/').'/webhooks/pey';
    }

    public static function webhookSecret(): string
    {
        $secret = (string) config('cuadra.pey.webhook_secret');
        if ($secret === '' && self::isLive()) {
            throw new \RuntimeException('PEY_WEBHOOK_SECRET es obligatorio en modo live');
        }

        return $secret === '' ? self::DEV_WEBHOOK_SECRET : $secret;
    }
}
