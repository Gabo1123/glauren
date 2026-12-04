<?php

namespace App\Modules\Chaquetas\Support;

use App\Modules\Chaquetas\Models\Quote;

/** Pasa lo cotizado a los campos del contrato (cotización ganada → contrato en un paso). */
class QuoteToContract
{
    /** Producto del cotizador → prenda del combo del alumno. */
    private const GARMENT = [
        'estructurada' => 'chaqueta', 'beisbolera' => 'chaqueta', 'doble_faz' => 'chaqueta',
        'buso' => 'buzo', 'polo' => 'polo', 'deportiva' => 'polo',
    ];

    public static function fields(Quote $quote): array
    {
        $qty = max(0, (int) $quote->quantity);
        $summary = $quote->summary();
        $lines = $summary['lines'] ?? [];
        $school = $quote->schoolRecord?->name ?: ($quote->school ?: 'la promoción');

        if ($quote->isCustom()) {
            $biz = $quote->businessLines();
            $total = (int) $quote->businessTotals()['total'];
            $qty = $qty ?: (int) max(array_column($biz, 'qty') ?: [0]);
            $unit = $qty > 0 ? (int) round($total / $qty) : (int) array_sum(array_column($biz, 'unit_price'));
            $pieces = array_map(fn ($l) => self::pieceLabel((int) $l['qty'], (string) ($l['name'] ?: ''), (string) $l['garment'], (array) ($l['features'] ?? [])), $biz);
            $details = implode("\n\n", array_map(fn ($l) => mb_strtoupper($l['name'] ?: $l['garment'])
                .($l['features'] ? ' — '.implode('. ', $l['features']).'.' : '')
                .' Valor unitario: $'.number_format($l['unit_price'], 0, ',', '.').'.', $biz));
            $garments = array_map(fn ($l) => self::garmentFromText($l['garment'].' '.$l['name']), $biz);
        } else {
            $unit = (int) ($summary['unit_total'] ?? 0);
            $total = $unit * $qty;
            $names = array_map(fn ($l) => $l['label'], $lines);
            $pieces = array_map(fn ($n) => self::pieceLabel($qty, (string) $n), $names);
            $details = implode("\n", array_map(fn ($l) => '• '.$l['label'].': $'.number_format($l['price'], 0, ',', '.').' por estudiante', $lines));
            $items = (array) $quote->items;
            $keys = (array) ($items['products'] ?? []);
            if (! empty($items['combo'])) {
                $keys = array_merge($keys, (array) (QuoteCatalog::combos()[$items['combo']]['items'] ?? []));
            }
            $garments = array_map(fn ($k) => self::GARMENT[$k] ?? null, $keys);
        }

        $gift = $quote->giftJackets();
        $objeto = 'Diseño y confección de '.($pieces ? implode(', ', $pieces) : 'las prendas de grado')
            .' para '.$school.'.'
            .($gift > 0 ? ' Incluye '.$gift.' chaqueta(s) de obsequio.' : '');

        return array_filter([
            'jacket_type_id'  => $quote->jacket_type_id,
            'default_combo'   => self::combo(array_filter($garments)),
            'price_per_unit'  => $unit ?: null,
            'combo_value'     => $unit ?: null,
            'contract_total'  => $total ?: null,
            'total_words'     => $total ? NumberToWords::pesos($total) : null,
            'deposit_amount'  => $total && ($pct = (int) \App\Modules\Chaquetas\Models\Setting::get('deposit_percent', '30')) > 0
                ? (int) (round($total * $pct / 100 / 1000) * 1000) : null,
            'objeto'          => $objeto,
            'product_details' => $details ?: null,
            'notes'           => 'Desde cotización '.$quote->code().($qty ? ' · '.$qty.' estudiantes' : '').'.',
        ], fn ($v) => $v !== null && $v !== '');
    }

    private static function garmentFromText(string $t): ?string
    {
        $t = mb_strtolower($t);

        return match (true) {
            str_contains($t, 'chaqueta') || str_contains($t, 'chaleco') || str_contains($t, 'varsity')
                || str_contains($t, 'estructurada') || str_contains($t, 'beisbolera') || str_contains($t, 'bombe')
                || str_contains($t, 'doble faz') || str_contains($t, 'universitaria') => 'chaqueta',
            str_contains($t, 'buso') || str_contains($t, 'buzo') || str_contains($t, 'hoodie') || str_contains($t, 'capotero') => 'buzo',
            str_contains($t, 'polo') || str_contains($t, 'camiseta') || str_contains($t, 'deportiva') => 'polo',
            str_contains($t, 'gorra') => 'gorra',
            default => null,
        };
    }

    /** Plural natural de la prenda. */
    private static function plural(string $g): string
    {
        return ['chaqueta' => 'chaquetas', 'buzo' => 'busos', 'polo' => 'polos', 'gorra' => 'gorras'][$g] ?? $g;
    }

    /**
     * Frase natural de una línea para el objeto del contrato.
     * Ej.: (20, "Prom 2027", "chaqueta") → "20 chaquetas de prom 2027"; si no se
     * reconoce la prenda, usa el nombre tal cual: "20 togas".
     */
    private static function pieceLabel(int $qty, string $name, string $garmentHint = '', array $features = []): string
    {
        $name = trim($name);
        $hint = mb_strtolower(trim($garmentHint));
        $haystack = $hint.' '.mb_strtolower($name).' '.mb_strtolower(implode(' ', $features));
        $g = self::GARMENT[$hint] ?? self::garmentFromText($haystack);

        $qtyTxt = $qty > 0 ? $qty.' ' : '';

        if ($g) {
            $noun = self::plural($g);
            $desc = mb_strtolower($name);
            // Si el nombre no repite la prenda, lo dejamos como complemento ("de prom 2027")
            $hasGarmentWord = $desc !== '' && (str_contains($desc, $g) || ($g === 'buzo' && str_contains($desc, 'buso')));
            if ($desc !== '' && ! $hasGarmentWord) {
                return $qtyTxt.$noun.' de '.$desc;
            }

            return $qtyTxt.$noun;
        }

        // Sin prenda reconocida: usa el nombre (o "prendas de grado" si viene vacío)
        return $qtyTxt.($name !== '' ? mb_strtolower($name) : 'prendas de grado');
    }

    /** El combo de alumno que mejor coincide con las prendas cotizadas. */
    private static function combo(array $garments): ?string
    {
        $g = array_values(array_unique($garments));
        if (! $g) {
            return null;
        }
        $best = null;
        foreach (\App\Modules\Chaquetas\Models\Student::COMBOS as $key => $c) {
            $hits = count(array_intersect($c['garments'], $g));
            $extra = count(array_diff($c['garments'], $g));
            $score = $hits * 10 - $extra * 11;
            if ($best === null || $score > $best[1]) {
                $best = [$key, $score];
            }
        }

        return $best[0];
    }
}
