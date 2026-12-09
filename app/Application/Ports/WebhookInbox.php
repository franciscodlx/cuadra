<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Bandeja de entrada de webhooks: deduplica entregas por su webhook-id. */
interface WebhookInbox
{
    public function has(string $deliveryId): bool;

    public function record(string $deliveryId, string $eventType, string $outcome, ?string $poolId = null): void;

    /** Pey reentregó un aviso que ya procesamos (mismo webhook-id): solo se cuenta. */
    public function noteRepeat(string $deliveryId): void;

    /**
     * Los últimos avisos; con $poolId, solo los de esa bolsa (los que no se pudieron asociar no aparecen).
     *
     * @return list<array{deliveryId: string, eventType: string, outcome: string, repeats: int, receivedAt: string}>
     */
    public function recent(int $limit, ?string $poolId = null): array;
}
