<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\UseCases\ExpireHolds;
use App\Application\UseCases\GetClosingReport;
use App\Application\UseCases\GetPoolView;
use App\Application\UseCases\ListStrayPayments;
use App\Application\UseCases\OpenPool;
use App\Application\UseCases\OpenPoolCommand;
use App\Application\UseCases\PaymentIntent;
use App\Application\UseCases\PaymentTicket;
use App\Application\UseCases\ReconcilePayments;
use App\Application\UseCases\RequestPayment;
use App\Application\UseCases\ResolveStrayPayment;
use App\Application\UseCases\ServeMeal;
use App\Application\UseCases\SettleRefund;
use App\Domain\DomainError;
use App\Domain\Money;
use App\Domain\PaymentChannel;
use App\Domain\PoolKind;
use App\Infrastructure\Pey\InProcessWebhookDelivery;
use App\Infrastructure\Pey\PeySimulator;
use App\Infrastructure\Pey\WebhookDelivery;
use App\Providers\CuadraServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;

/**
 * Los cinco casos en consola, sin dinero real: el simulador firma cada webhook y lo entrega al
 * endpoint real (/webhooks/pey) dentro del mismo proceso. Muestra también avisos duplicados,
 * un aviso perdido que encuentra la conciliación y un pago tardío sin lugar.
 */
final class CuadraDemo extends Command
{
    protected $signature = 'cuadra:demo';

    protected $description = 'Recorre los cinco casos de Cuadra con el simulador de Pey';

    public function handle(
        OpenPool $open, RequestPayment $pay, GetPoolView $view, ServeMeal $serve, ReconcilePayments $reconcile,
        ListStrayPayments $strays, ResolveStrayPayment $resolve, SettleRefund $settle, GetClosingReport $report,
    ): int {
        if (CuadraServiceProvider::isLive()) {
            $this->error('PEY_MODE=live cobra dinero real. La demo solo corre con el simulador.');

            return self::FAILURE;
        }
        $this->laravel->instance(WebhookDelivery::class, $this->laravel->make(InProcessWebhookDelivery::class));
        $sim = $this->laravel->make(PeySimulator::class);

        $this->title('16 · Cuenta entre varias personas');
        $cena = $open->execute(new OpenPoolCommand(PoolKind::Split, 'Cena de cumpleaños de Lalo', total: Money::fromPesos(1234.5),
            people: [['name' => 'Ana'], ['name' => 'Beto'], ['name' => 'Caro']]));
        foreach ($cena->slots() as $slot) {
            $this->line("  {$slot->label} debe {$slot->amountDue->format()} (ref {$slot->reference})");
        }
        [$ana, $beto, $caro] = $cena->slots();
        $t = $pay->execute($cena->id, new PaymentIntent(PaymentChannel::CodiQr, slotId: $ana->id));
        $this->paid($sim, $t, deliveries: 3, note: 'el banco avisa 3 veces');
        $t = $pay->execute($cena->id, new PaymentIntent(PaymentChannel::CodiPush, slotId: $beto->id, phone: '5512345678'));
        $this->paid($sim, $t, note: 'por notificación al celular');
        $t = $pay->execute($cena->id, new PaymentIntent(PaymentChannel::CodiQr, slotId: $caro->id));
        $this->paid($sim, $t, deliveries: 0, note: 'el aviso del banco se pierde');
        $this->summary($view->execute($cena->id));
        $this->line('  Conciliar con Pey: '.json_encode($reconcile->execute()));
        $this->summary($view->execute($cena->id));

        $this->title('17 · Regalo colectivo');
        $regalo = $open->execute(new OpenPoolCommand(PoolKind::Gift, 'Bici para la maestra Rosa', goal: Money::fromPesos(500)));
        foreach ([['Lu', 200, '¡Gracias por todo!'], ['Memo', 150, null], ['Sofi', 200, 'La mejor maestra']] as [$name, $amount, $msg]) {
            $t = $pay->execute($regalo->id, new PaymentIntent(PaymentChannel::CodiQr, name: $name, amount: Money::fromPesos($amount), message: $msg));
            $this->paid($sim, $t);
        }
        $this->summary($view->execute($regalo->id));

        $this->title('18 · Taller con lugares pagados');
        $taller = $open->execute(new OpenPoolCommand(PoolKind::Workshop, 'Taller de cerámica', seats: 2, unitPrice: Money::fromPesos(350), holdMinutes: 5));
        $tardo = $pay->execute($taller->id, new PaymentIntent(PaymentChannel::CodiQr, name: 'Tere', units: 1));
        $this->line('  Tere aparta 1 lugar y se distrae…');
        $t = $pay->execute($taller->id, new PaymentIntent(PaymentChannel::CodiQr, name: 'Iván', units: 1));
        $this->paid($sim, $t);
        Date::setTestNow(Date::now()->addMinutes(6));
        $this->line('  …pasan 6 minutos: el apartado de Tere vence y su lugar se libera.');
        $this->laravel->make(ExpireHolds::class)->execute();
        $t = $pay->execute($taller->id, new PaymentIntent(PaymentChannel::CodiQr, name: 'Uri', units: 1));
        $this->paid($sim, $t, note: 'Uri toma el último lugar');
        $this->paid($sim, $tardo, note: 'Tere paga tarde: ya no hay lugar, queda por devolver (nunca un lugar de más)');
        Date::setTestNow();
        $this->summary($view->execute($taller->id, organizer: true));
        $settle->execute($taller->id, $tardo->slot->id);
        $this->line('  Quien organiza le devuelve a Tere desde su banca y lo marca: '.$report->execute($taller->id)['checks'][1]['label'].'.');

        $this->title('19 · Facturas que se concilian solas');
        $cobranza = $open->execute(new OpenPoolCommand(PoolKind::Invoices, 'Cobranza de diciembre', invoices: [
            ['folio' => 'F-101', 'customer' => 'Papelería Luna', 'amount' => Money::fromPesos(1800)],
            ['folio' => 'F-102', 'customer' => 'Café Raíz', 'amount' => Money::fromPesos(950)],
            ['folio' => 'F-103', 'customer' => 'Taller Hnos. Ruiz', 'amount' => Money::fromPesos(2300)],
        ]));
        [$f101, $f102, $f103] = $cobranza->slots();
        $t = $pay->execute($cobranza->id, new PaymentIntent(PaymentChannel::CodiQr, slotId: $f101->id));
        $this->paid($sim, $t, amount: 1000, note: 'Papelería Luna abona $1,000');
        $t = $pay->execute($cobranza->id, new PaymentIntent(PaymentChannel::CodiQr, slotId: $f101->id));
        $this->paid($sim, $t, note: 'y luego liquida lo que falta');
        $t = $pay->execute($cobranza->id, new PaymentIntent(PaymentChannel::PaymentLink, slotId: $f102->id));
        $this->paid($sim, $t, note: 'Café Raíz paga con tarjeta');

        // ADR 0010: dinero que llega sin el cobro de Cuadra.
        $foreign = $sim->pay($sim->issueForeignQr(Money::fromPesos(1000), 'abono', $f103->reference));
        $this->line("  Taller Ruiz abona \$1,000 con un QR viejo pero con la referencia {$f103->reference} → HTTP ".implode(', ', $foreign['statuses']).' (se concilia sola)');
        $loose = $sim->pay($sim->issueForeignQr(Money::fromPesos(1300), 'resto fac 103 hnos ruiz', null));
        $stray = collect($strays->execute()['pending'])->firstWhere('id', $loose['transactionId']);
        if ($stray === null) {
            $this->error('El pago sin referencia no quedó por revisar.');

            return self::FAILURE;
        }
        $top = $stray['suggestions'][0];
        $this->line("  Llegan \$1,300 sin referencia («{$stray['concept']}»): por revisar. Sugerencia: {$top['label']} ({$top['confidence']}) — ".implode('; ', $top['reasons']));
        $resolve->assign((string) $stray['id'], (string) $top['poolId'], (string) $top['slotId']);
        $this->line('  Quien organiza confirma la sugerencia → se aplica una sola vez.');
        $this->summary($view->execute($cobranza->id, organizer: true));
        $this->line('  Cierre: '.$report->execute($cobranza->id)['checks'][0]['label']);

        $this->title('20 · Comidas patrocinadas');
        $comedor = $open->execute(new OpenPoolCommand(PoolKind::Meals, 'Comedor La Esquina', unitPrice: Money::fromPesos(65)));
        $t = $pay->execute($comedor->id, new PaymentIntent(PaymentChannel::CodiQr, name: 'Doña Mary', units: 2, message: 'Buen provecho'));
        $this->paid($sim, $t);
        foreach ([1, 2, 3] as $n) {
            try {
                $served = $serve->execute($comedor->id);
                $this->line("  Comida {$n}: invitada por {$served['sponsor']} (quedan {$served['mealsAvailable']})");
            } catch (DomainError $e) {
                $this->line("  Comida {$n}: {$e->getMessage()}");
            }
        }

        $this->newLine();
        $this->info('Listo: cada cupo se confirmó con el pago confirmado en el servidor y ningún cargo se cumplió dos veces.');

        return self::SUCCESS;
    }

    private function paid(PeySimulator $sim, PaymentTicket $t, int $deliveries = 1, ?float $amount = null, string $note = ''): void
    {
        $ref = (string) ($t->request->codiQrId ?? $t->request->providerTransactionId ?? $t->request->paymentLinkId);
        $result = $sim->pay($ref, $amount, $deliveries);
        $label = $t->slot->label;
        $paid = $amount === null ? $t->request->amount->format() : Money::fromPesos($amount)->format();
        $this->line("  {$label} paga {$paid}".($note !== '' ? " — {$note}" : '').' → HTTP '.implode(', ', $result['statuses'] ?: ['(sin aviso)']));
    }

    /** @param array<string, mixed> $view */
    private function summary(array $view): void
    {
        /** @var array<string, int|null> $totals */
        $totals = $view['totals'];
        $line = sprintf('  ▸ %s · cobrado %s · falta %s', strtoupper((string) $view['status']),
            Money::cents((int) $totals['paidCents'])->format(), Money::cents((int) $totals['outstandingCents'])->format());
        if ($totals['seatsAvailable'] !== null) {
            $line .= " · lugares libres {$totals['seatsAvailable']} · por devolver {$totals['refundsPending']}";
        }
        $this->info($line);
        /** @var list<array<string, mixed>> $slots */
        $slots = $view['slots'];
        foreach ($slots as $slot) {
            $this->line(sprintf('    · %-22s %-9s %s / %s', $slot['label'], $slot['status'],
                Money::cents((int) $slot['paidCents'])->format(), Money::cents((int) $slot['dueCents'])->format()));
        }
    }

    private function title(string $text): void
    {
        $this->newLine();
        $this->line("<options=bold>{$text}</>");
    }
}
