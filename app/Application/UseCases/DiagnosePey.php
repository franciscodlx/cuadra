<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Diagnostics\PeyDiagnosis;
use App\Application\Ports\PaymentAccountProbe;
use App\Application\Ports\ServiceHealth;

/** Junta lo que se sabe de la cuenta de Pey, con preguntas de solo lectura, y lo traduce a pasos (ADR 0013). */
final readonly class DiagnosePey
{
    public function __construct(
        private PaymentAccountProbe $probe,
        private ServiceHealth $health,
        private bool $live,
        private bool $codiOffByConfig,
        private ?string $bankAccountId = null,
    ) {}

    public function execute(): PeyDiagnosis
    {
        if (! $this->live) {
            return PeyDiagnosis::from(false, null, null, null, null, null, false);
        }
        $bank = $this->bankAccountId !== null && $this->bankAccountId !== '' ? $this->probe->bankAccount($this->bankAccountId) : null;

        return PeyDiagnosis::from(
            true,
            $this->probe->keyAccepted(),
            $this->health->last('card'),
            $this->health->last('codi'),
            $this->health->last('pey'),
            $bank,
            $this->codiOffByConfig,
        );
    }
}
