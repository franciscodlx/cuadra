<?php

declare(strict_types=1);

namespace App\Application\Ports;

interface IdGenerator
{
    public function newId(): string;

    /** Referencia numérica de 7 dígitos (numRef de CoDi). */
    public function numericRef(): string;
}
