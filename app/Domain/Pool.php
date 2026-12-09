<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Events\DomainEvent;
use App\Domain\Events\PoolEvent;
use App\Domain\Events\PoolEventType;

/**
 * La bolsa: el agregado que protege las reglas del reto.
 *
 * - Un cupo solo se confirma con un pago confirmado (applyPayment lo llama la aplicación
 *   después de confirmar con Pey y de pasar el libro de cargos: ADR 0002).
 * - Nunca se confirman más lugares de los que hay: si un apartado venció y alguien más tomó el
 *   lugar, el pago tardío queda como «por devolver», no como un lugar de más.
 * - Los hechos se acumulan y la aplicación los publica después del commit (releaseEvents).
 */
final class Pool
{
    public const int MAX_SLOTS = 200;

    /** @var list<DomainEvent> */
    private array $events = [];

    /** @param array<string, Slot> $slots en orden de creación */
    public function __construct(
        public readonly string $id,
        public readonly PoolKind $kind,
        public readonly string $title,
        public readonly ?string $description,
        /** Meta del regalo; total de la cuenta o de las facturas (informativo). */
        public readonly ?Money $goal,
        /** Lugares del taller. */
        public readonly ?int $capacity,
        /** Precio por lugar (taller) o por comida (patrocinio). */
        public readonly ?Money $unitPrice,
        public readonly int $holdSeconds,
        public readonly \DateTimeImmutable $createdAt,
        private PoolStatus $status = PoolStatus::Open,
        private array $slots = [],
        private ?\DateTimeImmutable $completedAt = null,
        /** Dedicatoria de la tarjeta colectiva del regalo (17), confirmada por quien organiza. */
        private ?string $dedication = null,
    ) {
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 80) {
            throw new DomainError('El título debe tener entre 1 y 80 caracteres');
        }
        if ($description !== null && mb_strlen($description) > 500) {
            throw new DomainError('La descripción puede tener hasta 500 caracteres');
        }
    }

    // ── Apertura: un constructor por caso del reto ────────────────────────────────────────────

    /**
     * 16. Cuenta entre varias personas. Sin montos: partes iguales (los centavos sobrantes van a
     * las primeras). Con algunos montos fijos: el resto se reparte entre quienes no tienen monto.
     *
     * @param  list<array{id: string, name: string, reference: string, amount?: ?Money}>  $people
     */
    public static function split(string $id, string $title, ?string $description, Money $total, array $people, \DateTimeImmutable $now): self
    {
        if (count($people) < 2 || count($people) > 50) {
            throw new DomainError('Una cuenta se reparte entre 2 y 50 personas');
        }
        if ($total->isZero()) {
            throw new DomainError('El total de la cuenta debe ser mayor a $0');
        }
        $fixed = [];
        foreach ($people as $person) {
            if (($person['amount'] ?? null) !== null) {
                $fixed[] = $person['amount'];
            }
        }
        $fixedTotal = Money::sum($fixed);
        $open = count($people) - count($fixed);
        if ($fixedTotal->greaterThan($total) || ($open === 0 && ! $fixedTotal->equals($total))) {
            throw new DomainError('Las partes no suman el total de la cuenta');
        }
        $shares = $open > 0 ? $total->minusOrZero($fixedTotal)->allocate($open) : [];

        $pool = new self($id, PoolKind::Split, $title, $description, $total, null, null, 0, $now);
        foreach ($people as $person) {
            $amount = $person['amount'] ?? array_shift($shares) ?? Money::zero();
            $pool->add(Slot::pending($person['id'], $person['name'], null, 1, $amount, $person['reference'], $now));
        }

        return $pool->opened($now);
    }

    /** 17. Regalo colectivo con meta. Las aportaciones llegan después (contribute). */
    public static function gift(string $id, string $title, ?string $description, Money $goal, \DateTimeImmutable $now): self
    {
        if ($goal->isZero()) {
            throw new DomainError('La meta del regalo debe ser mayor a $0');
        }

        return (new self($id, PoolKind::Gift, $title, $description, $goal, null, null, 0, $now))->opened($now);
    }

    /** 18. Taller: $seats lugares a $price; un lugar se aparta $holdSeconds mientras se paga. */
    public static function workshop(string $id, string $title, ?string $description, int $seats, Money $price, int $holdSeconds, \DateTimeImmutable $now): self
    {
        if ($seats < 1 || $seats > self::MAX_SLOTS) {
            throw new DomainError('El taller tiene entre 1 y '.self::MAX_SLOTS.' lugares');
        }
        if ($price->isZero()) {
            throw new DomainError('El lugar debe costar más de $0');
        }
        if ($holdSeconds < 60 || $holdSeconds > 3600) {
            throw new DomainError('El apartado dura entre 1 y 60 minutos');
        }

        return (new self($id, PoolKind::Workshop, $title, $description, null, $seats, $price, $holdSeconds, $now))->opened($now);
    }

    /**
     * 19. Cobranza: una factura por cupo, cada una con su referencia.
     *
     * @param  list<array{id: string, folio: string, customer: ?string, amount: Money, reference: string}>  $invoices
     */
    public static function invoices(string $id, string $title, ?string $description, array $invoices, \DateTimeImmutable $now): self
    {
        if ($invoices === [] || count($invoices) > self::MAX_SLOTS) {
            throw new DomainError('La cobranza lleva entre 1 y '.self::MAX_SLOTS.' facturas');
        }
        $pool = new self($id, PoolKind::Invoices, $title, $description, null, null, null, 0, $now);
        foreach ($invoices as $invoice) {
            $pool->addInvoice($invoice['id'], $invoice['folio'], $invoice['customer'], $invoice['amount'], $invoice['reference'], $now);
        }

        return $pool->opened($now);
    }

    /** 20. Comidas patrocinadas a $mealPrice cada una. Los patrocinios llegan después (sponsor). */
    public static function meals(string $id, string $title, ?string $description, Money $mealPrice, \DateTimeImmutable $now): self
    {
        if ($mealPrice->isZero()) {
            throw new DomainError('La comida debe costar más de $0');
        }

        return (new self($id, PoolKind::Meals, $title, $description, null, null, $mealPrice, 0, $now))->opened($now);
    }

    // ── Cupos nuevos ───────────────────────────────────────────────────────────────────────────

    public function addInvoice(string $slotId, string $folio, ?string $customer, Money $amount, string $reference, \DateTimeImmutable $now): Slot
    {
        $this->require(PoolKind::Invoices);
        foreach ($this->slots as $slot) {
            if (mb_strtolower($slot->label) === mb_strtolower(trim($folio))) {
                throw new DomainError("La factura {$folio} ya está en la cobranza");
            }
        }
        $slot = Slot::pending($slotId, $folio, $customer, 1, $amount, $reference, $now);
        $this->add($slot);
        if ($this->status === PoolStatus::Completed) {
            $this->status = PoolStatus::Open; // una factura nueva reabre la cobranza
            $this->completedAt = null;
        }
        $this->slotOpened($slot, $now);

        return $slot;
    }

    public function contribute(string $slotId, string $name, Money $amount, ?string $message, string $reference, \DateTimeImmutable $now): Slot
    {
        $this->require(PoolKind::Gift);
        $this->ensureAcceptsNewSlots();
        if ($amount->lessThan(Money::fromPesos(1))) {
            throw new DomainError('La aportación mínima es de $1');
        }
        $slot = Slot::pending($slotId, $name, $message, 1, $amount, $reference, $now);
        $this->add($slot);
        $this->slotOpened($slot, $now);

        return $slot;
    }

    /** Aparta lugares del taller mientras la persona paga. Nunca aparta más de los que hay. */
    public function reserve(string $slotId, string $name, int $seats, string $reference, \DateTimeImmutable $now): Slot
    {
        $this->require(PoolKind::Workshop);
        $this->ensureAcceptsNewSlots();
        if ($seats < 1 || $seats > 10) {
            throw new DomainError('Puedes apartar de 1 a 10 lugares');
        }
        $available = $this->seatsAvailable($now);
        if ($available < $seats) {
            throw new DomainError($available === 0
                ? 'Ya no hay lugares. Si alguien no paga a tiempo, su lugar se libera.'
                : "Solo quedan {$available} lugares");
        }
        $slot = Slot::held(
            $slotId, $name, $seats, $this->price()->times($seats), $reference, $now,
            $now->modify("+{$this->holdSeconds} seconds"),
        );
        $this->add($slot);
        $this->slotOpened($slot, $now);

        return $slot;
    }

    public function sponsor(string $slotId, string $name, int $meals, ?string $message, string $reference, \DateTimeImmutable $now): Slot
    {
        $this->require(PoolKind::Meals);
        $this->ensureAcceptsNewSlots();
        if ($meals < 1 || $meals > 50) {
            throw new DomainError('Puedes patrocinar de 1 a 50 comidas');
        }
        $slot = Slot::pending($slotId, $name, $message, $meals, $this->price()->times($meals), $reference, $now);
        $this->add($slot);
        $this->slotOpened($slot, $now);

        return $slot;
    }

    /** El cupo al que se le puede emitir un cobro ahora (lo que falta por pagar). */
    public function payableSlot(string $slotId, \DateTimeImmutable $now): Slot
    {
        $slot = $this->slot($slotId);
        if (! $slot->status()->acceptsPayment()) {
            throw new DomainError($slot->isPaid() ? 'Este cupo ya está pagado' : 'Este pago está pendiente de devolución');
        }
        if ($slot->status() === SlotStatus::Expired || $slot->holdElapsedAt($now)) {
            throw new DomainError('Tu apartado venció. Aparta de nuevo si todavía hay lugar.');
        }

        return $slot;
    }

    // ── Pagos (solo con dinero ya confirmado) ──────────────────────────────────────────────────

    /** Aplica dinero CONFIRMADO a un cupo. La aplicación garantiza que cada cargo llega una sola vez. */
    public function applyPayment(string $slotId, Money $amount, \DateTimeImmutable $now): void
    {
        $slot = $this->slot($slotId);

        $needsSeatAgain = $this->kind === PoolKind::Workshop
            && ($slot->status() === SlotStatus::Expired || $slot->holdElapsedAt($now));
        if ($slot->status() === SlotStatus::Overflow
            || ($needsSeatAgain && $this->seatsAvailable($now, except: $slot) < $slot->units)) {
            $slot->overflow($amount);
            $this->record(PoolEventType::PaymentReceived, $this->paymentPayload($slot, $amount), $now);
            $this->record(PoolEventType::RefundNeeded, [
                'slotId' => $slot->id,
                'label' => $slot->label,
                'amountCents' => $slot->paid()->cents,
                'reason' => 'Pagó después de que su apartado venció y el lugar ya estaba ocupado',
            ], $now);

            return;
        }

        $wasPaid = $slot->isPaid();
        $becamePaid = $slot->receive($amount, $now);
        $this->record(PoolEventType::PaymentReceived, $this->paymentPayload($slot, $amount), $now);
        if ($becamePaid) {
            $this->record(PoolEventType::SlotPaid, [...$this->slotPayload($slot), ...$this->totals($now)], $now);
        }
        if (! $slot->excess()->isZero()) {
            $this->record(PoolEventType::Overpaid, [
                'slotId' => $slot->id,
                'label' => $slot->label,
                'excessCents' => $wasPaid ? $amount->cents : $slot->excess()->cents,
            ], $now);
        }
        $this->completeIfDone($now);
    }

    /** Libera los apartados vencidos. Devuelve cuántos liberó. */
    public function expireHolds(\DateTimeImmutable $now): int
    {
        $released = 0;
        foreach ($this->slots as $slot) {
            if ($slot->holdElapsedAt($now)) {
                $slot->expire();
                $released++;
                $this->record(PoolEventType::HoldExpired, [
                    'slotId' => $slot->id,
                    'label' => $slot->label,
                    'units' => $slot->units,
                    ...$this->totals($now),
                ], $now);
            }
        }

        return $released;
    }

    /**
     * Suelta un cupo que nunca recibió dinero (el cobro no se pudo emitir o la persona se arrepintió):
     * su lugar vuelve a estar disponible de inmediato. Un cupo con dinero nunca se suelta.
     */
    public function release(string $slotId, \DateTimeImmutable $now): void
    {
        $slot = $this->slot($slotId);
        if (! $slot->paid()->isZero() || ! in_array($slot->status(), [SlotStatus::Pending, SlotStatus::Held], true)) {
            return;
        }
        if ($this->kind === PoolKind::Split || $this->kind === PoolKind::Invoices) {
            return; // la parte de una persona o una factura no desaparecen: solo no se pagaron aún
        }
        $slot->expire();
        $this->record(PoolEventType::HoldExpired, [
            'slotId' => $slot->id,
            'label' => $slot->label,
            'units' => $slot->units,
            ...$this->totals($now),
        ], $now);
    }

    /** El mostrador sirve una comida: la toma del patrocinio más antiguo que tenga comidas. */
    public function serveMeal(\DateTimeImmutable $now): Slot
    {
        $this->require(PoolKind::Meals);
        foreach ($this->slots as $slot) {
            if ($slot->mealsAvailable() > 0) {
                $slot->serveOne();
                $this->record(PoolEventType::MealServed, [
                    'slotId' => $slot->id,
                    'sponsor' => $slot->label,
                    'message' => $slot->note,
                    ...$this->totals($now),
                ], $now);

                return $slot;
            }
        }
        throw new DomainError('No hay comidas patrocinadas disponibles en este momento');
    }

    /**
     * Quien organiza devolvió (desde su banca) lo que sobraba de un cupo: el pago sin lugar del taller o
     * lo que alguien pagó de más. Cuadra no mueve ese dinero; registra que ya se resolvió (ADR 0010).
     */
    public function settleRefund(string $slotId, \DateTimeImmutable $now): void
    {
        $slot = $this->slot($slotId);
        $amount = $slot->refundDue();
        $slot->settleRefund($now);
        $this->record(PoolEventType::RefundSettled, [
            'slotId' => $slot->id,
            'label' => $slot->label,
            'amountCents' => $amount->cents,
        ], $now);
    }

    public const int MAX_DEDICATION = 600;

    /**
     * 17. Dedicatoria de la tarjeta colectiva. La puede proponer Muse, pero solo entra a la bolsa
     * cuando quien organiza la confirma (ADR 0008). Se puede reescribir mientras la bolsa exista.
     */
    public function dedicate(string $text, \DateTimeImmutable $now): void
    {
        $this->require(PoolKind::Gift);
        $text = trim(str_replace("\r\n", "\n", $text));
        if ($text === '' || mb_strlen($text) > self::MAX_DEDICATION) {
            throw new DomainError('La dedicatoria debe tener entre 1 y '.self::MAX_DEDICATION.' caracteres');
        }
        if ($text === $this->dedication) {
            return;
        }
        $this->dedication = $text;
        $this->record(PoolEventType::CardDedicated, ['dedication' => $text], $now);
    }

    public function close(\DateTimeImmutable $now): void
    {
        if ($this->status === PoolStatus::Closed) {
            return;
        }
        $this->status = PoolStatus::Closed;
        $this->record(PoolEventType::PoolClosed, $this->totals($now), $now);
    }

    // ── Lectura ────────────────────────────────────────────────────────────────────────────────

    public function status(): PoolStatus
    {
        return $this->status;
    }

    public function completedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function dedication(): ?string
    {
        return $this->dedication;
    }

    /** @return list<Slot> */
    public function slots(): array
    {
        return array_values($this->slots);
    }

    public function slot(string $slotId): Slot
    {
        return $this->slots[$slotId] ?? throw new DomainError('Ese cupo no es de esta bolsa');
    }

    public function hasSlot(string $slotId): bool
    {
        return isset($this->slots[$slotId]);
    }

    /** Dinero confirmado que se queda (lo que hay que devolver no cuenta). */
    public function totalPaid(): Money
    {
        return Money::sum(array_map(
            fn (Slot $s): Money => $s->status() === SlotStatus::Overflow ? Money::zero() : $s->paid(),
            array_values($this->slots),
        ));
    }

    /** Lo que falta por cobrar de los cupos abiertos (para la meta del regalo cuenta la meta). */
    public function totalOutstanding(): Money
    {
        if ($this->kind === PoolKind::Gift && $this->goal !== null) {
            return $this->goal->minusOrZero($this->totalPaid());
        }

        return Money::sum(array_map(
            fn (Slot $s): Money => in_array($s->status(), [SlotStatus::Expired, SlotStatus::Overflow], true) ? Money::zero() : $s->remaining(),
            array_values($this->slots),
        ));
    }

    public function seatsTaken(\DateTimeImmutable $now, ?Slot $except = null): int
    {
        $taken = 0;
        foreach ($this->slots as $slot) {
            if ($slot !== $except && $slot->occupiesAt($now)) {
                $taken += $slot->units;
            }
        }

        return $taken;
    }

    public function seatsAvailable(\DateTimeImmutable $now, ?Slot $except = null): int
    {
        return max(0, ($this->capacity ?? 0) - $this->seatsTaken($now, $except));
    }

    public function seatsPaid(): int
    {
        return array_sum(array_map(fn (Slot $s): int => $s->isPaid() ? $s->units : 0, array_values($this->slots)));
    }

    public function mealsAvailable(): int
    {
        return array_sum(array_map(fn (Slot $s): int => $s->mealsAvailable(), array_values($this->slots)));
    }

    public function mealsServed(): int
    {
        return array_sum(array_map(fn (Slot $s): int => $s->unitsServed(), array_values($this->slots)));
    }

    /** @return list<DomainEvent> Los hechos acumulados; quedan vacíos tras leerlos. */
    public function releaseEvents(): array
    {
        $events = $this->events;
        $this->events = [];

        return $events;
    }

    // ── Internos ───────────────────────────────────────────────────────────────────────────────

    private function opened(\DateTimeImmutable $now): self
    {
        $this->record(PoolEventType::PoolOpened, ['kind' => $this->kind->value, 'title' => $this->title], $now);

        return $this;
    }

    private function add(Slot $slot): void
    {
        if (isset($this->slots[$slot->id])) {
            throw new DomainError('Cupo repetido');
        }
        if (count($this->slots) >= self::MAX_SLOTS) {
            throw new DomainError('La bolsa llegó a su máximo de '.self::MAX_SLOTS.' cupos');
        }
        $this->slots[$slot->id] = $slot;
    }

    private function completeIfDone(\DateTimeImmutable $now): void
    {
        if ($this->status !== PoolStatus::Open) {
            return;
        }
        $done = match ($this->kind) {
            PoolKind::Split, PoolKind::Invoices => $this->slots !== [] && array_all($this->slots, fn (Slot $s): bool => $s->isPaid()),
            PoolKind::Gift => $this->goal !== null && $this->totalPaid()->greaterThanOrEqual($this->goal),
            PoolKind::Workshop => $this->seatsPaid() >= (int) $this->capacity,
            PoolKind::Meals => false,
        };
        if ($done) {
            $this->status = PoolStatus::Completed;
            $this->completedAt = $now;
            $this->record(PoolEventType::PoolCompleted, $this->totals($now), $now);
        }
    }

    private function require(PoolKind $kind): void
    {
        if ($this->kind !== $kind) {
            throw new DomainError("Esta acción es para «{$kind->label()}» y la bolsa es «{$this->kind->label()}»");
        }
    }

    private function ensureAcceptsNewSlots(): void
    {
        if ($this->status === PoolStatus::Closed) {
            throw new DomainError('La bolsa está cerrada');
        }
    }

    private function price(): Money
    {
        return $this->unitPrice ?? throw new DomainError('La bolsa no tiene precio por unidad');
    }

    private function slotOpened(Slot $slot, \DateTimeImmutable $now): void
    {
        $this->record(PoolEventType::SlotOpened, [...$this->slotPayload($slot), ...$this->totals($now)], $now);
    }

    /** @return array<string, mixed> */
    private function slotPayload(Slot $slot): array
    {
        return [
            'slotId' => $slot->id,
            'label' => $slot->label,
            'note' => $slot->note,
            'units' => $slot->units,
            'status' => $slot->status()->value,
            'dueCents' => $slot->amountDue->cents,
            'paidCents' => $slot->paid()->cents,
            'heldUntil' => $slot->heldUntil()?->format(DATE_ATOM),
        ];
    }

    /** @return array<string, mixed> */
    private function paymentPayload(Slot $slot, Money $amount): array
    {
        return [...$this->slotPayload($slot), 'amountCents' => $amount->cents];
    }

    /** @return array<string, mixed> Resumen que acompaña a cada hecho: la pantalla no tiene que sumar. */
    private function totals(\DateTimeImmutable $now): array
    {
        return array_filter([
            'poolStatus' => $this->status->value,
            'totalPaidCents' => $this->totalPaid()->cents,
            'outstandingCents' => $this->totalOutstanding()->cents,
            'goalCents' => $this->goal?->cents,
            'seatsAvailable' => $this->kind === PoolKind::Workshop ? $this->seatsAvailable($now) : null,
            'mealsAvailable' => $this->kind === PoolKind::Meals ? $this->mealsAvailable() : null,
        ], fn (mixed $v): bool => $v !== null);
    }

    /** @param array<string, mixed> $payload */
    private function record(PoolEventType $type, array $payload, \DateTimeImmutable $now): void
    {
        $this->events[] = new PoolEvent($type, $this->id, $payload, $now);
    }
}
