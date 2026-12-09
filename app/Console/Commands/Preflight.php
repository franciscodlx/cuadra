<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Providers\CuadraServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;

/**
 * Revisión antes de abrir (la corre el contenedor web al arrancar): falla rápido si falta algo que en
 * vivo costaría dinero o la demo. Nunca imprime valores, solo qué falta (ADR 0009).
 */
final class Preflight extends Command
{
    protected $signature = 'cuadra:preflight';

    protected $description = 'Verifica la configuración antes de arrancar (sin imprimir secretos)';

    public function handle(ConnectionInterface $db): int
    {
        $live = CuadraServiceProvider::isLive();
        $muse = CuadraServiceProvider::usesMuse();
        $mode = (string) config('cuadra.pey.mode');
        $checks = [
            ['APP_KEY definida', (string) config('app.key') !== '', true],
            ['ADMIN_TOKEN de 16+ caracteres', mb_strlen((string) config('cuadra.admin_token')) >= 16, true],
            ['PEY_MODE es simulator o live', in_array($mode, ['simulator', 'live'], true), true],
            ['Base de datos accesible', self::dbReachable($db), true],
            ['PEY_API_KEY (modo live)', ! $live || (string) config('cuadra.pey.api_key') !== '', true],
            ['PEY_WEBHOOK_SECRET con prefijo whsec_ (modo live)', ! $live || str_starts_with((string) config('cuadra.pey.webhook_secret'), 'whsec_'), true],
            ['PEY_CODI es auto, on u off', in_array(config('cuadra.pey.codi'), ['auto', 'on', 'off'], true), true],
            ['APP_URL con https (modo live)', ! $live || str_starts_with((string) config('app.url'), 'https://'), true],
            ['Confirmar cada pago con Pey (modo live)', ! $live || (bool) config('cuadra.pey.confirm_with_provider'), true],
            // El agente tiene respaldo guionado: sin clave Cuadra sigue, solo sin Muse. Es aviso, no error.
            ['MODEL_API_KEY para Muse', ! $muse || (string) config('cuadra.muse.api_key') !== '', false],
            ['Reverb para tiempo real (si no, las pantallas sondean)', config('broadcasting.default') === 'reverb', false],
        ];

        $failed = false;
        foreach ($checks as [$label, $ok, $required]) {
            $this->line(($ok ? '  ✓ ' : ($required ? '  ✗ ' : '  ! ')).$label);
            $failed = $failed || (! $ok && $required);
        }
        $this->line(sprintf('  Pey: %s · agente: %s', $live ? 'LIVE (dinero real)' : 'simulador', $muse ? 'Muse' : 'guionado'));

        if ($failed) {
            $this->error('Configuración incompleta: revisa el .env del servidor.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private static function dbReachable(ConnectionInterface $db): bool
    {
        try {
            $db->select('select 1');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
