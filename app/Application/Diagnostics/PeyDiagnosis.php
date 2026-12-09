<?php

declare(strict_types=1);

namespace App\Application\Diagnostics;

use App\Application\Errors\PaymentProviderError;

/**
 * Qué le falta a la cuenta de Pey para cobrar, en palabras de quien organiza (ADR 0013). Pura: recibe lo que se
 * sabe (resultado de los últimos cobros, si Pey acepta la key, estado de la cuenta bancaria) y no llama a nadie.
 *
 * En Pey, una API key cobra solo si está vinculada a una cuenta de pago: «stripe» (tarjeta) y/o «codi» (cuenta
 * bancaria registrada ante Banxico, unos 5 días hábiles). Ambas se crean en Finanzas y se vinculan en Desarrollador.
 */
/**
 * @phpstan-type Health array{ok: bool, kind: ?string, message: ?string, at: string}|null
 */
final readonly class PeyDiagnosis
{
    public const string OK = 'ok';

    public const string SIMULATOR = 'simulator';

    public const string KEY_REJECTED = 'key_rejected';

    public const string NO_PAYMENT_ACCOUNTS = 'no_payment_accounts';

    public const string CODI_PENDING = 'codi_pending';

    public const string CODI_ERROR = 'codi_error';

    public const string UNREACHABLE = 'unreachable';

    public const string UNTESTED = 'untested';

    /** @param list<string> $steps */
    public function __construct(
        public string $status,
        public string $title,
        public array $steps,
        /** ¿Se puede cobrar con tarjeta? null: no se sabe todavía. */
        public ?bool $card,
        /** ¿Se puede cobrar con CoDi? null: no se sabe todavía. */
        public ?bool $codi,
    ) {}

    /**
     * @param  Health  $lastCard  último cobro con liga de pago (tarjeta)
     * @param  Health  $lastCodi  último cobro CoDi (QR o aviso al celular)
     * @param  Health  $lastPey  última llamada a Pey de cualquier tipo (solo para saber si respondía)
     * @param  array{codiStatus: string, errorMessage: ?string}|null  $bankAccount
     */
    public static function from(bool $live, ?bool $keyAccepted, ?array $lastCard, ?array $lastCodi, ?array $lastPey, ?array $bankAccount, bool $codiOffByConfig): self
    {
        if (! $live) {
            return new self(self::SIMULATOR, 'Modo simulador: no se mueve dinero real.', [
                'Para cobrar de verdad: PEY_MODE=live con la API key y el whsec_ del webhook en el .env del servidor.',
            ], true, true);
        }
        if ($keyAccepted === false) {
            return new self(self::KEY_REJECTED, 'Pey no acepta la API key.', [
                'En portal.pey.mx → Desarrollador, revisa que la key exista y no esté revocada.',
                'Copia la key completa a PEY_API_KEY en el .env del servidor y corre deploy/deploy.sh --sync-env.',
            ], false, false);
        }

        $accountSaysNo = fn (?array $h): bool => $h !== null && ! $h['ok']
            && in_array($h['kind'], [PaymentProviderError::CODI_NOT_ENABLED, PaymentProviderError::PAYMENTS_NOT_ENABLED], true);
        $codiStatus = $bankAccount['codiStatus'] ?? null;
        $card = match (true) {
            $lastCard !== null && $lastCard['ok'] => true,
            $accountSaysNo($lastCard) => false,
            // Antes de anotar «card» aparte, el rechazo quedaba solo en «pey».
            $lastCard === null && $lastPey !== null && ! $lastPey['ok'] && $lastPey['kind'] === PaymentProviderError::PAYMENTS_NOT_ENABLED => false,
            default => null,
        };
        $codi = match (true) {
            $codiOffByConfig && $codiStatus !== 'ACTIVE' => false,
            $codiStatus === 'ACTIVE', $lastCodi !== null && $lastCodi['ok'] => true,
            $codiStatus !== null, $accountSaysNo($lastCodi) => false,
            default => null,
        };

        if ($card === false && $codi !== true) {
            return new self(self::NO_PAYMENT_ACCOUNTS, 'La API key no tiene una cuenta de pago vinculada: Pey no deja cobrar con tarjeta ni con CoDi.', [
                'En portal.pey.mx → Finanzas, crea una cuenta de pago «stripe» para cobrar con tarjeta (y una «codi» con tu cuenta bancaria; Banxico tarda unos 5 días hábiles).',
                'En portal.pey.mx → Desarrollador, vincula esas cuentas a la API key de Cuadra. Si el portal no deja editar la key, crea una nueva vinculada, ponla en PEY_API_KEY y registra otra vez el webhook (te dará otro whsec_ para PEY_WEBHOOK_SECRET).',
                'Después intenta un pago con tarjeta: este aviso se quita solo con el primer cobro que Pey acepte.',
            ], false, false);
        }
        if ($codiStatus === 'ERROR') {
            return new self(self::CODI_ERROR, 'Banxico rechazó el registro CoDi de la cuenta bancaria.', [
                'Motivo que da Pey: '.($bankAccount['errorMessage'] ?? 'sin detalle').'.',
                'Corrige los datos en portal.pey.mx → Finanzas o escribe a Pey. Mientras tanto, cobra con tarjeta (PEY_CODI=off).',
            ], $card, false);
        }
        if ($codi === false && ! $codiOffByConfig || in_array($codiStatus, ['PENDING', 'PROCESSING'], true)) {
            return new self(self::CODI_PENDING, 'CoDi todavía no está activo; se cobra con tarjeta.', [
                $codiStatus !== null
                    ? "La cuenta bancaria está en registro ante Banxico ({$codiStatus}); suele tardar unos 5 días hábiles."
                    : 'Pey dice que la key no tiene CoDi: vincula una cuenta de pago «codi» en portal.pey.mx → Desarrollador.',
                'Cuando esté activo, pon PEY_CODI=auto y corre deploy/deploy.sh --sync-env.',
            ], $card, false);
        }
        if ($keyAccepted === null && $lastPey !== null && ! $lastPey['ok'] && $lastPey['kind'] === PaymentProviderError::UNAVAILABLE) {
            return new self(self::UNREACHABLE, 'Pey no respondió en el último intento.', [
                'Suele ser momentáneo: intenta otra vez en un minuto. Los pagos que sí lleguen se concilian solos.',
            ], $card, $codi);
        }
        if ($card !== true && $codi !== true) {
            return new self(self::UNTESTED, 'Pey acepta la key, pero ningún cobro ha confirmado todavía qué métodos tiene.', [
                'Pide un cobro de prueba de poco dinero (por ejemplo $10 con tarjeta). Si Pey lo rechaza, aquí aparece por qué.',
            ], $card, $codi);
        }

        return new self(self::OK, 'Pey acepta cobros.', [], $card, $codi);
    }

    /** @return array{status: string, title: string, steps: list<string>, card: ?bool, codi: ?bool} */
    public function toArray(): array
    {
        return ['status' => $this->status, 'title' => $this->title, 'steps' => $this->steps, 'card' => $this->card, 'codi' => $this->codi];
    }
}
