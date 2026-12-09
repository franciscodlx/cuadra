<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Un cupo de la bolsa: la parte de una persona, un lugar del taller, una aportación al regalo,
 * una factura o un paquete de comidas patrocinadas. Solo es «de alguien» cuando su pago se confirma.
 *
 * Es una entidad interna del agregado Pool: sus métodos que cambian estado solo los llama la bolsa,
 * que es quien protege las reglas que cruzan cupos (no vender más lugares de los que hay).
 */
final class Slot
{
    public function __construct(
        public readonly string $id,
        /** Nombre de la persona, folio de la factura o patrocinador: lo que ve la pantalla. */
        public readonly string $label,
        /** Mensaje del regalo, cliente de la factura o dedicatoria de la comida. */
        public readonly ?string $note,
        /** Lugares (taller) o comidas (patrocinio) que cubre este cupo. */
        public readonly int $units,
        public readonly Money $amountDue,
        /** Referencia numérica de 7 dígitos (numRef de CoDi): aparece en el estado de cuenta del banco. */
        public readonly string $reference,
        public readonly \DateTimeImmutable $createdAt,
        private Money $paid,
        private SlotStatus $status,
        private ?\DateTimeImmutable $heldUntil = null,
        private ?\DateTimeImmutable $paidAt = null,
        private int $unitsServed = 0,
        /** Cuándo quien organiza devolvió lo que sobraba (pago sin lugar o de más). */
        private ?\DateTimeImmutable $refundedAt = null,
    ) {
        if ($units < 1) {
            throw new DomainError('Un cupo cubre al menos una unidad');
        }
        if ($amountDue->isZero()) {
            throw new DomainError('Un cupo no puede costar $0');
        }
        if (preg_match('/^\d{7}$/', $reference) !== 1) {
            throw new DomainError('La referencia debe tener 7 dígitos');
        }
    }

    public static function pending(string $id, string $label, ?string $note, int $units, Money $amountDue, string $reference, \DateTimeImmutable $now): self
    {
        return new self($id, self::cleanLabel($label), self::cleanNote($note), $units, $amountDue, $reference, $now, Money::zero(), SlotStatus::Pending);
    }

    public static function held(string $id, string $label, int $units, Money $amountDue, string $reference, \DateTimeImmutable $now, \DateTimeImmutable $until): self
    {
        return new self($id, self::cleanLabel($label), null, $units, $amountDue, $reference, $now, Money::zero(), SlotStatus::Held, $until);
    }

    public function paid(): Money
    {
        return $this->paid;
    }

    public function status(): SlotStatus
    {
        return $this->status;
    }

    public function heldUntil(): ?\DateTimeImmutable
    {
        return $this->heldUntil;
    }

    public function paidAt(): ?\DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function unitsServed(): int
    {
        return $this->unitsServed;
    }

    /** Lo que falta por pagar (nunca negativo). */
    public function remaining(): Money
    {
        return $this->amountDue->minusOrZero($this->paid);
    }

    /** Lo que se pagó de más. */
    public function excess(): Money
    {
        return $this->paid->minusOrZero($this->amountDue);
    }

    public function isPaid(): bool
    {
        return $this->status === SlotStatus::Paid;
    }

    /** ¿Ocupa lugar ahora mismo? Pagado, con abono, o apartado y aún vigente. */
    public function occupiesAt(\DateTimeImmutable $now): bool
    {
        if ($this->status === SlotStatus::Held) {
            return $this->heldUntil !== null && $this->heldUntil > $now;
        }

        return $this->status->occupies();
    }

    public function holdElapsedAt(\DateTimeImmutable $now): bool
    {
        return $this->status === SlotStatus::Held && ($this->heldUntil === null || $this->heldUntil <= $now);
    }

    public function mealsAvailable(): int
    {
        return $this->isPaid() ? $this->units - $this->unitsServed : 0;
    }

    /**
     * Suma dinero confirmado. Devuelve true si con este pago el cupo quedó cubierto.
     *
     * @internal Solo Pool.
     */
    public function receive(Money $amount, \DateTimeImmutable $now): bool
    {
        $wasPaid = $this->isPaid();
        $this->paid = $this->paid->plus($amount);
        if ($this->paid->greaterThanOrEqual($this->amountDue)) {
            $this->status = SlotStatus::Paid;
            $this->paidAt ??= $now;
            $this->heldUntil = null;
        } else {
            $this->status = SlotStatus::Partial;
        }

        return ! $wasPaid && $this->isPaid();
    }

    /** @internal Solo Pool: pagó pero ya no había lugar. */
    public function overflow(Money $amount): void
    {
        $this->paid = $this->paid->plus($amount);
        $this->status = SlotStatus::Overflow;
        $this->heldUntil = null;
    }

    /** Lo que hay que devolver: todo si pagó sin lugar, o lo que pagó de más. */
    public function refundDue(): Money
    {
        return $this->status === SlotStatus::Overflow ? $this->paid : $this->excess();
    }

    public function refundedAt(): ?\DateTimeImmutable
    {
        return $this->refundedAt;
    }

    /** @internal Solo Pool. */
    public function settleRefund(\DateTimeImmutable $now): void
    {
        if ($this->refundDue()->isZero()) {
            throw new DomainError('Este cupo no tiene nada por devolver');
        }
        if ($this->refundedAt !== null) {
            throw new DomainError('Esta devolución ya estaba registrada');
        }
        $this->refundedAt = $now;
    }

    /** @internal Solo Pool. */
    public function expire(): void
    {
        $this->status = SlotStatus::Expired;
    }

    /** @internal Solo Pool. */
    public function serveOne(): void
    {
        if ($this->mealsAvailable() < 1) {
            throw new DomainError('Este patrocinio ya no tiene comidas');
        }
        $this->unitsServed++;
    }

    private static function cleanLabel(string $label): string
    {
        $label = trim((string) preg_replace('/\s+/u', ' ', $label));
        if ($label === '' || mb_strlen($label) > 60) {
            throw new DomainError('El nombre debe tener entre 1 y 60 caracteres');
        }

        return $label;
    }

    private static function cleanNote(?string $note): ?string
    {
        $note = $note === null ? null : trim((string) preg_replace('/\s+/u', ' ', $note));
        if ($note === null || $note === '') {
            return null;
        }
        if (mb_strlen($note) > 140) {
            throw new DomainError('El mensaje puede tener hasta 140 caracteres');
        }

        return $note;
    }
}
