<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Domain\Money;
use App\Domain\PoolKind;

/**
 * Lo necesario para abrir una bolsa. Lo arma la capa HTTP (formulario del organizador) y, más
 * adelante, el agente Muse a partir de lenguaje natural o de la foto de un ticket: mismo camino.
 */
final readonly class OpenPoolCommand
{
    /**
     * @param  list<array{name: string, amount?: ?Money}>  $people  cuenta entre varias personas
     * @param  list<array{folio: string, customer: ?string, amount: Money}>  $invoices  cobranza
     */
    public function __construct(
        public PoolKind $kind,
        public string $title,
        public ?string $description = null,
        /** Total de la cuenta (16). */
        public ?Money $total = null,
        /** Meta del regalo (17). */
        public ?Money $goal = null,
        /** Lugares del taller (18). */
        public ?int $seats = null,
        /** Precio por lugar (18) o por comida (20). */
        public ?Money $unitPrice = null,
        /** Minutos que dura un apartado del taller (18). */
        public ?int $holdMinutes = null,
        public array $people = [],
        public array $invoices = [],
    ) {}
}
