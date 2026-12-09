<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\Diagnostics\PeyDiagnosis;
use App\Application\UseCases\DiagnosePey;
use Illuminate\Console\Command;

/** Qué le falta a la cuenta de Pey para cobrar. Solo lectura, sin imprimir secretos (ADR 0013). */
final class PeyDoctor extends Command
{
    protected $signature = 'cuadra:pey-doctor';

    protected $description = 'Diagnostica la cuenta de Pey (solo lectura: no crea cobros ni ligas)';

    public function handle(DiagnosePey $diagnose): int
    {
        $d = $diagnose->execute();
        $mark = fn (?bool $v): string => $v === null ? 'sin confirmar' : ($v ? 'sí' : 'no');

        $fine = in_array($d->status, [PeyDiagnosis::OK, PeyDiagnosis::SIMULATOR], true);
        $usable = $fine || in_array($d->status, [PeyDiagnosis::UNTESTED, PeyDiagnosis::CODI_PENDING], true);
        $this->line(($fine ? '  ✓ ' : ($usable ? '  ! ' : '  ✗ ')).$d->title);
        $this->line("  Tarjeta: {$mark($d->card)} · CoDi: {$mark($d->codi)}");
        foreach ($d->steps as $i => $step) {
            $this->line('  '.($i + 1).'. '.$step);
        }

        return $usable ? self::SUCCESS : self::FAILURE;
    }
}
