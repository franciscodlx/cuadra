<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Un pago CONFIRMADO que no casa con ningún cobro de Cuadra: alguien pagó con un QR viejo impreso en la
 * factura, escribió mal la referencia o la metadata no coincide. El dinero ya está en la cuenta; nunca se
 * aplica solo a un cupo salvo que su referencia de 7 dígitos lo identifique sin duda (ADR 0010).
 *
 * El concepto lo escribe quien paga: es texto ajeno, se muestra y se usa para sugerir, nunca como orden.
 */
final class StrayPayment
{
    public const int MAX_NOTE = 140;

    private function __construct(
        /** transactionId de Pey: la misma llave que el libro de cargos. */
        public readonly string $id,
        public readonly Money $amount,
        public readonly PaymentChannel $channel,
        public readonly \DateTimeImmutable $paidAt,
        public readonly ?string $numRef,
        public readonly ?string $concept,
        public readonly ?string $trackingKey,
        /** Por qué no casó: lo ve quien organiza. */
        public readonly string $reason,
        public readonly \DateTimeImmutable $receivedAt,
        private StrayStatus $status,
        private ?string $poolId = null,
        private ?string $slotId = null,
        private ?string $resolution = null,
        private ?\DateTimeImmutable $resolvedAt = null,
    ) {
        if ($amount->isZero()) {
            throw new DomainError('Un pago sin dueño no puede ser de $0');
        }
    }

    public static function arrived(
        string $transactionId,
        Money $amount,
        PaymentChannel $channel,
        \DateTimeImmutable $paidAt,
        ?string $numRef,
        ?string $concept,
        ?string $trackingKey,
        string $reason,
        \DateTimeImmutable $now,
    ): self {
        // CoDi usa 0 como «sin referencia».
        $numRef = $numRef !== null && preg_match('/^\d{1,7}$/', trim($numRef)) === 1 && (int) $numRef !== 0
            ? str_pad(trim($numRef), 7, '0', STR_PAD_LEFT) : null;
        $concept = $concept === null ? null : mb_substr(trim((string) preg_replace('/\s+/u', ' ', $concept)), 0, 200);

        return new self($transactionId, $amount, $channel, $paidAt, $numRef, $concept === '' ? null : $concept, $trackingKey, $reason, $now, StrayStatus::Pending);
    }

    /** Reconstruye desde la persistencia. */
    public static function restore(
        string $id, Money $amount, PaymentChannel $channel, \DateTimeImmutable $paidAt, ?string $numRef, ?string $concept,
        ?string $trackingKey, string $reason, \DateTimeImmutable $receivedAt, StrayStatus $status, ?string $poolId,
        ?string $slotId, ?string $resolution, ?\DateTimeImmutable $resolvedAt,
    ): self {
        return new self($id, $amount, $channel, $paidAt, $numRef, $concept, $trackingKey, $reason, $receivedAt, $status, $poolId, $slotId, $resolution, $resolvedAt);
    }

    /** @param string $how «por referencia» (automático) o «a mano» (lo eligió quien organiza). */
    public function assign(string $poolId, string $slotId, string $how, \DateTimeImmutable $now): void
    {
        $this->requirePending();
        $this->status = StrayStatus::Assigned;
        $this->poolId = $poolId;
        $this->slotId = $slotId;
        $this->resolution = $how;
        $this->resolvedAt = $now;
    }

    public function dismiss(string $note, \DateTimeImmutable $now): void
    {
        $this->requirePending();
        $note = trim((string) preg_replace('/\s+/u', ' ', $note));
        if (mb_strlen($note) < 3 || mb_strlen($note) > self::MAX_NOTE) {
            throw new DomainError('Escribe qué pasó con este pago (entre 3 y 140 caracteres)');
        }
        $this->status = StrayStatus::Dismissed;
        $this->resolution = $note;
        $this->resolvedAt = $now;
    }

    public function status(): StrayStatus
    {
        return $this->status;
    }

    public function poolId(): ?string
    {
        return $this->poolId;
    }

    public function slotId(): ?string
    {
        return $this->slotId;
    }

    public function resolution(): ?string
    {
        return $this->resolution;
    }

    public function resolvedAt(): ?\DateTimeImmutable
    {
        return $this->resolvedAt;
    }

    private function requirePending(): void
    {
        if ($this->status !== StrayStatus::Pending) {
            throw new DomainError('Este pago ya se resolvió');
        }
    }
}
