<?php

declare(strict_types=1);

namespace App\Application\Agent;

/**
 * Foto del ticket o de la lista. Solo vive durante la petición: no se guarda (ADR 0008).
 * El navegador la reduce antes de subirla; aquí solo se acota el tamaño y el tipo.
 */
final readonly class Photo
{
    public const int MAX_BYTES = 4 * 1024 * 1024;

    /** @var list<string> */
    public const array TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public function __construct(public string $bytes, public string $mimeType)
    {
        if (! in_array($mimeType, self::TYPES, true)) {
            throw new \InvalidArgumentException('La foto debe ser JPEG, PNG o WebP');
        }
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('La foto debe pesar menos de 4 MB');
        }
    }

    /** `data:image/jpeg;base64,...` → Photo, o null si no es una imagen válida. */
    public static function fromDataUrl(string $url): ?self
    {
        if (preg_match('#^data:(image/(?:jpeg|png|webp));base64,([A-Za-z0-9+/=\s]+)$#', $url, $m) !== 1) {
            return null;
        }
        $bytes = base64_decode($m[2], true);
        if ($bytes === false) {
            return null;
        }
        try {
            return new self($bytes, $m[1]);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    public function dataUrl(): string
    {
        return "data:{$this->mimeType};base64,".base64_encode($this->bytes);
    }
}
