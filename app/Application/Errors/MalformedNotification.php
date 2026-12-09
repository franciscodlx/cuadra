<?php

declare(strict_types=1);

namespace App\Application\Errors;

/** Firma válida, pero el contenido no cumple el contrato del evento. Se responde 400. */
final class MalformedNotification extends \RuntimeException {}
