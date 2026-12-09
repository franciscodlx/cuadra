<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Ports\IdGenerator;
use App\Domain\DomainError;
use App\Domain\Money;
use App\Domain\Pool;

/**
 * 19. Agrega muchas facturas de una vez (renglones ya revisados por quien organiza, ADR 0010). Todo o
 * nada en una transacción; un folio que ya está en la cobranza se salta (importar dos veces el mismo
 * archivo no duplica).
 */
final readonly class ImportInvoices
{
    public function __construct(private PoolCommand $command, private IdGenerator $ids) {}

    /**
     * @param  list<array{folio: string, customer: ?string, amount: float}>  $rows
     * @return array{added: list<string>, skipped: list<string>}
     */
    public function execute(string $poolId, array $rows): array
    {
        return $this->command->run($poolId, function (Pool $pool, \DateTimeImmutable $now) use ($rows): array {
            $existing = [];
            foreach ($pool->slots() as $slot) {
                $existing[mb_strtolower($slot->label)] = true;
            }
            $added = [];
            $skipped = [];
            foreach ($rows as $row) {
                $key = mb_strtolower(trim($row['folio']));
                if (isset($existing[$key])) {
                    $skipped[] = $row['folio'];

                    continue;
                }
                if (count($existing) >= Pool::MAX_SLOTS) {
                    throw new DomainError('Caben '.Pool::MAX_SLOTS.' facturas por cobranza');
                }
                $pool->addInvoice($this->ids->newId(), $row['folio'], $row['customer'], Money::fromPesos($row['amount']), $this->ids->numericRef(), $now);
                $existing[$key] = true;
                $added[] = $row['folio'];
            }

            return ['added' => $added, 'skipped' => $skipped];
        });
    }
}
