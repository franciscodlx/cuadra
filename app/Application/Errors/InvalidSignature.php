<?php

declare(strict_types=1);

namespace App\Application\Errors;

/** La notificación no viene firmada por Pey (o es demasiado vieja). Se responde 401. */
final class InvalidSignature extends \RuntimeException {}
