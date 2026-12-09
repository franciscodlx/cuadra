<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Application\Ports\CodiAvailability;
use App\Providers\CuadraServiceProvider;
use Illuminate\Contracts\View\View;

/**
 * Sirve la aplicación web (React) con lo que necesita al arrancar: qué pantalla es, qué bolsa,
 * si hay simulador y a dónde conectarse para los hechos en vivo (Reverb).
 */
final class PageController
{
    public function __construct(private readonly CodiAvailability $codi) {}

    public function home(): View
    {
        return $this->page('home');
    }

    public function organizer(): View
    {
        return $this->page('organizer');
    }

    public function pool(string $poolId): View
    {
        return $this->page('pool', $poolId);
    }

    public function slot(string $poolId, string $slotId): View
    {
        return $this->page('pool', $poolId, $slotId);
    }

    public function table(string $poolId): View
    {
        return $this->page('table', $poolId);
    }

    public function counter(string $poolId): View
    {
        return $this->page('counter', $poolId);
    }

    public function card(string $poolId): View
    {
        return $this->page('card', $poolId);
    }

    private function page(string $page, ?string $poolId = null, ?string $slotId = null): View
    {
        return view('cuadra', ['boot' => [
            'page' => $page,
            'poolId' => $poolId,
            'slotId' => $slotId,
            'simulator' => ! CuadraServiceProvider::isLive(),
            'holdMinutes' => (int) config('cuadra.hold_minutes'),
            'realtime' => self::realtime(),
            'agent' => CuadraServiceProvider::usesMuse() ? 'muse' : 'scripted',
            // false mientras Pey no active CoDi en la cuenta: el celular ofrece solo tarjeta (ADR 0012).
            'codi' => $this->codi->available(),
        ]]);
    }

    /** @return array{key: string, host: string, port: int, scheme: string}|null */
    public static function realtime(): ?array
    {
        $key = config('cuadra.realtime.key');
        if (config('broadcasting.default') !== 'reverb' || ! is_string($key) || $key === '') {
            return null;
        }

        return [
            'key' => $key,
            'host' => (string) config('cuadra.realtime.host'),
            'port' => (int) config('cuadra.realtime.port'),
            'scheme' => (string) config('cuadra.realtime.scheme'),
        ];
    }
}
