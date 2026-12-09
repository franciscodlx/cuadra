<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Dinero en centavos (enteros) para no arrastrar errores de punto flotante.
 * Solo en los bordes (Pey, HTTP) se convierte a pesos con decimales.
 */
final readonly class Money
{
    private function __construct(public int $cents)
    {
        if ($cents < 0) {
            throw new DomainError('El monto no puede ser negativo');
        }
    }

    public static function cents(int $cents): self
    {
        return new self($cents);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public static function fromPesos(float|int|string $pesos): self
    {
        if (! is_numeric($pesos)) {
            throw new DomainError('Monto inválido');
        }

        return new self((int) round(((float) $pesos) * 100));
    }

    public function toPesos(): float
    {
        return $this->cents / 100;
    }

    public function plus(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    /** Resta sin bajar de cero: «lo que falta» nunca es negativo. */
    public function minusOrZero(self $other): self
    {
        return new self(max(0, $this->cents - $other->cents));
    }

    public function times(int $factor): self
    {
        return new self($this->cents * $factor);
    }

    /**
     * Reparte en $parts partes que suman exactamente el total: los centavos sobrantes
     * van a las primeras partes (nunca se pierde ni se inventa un centavo).
     *
     * @return list<self>
     */
    public function allocate(int $parts): array
    {
        if ($parts < 1) {
            throw new DomainError('Hay que repartir entre al menos una parte');
        }
        $base = intdiv($this->cents, $parts);
        $remainder = $this->cents % $parts;
        $shares = [];
        for ($i = 0; $i < $parts; $i++) {
            $shares[] = new self($base + ($i < $remainder ? 1 : 0));
        }

        return $shares;
    }

    /** @param list<self> $amounts */
    public static function sum(array $amounts): self
    {
        return new self(array_sum(array_map(fn (self $m): int => $m->cents, $amounts)));
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    public function greaterThan(self $other): bool
    {
        return $this->cents > $other->cents;
    }

    public function greaterThanOrEqual(self $other): bool
    {
        return $this->cents >= $other->cents;
    }

    public function lessThan(self $other): bool
    {
        return $this->cents < $other->cents;
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }

    /** «$12.50 MXN» — para pantallas y lectores de pantalla. */
    public function format(): string
    {
        return '$'.number_format($this->toPesos(), 2).' MXN';
    }
}
