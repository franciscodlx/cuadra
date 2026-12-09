<?php

declare(strict_types=1);

namespace App\Infrastructure\Agent;

use App\Application\Ports\CardWriter;

/** Dedicatoria con plantilla (sin red): respaldo de Muse y modelo de las pruebas. */
final class ScriptedCardWriter implements CardWriter
{
    public function name(): string
    {
        return 'scripted';
    }

    public function write(string $title, ?string $description, array $contributors): string
    {
        $names = array_map(fn (array $c): string => $c['name'], $contributors);
        $who = match (true) {
            count($names) > 8 => implode(', ', array_slice($names, 0, 5)).' y '.(count($names) - 5).' personas más',
            count($names) > 1 => implode(', ', array_slice($names, 0, -1)).' y '.end($names),
            default => (string) ($names[0] ?? 'todos'),
        };
        $messages = array_values(array_filter(array_map(fn (array $c): string => trim((string) $c['message']), $contributors)));
        $text = "{$title}: con mucho cariño de {$who}.";
        if ($messages !== []) {
            $text .= ' «'.implode('» «', array_slice($messages, 0, 3)).'»';
        }

        return mb_substr($text, 0, 450);
    }
}
