<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Los cinco casos del reto «Coordinación y control para negocios» son variantes de un solo motor:
 * una bolsa con cupos que se confirman al pagar (ADR 0001).
 */
enum PoolKind: string
{
    /** 16. Cuenta entre varias personas: el total se reparte y cada quien paga su parte. */
    case Split = 'split';
    /** 17. Regalo colectivo: meta de dinero, cada quien aporta lo que quiere. */
    case Gift = 'gift';
    /** 18. Taller con lugares pagados: N lugares, un lugar se aparta y solo es tuyo al pagar. */
    case Workshop = 'workshop';
    /** 19. Facturas que se concilian solas: cada factura tiene su referencia y se marca pagada sola. */
    case Invoices = 'invoices';
    /** 20. Comidas patrocinadas: alguien paga comidas y el mostrador las sirve a quien las necesita. */
    case Meals = 'meals';

    public function label(): string
    {
        return match ($this) {
            self::Split => 'Cuenta entre varias personas',
            self::Gift => 'Regalo colectivo',
            self::Workshop => 'Taller con lugares pagados',
            self::Invoices => 'Facturas que se concilian solas',
            self::Meals => 'Comidas patrocinadas',
        };
    }
}
