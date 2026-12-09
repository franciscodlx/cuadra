<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Application\Agent\Photo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Pedido al agente: texto y/o foto (URL `data:` que el navegador ya redujo) y los turnos previos.
 * La foto no se guarda en ningún lado.
 */
final class AssistRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'text' => ['required_without:photo', 'nullable', 'string', 'max:2000'],
            // Base64 crece 4/3: 4 MB de imagen ≈ 5.6 MB de texto.
            'photo' => ['nullable', 'string', 'max:5600000'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required', 'in:user,assistant'],
            'history.*.text' => ['required', 'string', 'max:2000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'text.required_without' => 'Cuéntale a Muse qué quieres cobrar o sube la foto del ticket.',
            'photo.max' => 'La foto debe pesar menos de 4 MB.',
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($this->filled('photo') && $this->photo() === null) {
                $validator->errors()->add('photo', 'La foto debe ser JPEG, PNG o WebP de menos de 4 MB.');
            }
        }];
    }

    public function photo(): ?Photo
    {
        $photo = $this->input('photo');

        return is_string($photo) && $photo !== '' ? Photo::fromDataUrl($photo) : null;
    }

    /** @return list<array{role: string, text: string}> */
    public function history(): array
    {
        $history = $this->input('history');

        return array_values(array_map(
            fn (array $t): array => ['role' => (string) $t['role'], 'text' => (string) $t['text']],
            is_array($history) ? array_filter($history, 'is_array') : [],
        ));
    }
}
