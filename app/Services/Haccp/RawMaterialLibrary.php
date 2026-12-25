<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Services\Forms\FormTranslator;

/**
 * The raw-material library behind the plans' "raw materials" section (raw-materials-data.js →
 * database/seeders/data/reference/raw_materials.json). Not from the seed workbook: a suggested recipe per
 * product, to be matched to the factory's real recipe before approval.
 *
 * - types:     category → [nature, main hazards, receipt & storage, acceptance criteria, halal certificate?]
 * - materials: key → [name, category, allergen codes, default role (aid / culture)]
 * - recipes:   product number (0001) → "KEY:pct|KEY|…" (no percentage = under 1 %)
 *
 * @phpstan-type Row array{key: string, name: string, role: string, pct: float|null, nature: string, allergens: list<string>, halal: bool, hazards: string, storage: string, spec: string, supplier: string, origin: string}
 */
final class RawMaterialLibrary
{
    /** Allergen codes (labels in lang/{locale}/plans.php `allergens`). */
    public const array ALLERGENS = ['G', 'C', 'E', 'F', 'P', 'S', 'M', 'N', 'Y', 'U', 'X', 'W', 'L', 'O'];

    /** Roles of a material in the recipe (labels in `plans.raw.roles`). */
    public const array ROLES = ['main', 'ingredient', 'additive', 'aid', 'culture'];

    /** Categories that are additives (not food ingredients). */
    private const array ADDITIVE_TYPES = ['additive', 'emulsifier', 'flavor', 'color', 'vitamin', 'acid', 'gas'];

    /** @var array<string, array{types: array<string, list<mixed>>, materials: array<string, list<string>>, recipes: array<string, string>}> by locale */
    private static array $data = [];

    /**
     * The library in the current locale: the source is Arabic; other locales get the names and category texts
     * from the reference glossary (data/reference/translations_en.csv), Arabic where a text has none.
     *
     * @return array{types: array<string, list<mixed>>, materials: array<string, list<string>>, recipes: array<string, string>}
     */
    private function data(): array
    {
        $locale = app()->getLocale();

        if (isset(self::$data[$locale])) {
            return self::$data[$locale];
        }

        $data = json_decode((string) file_get_contents(database_path('seeders/data/reference/raw_materials.json')), true);

        if ($locale !== 'ar') {
            $glossary = FormTranslator::load(base_path(LibraryTranslator::REFERENCE_GLOSSARY));
            $translate = fn (mixed $text): mixed => is_string($text) ? ($glossary[trim($text)] ?? $text) : $text;

            $data['types'] = array_map(fn (array $type): array => array_map($translate, $type), $data['types']);
            $data['materials'] = array_map(fn (array $material): array => [$translate($material[0]), ...array_slice($material, 1)], $data['materials']);
        }

        return self::$data[$locale] = $data;
    }

    /**
     * Every library material, by name: key, name and nature.
     *
     * @return list<array{key: string, name: string, nature: string}>
     */
    public function materials(): array
    {
        $list = [];

        foreach ($this->data()['materials'] as $key => $material) {
            $list[] = ['key' => (string) $key, 'name' => $material[0], 'nature' => (string) ($this->data()['types'][$material[1]][0] ?? '')];
        }

        usort($list, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $list;
    }

    /**
     * The whole library for the admin catalogue (admin/haccp/raw-materials): every material as a library row
     * (role without a recipe: ingredient / additive / aid / culture), its category key, and the codes of the
     * products whose suggested recipe uses it.
     *
     * @return list<array{key: string, name: string, role: string, pct: float|null, nature: string, allergens: list<string>, halal: bool, hazards: string, storage: string, spec: string, supplier: string, origin: string, type: string, products: list<string>}>
     */
    public function catalogue(): array
    {
        $usedBy = [];

        foreach ($this->data()['recipes'] as $number => $recipe) {
            foreach (explode('|', $recipe) as $part) {
                $usedBy[explode(':', $part, 2)[0]][] = 'PRD-'.$number;
            }
        }

        $list = [];

        foreach ($this->data()['materials'] as $key => $material) {
            $list[] = [
                ...$this->row((string) $key),
                'type' => (string) $material[1],
                'products' => array_values(array_unique($usedBy[$key] ?? [])),
            ];
        }

        usort($list, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $list;
    }

    /**
     * The material categories: key → nature (e.g. "flour" → "نباتي (مطحون)").
     *
     * @return array<string, string>
     */
    public function categories(): array
    {
        return array_map(fn (array $type): string => (string) ($type[0] ?? ''), $this->data()['types']);
    }

    /**
     * One recipe row from a library material, with its category's hazards, storage and acceptance criteria.
     *
     * @return Row
     */
    public function row(string $key, ?float $pct = null, bool $main = false): array
    {
        $material = $this->data()['materials'][$key] ?? ['', 'additive'];
        $type = $this->data()['types'][$material[1]] ?? [];
        $role = match (true) {
            ($material[3] ?? '') === 'aid' => 'aid',
            ($material[3] ?? '') === 'culture' => 'culture',
            in_array($material[1], self::ADDITIVE_TYPES, true) => 'additive',
            $main => 'main',
            default => 'ingredient',
        };

        return [
            'key' => $key, 'name' => (string) $material[0], 'role' => $role, 'pct' => $pct,
            'nature' => (string) ($type[0] ?? ''), 'allergens' => (string) ($material[2] ?? '') === '' ? [] : str_split((string) $material[2]),
            'halal' => (bool) ($type[4] ?? false),
            'hazards' => (string) ($type[1] ?? ''), 'storage' => (string) ($type[2] ?? ''), 'spec' => (string) ($type[3] ?? ''),
            'supplier' => '', 'origin' => '',
        ];
    }

    /**
     * The suggested recipe of a product (PRD-0001 → recipe "0001"). The largest food ingredient(s), at 20 % or
     * more, are the main ones.
     *
     * @return list<Row>
     */
    public function suggested(string $productCode): array
    {
        $recipe = $this->data()['recipes'][substr($productCode, 4)] ?? null;

        if (! $recipe) {
            return [];
        }

        $parts = array_map(function (string $part): array {
            [$key, $pct] = array_pad(explode(':', $part, 2), 2, null);

            return ['key' => $key, 'pct' => $pct === null ? null : (float) $pct];
        }, explode('|', $recipe));

        $food = array_filter($parts, fn (array $part): bool => $part['pct'] !== null
            && ! in_array($this->data()['materials'][$part['key']][1] ?? '', self::ADDITIVE_TYPES, true));
        $top = $food === [] ? 0.0 : max(array_column($food, 'pct'));

        return array_map(fn (array $part): array => $this->row($part['key'], $part['pct'], $part['pct'] !== null && $part['pct'] === $top && $top >= 20), $parts);
    }

    /**
     * Whether two recipes hold the same rows (so an unchanged recipe is not saved as an edit).
     *
     * @param  list<array<string, mixed>>  $a
     * @param  list<array<string, mixed>>  $b
     */
    public static function same(array $a, array $b): bool
    {
        $normal = fn (array $rows): string => json_encode(array_map(fn (array $row): array => [
            ...$row, 'pct' => $row['pct'] === null || $row['pct'] === '' ? null : (float) $row['pct'], 'allergens' => array_values($row['allergens'] ?? []),
        ], $rows), JSON_UNESCAPED_UNICODE);

        return $normal($a) === $normal($b);
    }
}
