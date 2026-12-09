<?php

use App\Domain\DomainError;
use App\Domain\Events\DomainEvent;
use App\Domain\Money;
use App\Domain\Pool;
use App\Domain\PoolStatus;
use App\Domain\SlotStatus;

function at(string $time = '2026-12-12 20:00:00'): DateTimeImmutable
{
    return new DateTimeImmutable("{$time} UTC");
}

/** @param list<DomainEvent> $events */
function types(array $events): array
{
    return array_map(fn (DomainEvent $e) => $e->type(), $events);
}

function people(string ...$names): array
{
    return array_map(fn (string $n, int $i) => ['id' => "s{$i}", 'name' => $n, 'reference' => (string) (1000000 + $i)], $names, array_keys($names));
}

describe('16 · cuenta entre varias personas', function () {
    it('reparte en partes iguales y los centavos sobrantes van a las primeras', function () {
        $pool = Pool::split('p1', 'Cena', null, Money::cents(1000), people('Ana', 'Beto', 'Caro'), at());

        expect(array_map(fn ($s) => $s->amountDue->cents, $pool->slots()))->toBe([334, 333, 333])
            ->and(types($pool->releaseEvents()))->toBe(['PoolOpened']);
    });

    it('respeta montos fijos y reparte el resto', function () {
        $people = people('Ana', 'Beto', 'Caro');
        $people[0]['amount'] = Money::fromPesos(500);
        $pool = Pool::split('p1', 'Cena', null, Money::fromPesos(900), $people, at());

        expect(array_map(fn ($s) => $s->amountDue->cents, $pool->slots()))->toBe([50000, 20000, 20000]);
    });

    it('no acepta partes que no suman el total', function () {
        $people = people('Ana', 'Beto');
        $people[0]['amount'] = Money::fromPesos(500);
        $people[1]['amount'] = Money::fromPesos(300);

        expect(fn () => Pool::split('p1', 'Cena', null, Money::fromPesos(900), $people, at()))->toThrow(DomainError::class, 'no suman');
    });

    it('se completa cuando todas las partes están pagadas', function () {
        $pool = Pool::split('p1', 'Cena', null, Money::cents(1000), people('Ana', 'Beto'), at());
        $pool->releaseEvents();
        $pool->applyPayment('s0', Money::cents(500), at());
        expect($pool->status())->toBe(PoolStatus::Open);

        $pool->applyPayment('s1', Money::cents(500), at());

        expect($pool->status())->toBe(PoolStatus::Completed)
            ->and(types($pool->releaseEvents()))->toBe(['PaymentReceived', 'SlotPaid', 'PaymentReceived', 'SlotPaid', 'PoolCompleted']);
    });

    it('un pago de más queda señalado, no se pierde', function () {
        $pool = Pool::split('p1', 'Cena', null, Money::cents(1000), people('Ana', 'Beto'), at());
        $pool->releaseEvents();
        $pool->applyPayment('s0', Money::cents(500), at());
        $pool->applyPayment('s0', Money::cents(500), at());

        $events = $pool->releaseEvents();
        expect(types($events))->toContain('Overpaid')
            ->and(end($events)->payload()['excessCents'])->toBe(500)
            ->and($pool->totalPaid()->cents)->toBe(1000);
    });
});

describe('17 · regalo colectivo', function () {
    it('se completa al llegar a la meta y sigue aceptando aportaciones', function () {
        $pool = Pool::gift('p1', 'Bici', null, Money::fromPesos(300), at());
        $pool->contribute('a', 'Lu', Money::fromPesos(200), '¡Gracias!', '1000001', at());
        $pool->contribute('b', 'Memo', Money::fromPesos(150), null, '1000002', at());
        $pool->applyPayment('a', Money::fromPesos(200), at());
        expect($pool->status())->toBe(PoolStatus::Open)->and($pool->totalOutstanding()->cents)->toBe(10000);

        $pool->applyPayment('b', Money::fromPesos(150), at());

        expect($pool->status())->toBe(PoolStatus::Completed)
            ->and($pool->totalOutstanding()->cents)->toBe(0);
        $pool->contribute('c', 'Sofi', Money::fromPesos(50), null, '1000003', at());
    });

    it('pide al menos $1 y un nombre', function () {
        $pool = Pool::gift('p1', 'Bici', null, Money::fromPesos(300), at());

        expect(fn () => $pool->contribute('a', 'Lu', Money::cents(50), null, '1000001', at()))->toThrow(DomainError::class, 'mínima')
            ->and(fn () => $pool->contribute('a', '   ', Money::fromPesos(5), null, '1000001', at()))->toThrow(DomainError::class, 'nombre');
    });

    it('una bolsa cerrada no recibe aportaciones nuevas', function () {
        $pool = Pool::gift('p1', 'Bici', null, Money::fromPesos(300), at());
        $pool->close(at());

        expect(fn () => $pool->contribute('a', 'Lu', Money::fromPesos(5), null, '1000001', at()))->toThrow(DomainError::class, 'cerrada');
    });
});

describe('18 · taller con lugares pagados', function () {
    it('nunca aparta más lugares de los que hay', function () {
        $pool = Pool::workshop('p1', 'Cerámica', null, 2, Money::fromPesos(350), 300, at());
        $pool->reserve('a', 'Tere', 1, '1000001', at());
        $pool->reserve('b', 'Iván', 1, '1000002', at());

        expect(fn () => $pool->reserve('c', 'Uri', 1, '1000003', at()))->toThrow(DomainError::class, 'Ya no hay lugares')
            ->and(fn () => Pool::workshop('p2', 'X', null, 3, Money::fromPesos(1), 300, at())->reserve('a', 'Ana', 4, '1000001', at()))
            ->toThrow(DomainError::class, 'Solo quedan 3');
    });

    it('un apartado vencido libera su lugar', function () {
        $pool = Pool::workshop('p1', 'Cerámica', null, 1, Money::fromPesos(350), 300, at());
        $pool->reserve('a', 'Tere', 1, '1000001', at());
        expect($pool->seatsAvailable(at('2026-12-12 20:04:59')))->toBe(0)
            ->and($pool->seatsAvailable(at('2026-12-12 20:05:00')))->toBe(1);

        expect($pool->expireHolds(at('2026-12-12 20:05:00')))->toBe(1)
            ->and($pool->slot('a')->status())->toBe(SlotStatus::Expired);
    });

    it('un pago tardío con lugar libre todavía se confirma', function () {
        $pool = Pool::workshop('p1', 'Cerámica', null, 2, Money::fromPesos(350), 300, at());
        $pool->reserve('a', 'Tere', 1, '1000001', at());
        $pool->expireHolds(at('2026-12-12 20:06:00'));

        $pool->applyPayment('a', Money::fromPesos(350), at('2026-12-12 20:07:00'));

        expect($pool->slot('a')->status())->toBe(SlotStatus::Paid);
    });

    it('un pago tardío sin lugar queda por devolver: nunca un lugar de más', function () {
        $pool = Pool::workshop('p1', 'Cerámica', null, 1, Money::fromPesos(350), 300, at());
        $pool->reserve('a', 'Tere', 1, '1000001', at());
        $pool->expireHolds(at('2026-12-12 20:06:00'));
        $pool->reserve('b', 'Uri', 1, '1000002', at('2026-12-12 20:06:00'));
        $pool->applyPayment('b', Money::fromPesos(350), at('2026-12-12 20:06:30'));
        $pool->releaseEvents();

        $pool->applyPayment('a', Money::fromPesos(350), at('2026-12-12 20:07:00'));

        expect($pool->slot('a')->status())->toBe(SlotStatus::Overflow)
            ->and($pool->seatsPaid())->toBe(1)
            ->and($pool->totalPaid()->cents)->toBe(35000)
            ->and(types($pool->releaseEvents()))->toBe(['PaymentReceived', 'RefundNeeded']);
    });

    it('se llena cuando todos los lugares están pagados', function () {
        $pool = Pool::workshop('p1', 'Cerámica', null, 2, Money::fromPesos(350), 300, at());
        $pool->reserve('a', 'Tere', 2, '1000001', at());

        $pool->applyPayment('a', Money::fromPesos(700), at());

        expect($pool->status())->toBe(PoolStatus::Completed);
    });

    it('soltar un apartado sin dinero libera el lugar; con dinero, nunca', function () {
        $pool = Pool::workshop('p1', 'Cerámica', null, 1, Money::fromPesos(350), 300, at());
        $pool->reserve('a', 'Tere', 1, '1000001', at());
        $pool->release('a', at());
        expect($pool->seatsAvailable(at()))->toBe(1);

        $pool->reserve('b', 'Iván', 1, '1000002', at());
        $pool->applyPayment('b', Money::fromPesos(100), at());
        $pool->release('b', at());
        expect($pool->slot('b')->status())->toBe(SlotStatus::Partial)->and($pool->seatsAvailable(at()))->toBe(0);
    });

    it('el abono parcial conserva el lugar aunque venza el apartado', function () {
        $pool = Pool::workshop('p1', 'Cerámica', null, 1, Money::fromPesos(350), 300, at());
        $pool->reserve('a', 'Tere', 1, '1000001', at());
        $pool->applyPayment('a', Money::fromPesos(100), at());

        expect($pool->expireHolds(at('2026-12-12 21:00:00')))->toBe(0)
            ->and($pool->seatsAvailable(at('2026-12-12 21:00:00')))->toBe(0);
    });
});

describe('19 · facturas que se concilian solas', function () {
    it('acumula abonos hasta liquidar y no acepta folios repetidos', function () {
        $pool = Pool::invoices('p1', 'Cobranza', null, [
            ['id' => 'f1', 'folio' => 'F-101', 'customer' => 'Luna', 'amount' => Money::fromPesos(1800), 'reference' => '1000001'],
        ], at());
        $pool->applyPayment('f1', Money::fromPesos(1000), at());
        expect($pool->slot('f1')->status())->toBe(SlotStatus::Partial)
            ->and($pool->slot('f1')->remaining()->cents)->toBe(80000);

        $pool->applyPayment('f1', Money::fromPesos(800), at());
        expect($pool->status())->toBe(PoolStatus::Completed)
            ->and(fn () => $pool->addInvoice('f2', 'f-101', null, Money::fromPesos(5), '1000002', at()))->toThrow(DomainError::class, 'ya está');
    });

    it('una factura nueva reabre la cobranza completada', function () {
        $pool = Pool::invoices('p1', 'Cobranza', null, [
            ['id' => 'f1', 'folio' => 'F-101', 'customer' => null, 'amount' => Money::fromPesos(10), 'reference' => '1000001'],
        ], at());
        $pool->applyPayment('f1', Money::fromPesos(10), at());

        $pool->addInvoice('f2', 'F-102', null, Money::fromPesos(5), '1000002', at());

        expect($pool->status())->toBe(PoolStatus::Open);
    });
});

describe('20 · comidas patrocinadas', function () {
    it('solo sirve comidas ya pagadas, del patrocinio más antiguo primero', function () {
        $pool = Pool::meals('p1', 'Comedor', null, Money::fromPesos(65), at());
        $pool->sponsor('a', 'Doña Mary', 1, 'Buen provecho', '1000001', at());
        $pool->sponsor('b', 'Pepe', 1, null, '1000002', at());
        expect(fn () => $pool->serveMeal(at()))->toThrow(DomainError::class, 'No hay comidas');

        $pool->applyPayment('b', Money::fromPesos(65), at());
        $pool->applyPayment('a', Money::fromPesos(65), at());

        expect($pool->serveMeal(at())->label)->toBe('Doña Mary')
            ->and($pool->serveMeal(at())->label)->toBe('Pepe')
            ->and($pool->mealsServed())->toBe(2)
            ->and(fn () => $pool->serveMeal(at()))->toThrow(DomainError::class);
    });
});

it('cada acción se valida contra el tipo de bolsa', function () {
    $pool = Pool::gift('p1', 'Bici', null, Money::fromPesos(300), at());

    expect(fn () => $pool->reserve('a', 'Ana', 1, '1000001', at()))->toThrow(DomainError::class, 'Taller')
        ->and(fn () => $pool->serveMeal(at()))->toThrow(DomainError::class, 'Comidas');
});

it('un cupo pagado no recibe un cobro nuevo', function () {
    $pool = Pool::split('p1', 'Cena', null, Money::cents(1000), people('Ana', 'Beto'), at());
    $pool->applyPayment('s0', Money::cents(500), at());

    expect(fn () => $pool->payableSlot('s0', at()))->toThrow(DomainError::class, 'ya está pagado');
});

describe('17 · tarjeta colectiva', function () {
    it('guarda la dedicatoria confirmada y lo avisa una sola vez', function () {
        $pool = Pool::gift('p1', 'Regalo para Rosa', null, Money::fromPesos(500), at());
        $pool->releaseEvents();

        $pool->dedicate("  Para Rosa,\r\ncon cariño.  ", at());
        $pool->dedicate("Para Rosa,\ncon cariño.", at());

        expect($pool->dedication())->toBe("Para Rosa,\ncon cariño.")
            ->and(types($pool->releaseEvents()))->toBe(['CardDedicated']);
    });

    it('solo existe en el regalo y con un largo razonable', function (string $kind, string $text) {
        $pool = $kind === 'gift'
            ? Pool::gift('p1', 'Regalo', null, Money::fromPesos(500), at())
            : Pool::meals('p1', 'Comedor', null, Money::fromPesos(65), at());

        $pool->dedicate($text, at());
    })->throws(DomainError::class)->with([
        'en comidas' => ['meals', 'Hola'],
        'vacía' => ['gift', '   '],
        'demasiado larga' => ['gift', str_repeat('a', 601)],
    ]);
});

describe('devoluciones resueltas (ADR 0010)', function () {
    it('el pago sin lugar del taller se marca devuelto una sola vez', function () {
        $pool = Pool::workshop('p1', 'Cerámica', null, 1, Money::fromPesos(350), 300, at());
        $pool->reserve('a', 'Tere', 1, '1000001', at());
        $pool->expireHolds(at('2026-12-12 20:06:00'));
        $pool->reserve('b', 'Iván', 1, '1000002', at('2026-12-12 20:06:00'));
        $pool->applyPayment('b', Money::fromPesos(350), at('2026-12-12 20:07:00'));
        $pool->applyPayment('a', Money::fromPesos(350), at('2026-12-12 20:08:00'));
        $pool->releaseEvents();

        expect($pool->slot('a')->refundDue()->cents)->toBe(35000);
        $pool->settleRefund('a', at('2026-12-12 21:00:00'));

        expect($pool->slot('a')->refundedAt())->not->toBeNull()
            ->and(types($pool->releaseEvents()))->toBe(['RefundSettled'])
            ->and(fn () => $pool->settleRefund('a', at()))->toThrow(DomainError::class, 'ya estaba registrada');
    });

    it('lo pagado de más también se devuelve; un cupo sin sobrante no tiene nada que devolver', function () {
        $pool = Pool::split('p1', 'Cena', null, Money::cents(1000), people('Ana', 'Beto'), at());
        $pool->applyPayment('s0', Money::cents(700), at());

        expect($pool->slot('s0')->refundDue()->cents)->toBe(200)
            ->and(fn () => $pool->settleRefund('s1', at()))->toThrow(DomainError::class, 'nada por devolver');
    });
});
