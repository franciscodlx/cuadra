<?php

declare(strict_types=1);

namespace App\Application\UseCases;

use App\Application\Errors\AgentFailed;
use App\Application\Errors\NotFound;
use App\Application\Ports\CardWriter;
use App\Application\Ports\PoolRepository;
use App\Domain\DomainError;
use App\Domain\Pool;
use App\Domain\PoolKind;
use App\Domain\Slot;

/**
 * 17. Propone la dedicatoria de la tarjeta colectiva con los mensajes de quienes ya aportaron.
 * Solo la PROPONE: no la guarda (eso lo hace DedicateCard cuando quien organiza la confirma).
 */
final readonly class DraftDedication
{
    public function __construct(
        private PoolRepository $pools,
        private CardWriter $writer,
        private CardWriter $fallback,
    ) {}

    /** @return array{text: string, source: string, fellBack: bool} */
    public function execute(string $poolId): array
    {
        $pool = $this->pools->find($poolId) ?? throw NotFound::of('la bolsa', $poolId);
        if ($pool->kind !== PoolKind::Gift) {
            throw new DomainError('La tarjeta colectiva es para bolsas de regalo');
        }
        $contributors = self::contributors($pool);
        if ($contributors === []) {
            throw new DomainError('Todavía nadie aporta: la tarjeta se escribe con los mensajes de quienes ya pagaron');
        }
        try {
            $text = $this->writer->write($pool->title, $pool->description, $contributors);
            $source = $this->writer->name();
            $fellBack = false;
        } catch (AgentFailed $e) {
            if ($this->fallback->name() === $this->writer->name()) {
                throw $e;
            }
            $text = $this->fallback->write($pool->title, $pool->description, $contributors);
            $source = $this->fallback->name();
            $fellBack = true;
        }

        return ['text' => mb_substr(trim($text), 0, Pool::MAX_DEDICATION), 'source' => $source, 'fellBack' => $fellBack];
    }

    /** @return list<array{name: string, message: ?string}> */
    public static function contributors(Pool $pool): array
    {
        return array_values(array_map(
            fn (Slot $s): array => ['name' => $s->label, 'message' => $s->note],
            array_filter($pool->slots(), fn (Slot $s): bool => $s->isPaid()),
        ));
    }
}
