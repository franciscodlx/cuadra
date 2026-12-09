<?php

declare(strict_types=1);

namespace App\Domain;

/** Una regla del negocio se violó. La capa HTTP la traduce a 422. */
final class DomainError extends \DomainException {}
