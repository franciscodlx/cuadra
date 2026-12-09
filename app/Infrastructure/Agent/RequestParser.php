<?php

declare(strict_types=1);

namespace App\Infrastructure\Agent;

/**
 * Lee un pedido en español con reglas simples (sin red). Es lo que usa el asistente guionado cuando
 * Muse no está: cubre las frases típicas de cada caso; lo demás lo pregunta.
 */
final class RequestParser
{
    /** @var array<string, string> */
    private const array DEFAULT_TITLES = [
        'split' => 'Cuenta compartida',
        'gift' => 'Regalo colectivo',
        'workshop' => 'Taller',
        'invoices' => 'Cobranza',
        'meals' => 'Comidas patrocinadas',
    ];

    /** Qué quiere: split | gift | workshop | invoices | meals | status | null. */
    public static function intent(string $text): ?string
    {
        $t = mb_strtolower($text);

        return match (true) {
            (bool) preg_match('/cu[aá]nto (falta|lleva|llevan|van|juntamos|hemos)|qui[eé]n(es)? (falta|no ha|no han|ya)|c[oó]mo va|estado de/u', $t) => 'status',
            (bool) preg_match('/factura|folio|cobranza/u', $t) => 'invoices',
            (bool) preg_match('/patrocin|comidas? (pagadas|suspendidas)|invitar (comidas|la comida)/u', $t) => 'meals',
            (bool) preg_match('/taller|curso|clase|lugares|asientos/u', $t) => 'workshop',
            (bool) preg_match('/regalo|vaquita|cooperaci[oó]n|juntar para|despedida/u', $t) => 'gift',
            (bool) preg_match('/cuenta|cena|comida|desayuno|dividir|repartir|entre |renta|ticket|carne asada|pizza|tacos/u', $t) => 'split',
            default => null,
        };
    }

    /**
     * Montos en pesos, en orden: «$1,250.50», «1250 pesos», «$900».
     *
     * @return list<float>
     */
    public static function amounts(string $text): array
    {
        preg_match_all('/\$\s*(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d{1,2}))?|(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d{1,2}))?\s*(?:pesos|mxn|varos)/iu', $text, $m, PREG_SET_ORDER);

        return array_map(function (array $x): float {
            $int = ($x[1] ?? '') !== '' ? $x[1] : ($x[3] ?? '0');
            $dec = ($x[2] ?? '') !== '' ? $x[2] : ($x[4] ?? '');

            return (float) (str_replace(',', '', $int).($dec !== '' ? ".{$dec}" : ''));
        }, $m);
    }

    /** Total de la cuenta: el primer monto con $; si no, un número suelto como «cena de 1200». */
    public static function amount(string $text): ?float
    {
        $amounts = self::amounts($text);
        if ($amounts !== []) {
            return $amounts[0];
        }
        if (preg_match('/\b(?:de|por|total|son|fueron|cuesta|costó|a)\s+(\d{1,3}(?:,\d{3})+|\d{2,7})(?:\.(\d{1,2}))?(?!\s*(?:%|personas|lugares|min|asientos|comidas))/iu', $text, $m) === 1) {
            return (float) (str_replace(',', '', $m[1]).(($m[2] ?? '') !== '' ? ".{$m[2]}" : ''));
        }

        return null;
    }

    public static function tipPercent(string $text): float
    {
        return preg_match('/(\d{1,2}(?:\.\d+)?)\s*%/u', $text, $m) === 1 ? (float) $m[1] : 0.0;
    }

    /**
     * Personas después de «entre»: «entre Ana, Luis y Sofi». «entre 4 personas» → Persona 1…4.
     *
     * @return list<string>
     */
    public static function people(string $text): array
    {
        if (preg_match('/entre\s+(\d{1,2})\s*(?:personas|amigos|amigas|compas)?\b/iu', $text, $m) === 1) {
            $n = (int) $m[1];

            return $n >= 2 && $n <= 50 ? array_map(fn (int $i): string => "Persona {$i}", range(1, $n)) : [];
        }
        if (preg_match('/entre\s+([^.\n;:]+)/iu', $text, $m) !== 1) {
            return [];
        }
        $chunk = (string) preg_replace('/\s+(con|m[aá]s|y\s+(?:la\s+)?propina|propina|de\s+propina|\d).*$/iu', '', $m[1]);
        $names = preg_split('/\s*,\s*|\s+y\s+|\s+e\s+/u', trim($chunk)) ?: [];
        $names = array_map(fn (string $n): string => mb_convert_case(trim($n), MB_CASE_TITLE), $names);

        return array_values(array_unique(array_filter(
            $names,
            fn (string $n): bool => $n !== '' && mb_strlen($n) <= 40 && preg_match('/\d/', $n) !== 1
                && ! in_array(mb_strtolower($n), ['todos', 'todas', 'nosotros', 'nosotras', 'varios'], true),
        )));
    }

    public static function seats(string $text): ?int
    {
        return preg_match('/(\d{1,3})\s*(?:lugares|asientos|cupos|personas|alumnos|alumnas)/iu', $text, $m) === 1 ? (int) $m[1] : null;
    }

    public static function holdMinutes(string $text): ?int
    {
        return preg_match('/(\d{1,2})\s*min/iu', $text, $m) === 1 ? (int) $m[1] : null;
    }

    /**
     * Facturas, una por renglón o separadas por «;»: «F-101 Ferretería López $1,500».
     *
     * @return list<array{folio: string, customer: ?string, amount: float}>
     */
    public static function invoices(string $text): array
    {
        $out = [];
        foreach (preg_split('/\n|;/u', $text) ?: [] as $line) {
            if (preg_match('/\b([A-Z]{1,5}-?\d{1,8})\b/u', $line, $f) !== 1) {
                continue;
            }
            $amounts = self::amounts($line);
            $amount = $amounts[0] ?? (preg_match('/(\d{1,3}(?:,\d{3})+|\d{3,7})(?:\.\d{1,2})?\s*$/u', trim($line), $a) === 1 ? (float) str_replace(',', '', $a[0]) : null);
            if ($amount === null) {
                continue;
            }
            $customer = trim((string) preg_replace(['/\b'.preg_quote($f[1], '/').'\b/u', '/\$?\s*\d[\d,]*(\.\d+)?\s*(pesos|mxn)?/iu', '/^(la\s+)?factura\s*/iu', '/[,:\-–]+/u', '/\s+/u'], ['', '', '', ' ', ' '], $line));
            $out[] = ['folio' => $f[1], 'customer' => $customer === '' ? null : mb_substr($customer, 0, 140), 'amount' => $amount];
        }

        return $out;
    }

    /** Título entre comillas, o una frase típica («Cena del viernes», «Taller de cerámica», «Regalo para Mariana»). */
    public static function title(string $text, string $kind): string
    {
        if (preg_match('/[«"“]([^»"”]{2,80})[»"”]/u', $text, $m) === 1) {
            return trim($m[1]);
        }
        $patterns = [
            'split' => '/\b((?:cena|comida|desayuno|renta|carne asada|fiesta|posada|pizza|tacos)(?:\s+(?:del?|de la)\s+[\p{L}]+)?)/iu',
            'workshop' => '/\b((?:taller|curso|clase)\s+de\s+[\p{L} ]+?)(?=\s*(?:,|\.|$|\d|con|para|el|los|a\s))/iu',
            'gift' => '/\b(regalo\s+(?:para|de)\s+(?:la\s+|el\s+)?[\p{Lu}][\p{L}]+)/u',
            'invoices' => '/\b(cobranza\s+de\s+[\p{L}]+)/iu',
            'meals' => '/\b(comidas?\s+(?:patrocinadas|suspendidas)\s+(?:en|de)\s+(?:la\s+|el\s+)?[\p{L}]+)/iu',
        ];
        if (isset($patterns[$kind]) && preg_match($patterns[$kind], $text, $m) === 1) {
            $title = trim($m[1]);

            return mb_strtoupper(mb_substr($title, 0, 1)).mb_substr($title, 1, 79);
        }
        if ($kind === 'gift' && preg_match('/\bpara\s+(?:la\s+|el\s+)?([\p{Lu}][\p{L}]+)/u', $text, $m) === 1) {
            return "Regalo para {$m[1]}";
        }

        return self::DEFAULT_TITLES[$kind] ?? 'Bolsa';
    }
}
