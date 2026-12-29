<?php

declare(strict_types=1);

namespace App\Services\Haccp\Drafts;

use App\Enums\HazardGroup;
use App\Enums\StageHazardClass;
use App\Models\GeneralHazard;
use App\Models\Product;
use App\Models\ProductStage;
use App\Models\Sector;
use App\Models\StageCriticalLimit;
use App\Models\StageHazard;
use App\Models\StorageType;

/**
 * Every change to a draft plan goes through here, and here alone the draft rules are kept:
 *
 * - every item records its origin: the uploaded workbook (excel), a product of the library (similar), the admin's
 *   own words (admin), or the assistant's own suggestion (assistant), which always waits for the admin to accept it;
 * - a critical limit only ever holds values copied from the workbook or from an existing limit, by its code, or typed
 *   by the admin on the draft page (updateLimit): there is no operation that takes a limit value from the assistant;
 * - hazards are general hazards of the library (LH-xx) by code, or a proposed new hazard that waits for acceptance.
 *
 * The data:
 *
 *   product: {name: {ar, en}, sector: ?SEC-xx, storage: ?code, batch_code, activity, recall_example, origin}
 *   stages: [{key, name: {ar, en}, is_conditional, origin, status, hazards: [
 *       {key, hazard: ?LH-xx, new_hazard: ?{name: {ar, en}, group: ?string}, severity, likelihood,
 *        sl_origin: ?origin, sl_status: ?status, plan_class: ?CCP|OPRP|PRP, control_measure: {ar, en},
 *        justification: {ar, en}, origin, status, limits: [{key, fields: {…}, origin, status}]}]}]
 *   notes: [string]          what the workbook reader found
 *   checked: [string]        suggestions already made (DraftGapFinder does not repeat them)
 *   next: int                the next key number (k1, k2…)
 *
 *   origin = {type: excel|similar|admin|assistant, ref: string, reason: ?string}
 *   status = accepted | suggested | rejected
 */
final class PlanDraftBuilder
{
    public const string ACCEPTED = 'accepted';

    public const string SUGGESTED = 'suggested';

    public const string REJECTED = 'rejected';

    public const array ORIGINS = ['excel', 'similar', 'admin', 'assistant'];

    /** The limit fields a draft keeps, as on stage_critical_limits. */
    public const array LIMIT_FIELDS = [
        'option_label', 'parameter', 'operator', 'target_value', 'value2', 'unit', 'time_operator', 'time_value', 'time_unit',
        'deviation_rule', 'operating_limit', 'limit_text', 'source', 'reference_note', 'monitoring', 'responsible',
        'correction', 'verification', 'record_code_pattern', 'is_default',
    ];

    /** Of LIMIT_FIELDS, the translatable ones ({ar, en}). */
    public const array LIMIT_TRANSLATABLE = ['option_label', 'parameter', 'limit_text', 'reference_note', 'monitoring', 'responsible', 'correction', 'verification'];

    /** The fields that make a limit a limit: a value set in any of them needs a workbook or library source. */
    public const array LIMIT_VALUE_FIELDS = ['operator', 'target_value', 'value2', 'time_value', 'limit_text', 'deviation_rule', 'operating_limit'];

    /** @var array<string, mixed> */
    private array $data;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(array $data)
    {
        $this->data = $data + self::emptyData([]);
    }

    /**
     * A draft with only a product name.
     *
     * @param  array<string, string>  $name
     * @return array<string, mixed>
     */
    public static function emptyData(array $name, ?array $origin = null): array
    {
        return [
            'product' => [
                'name' => $name, 'sector' => null, 'storage' => null, 'batch_code' => null, 'activity' => null,
                'recall_example' => null, 'origin' => $origin ?? self::origin('admin', ''),
            ],
            'stages' => [],
            'notes' => [],
            'checked' => [],
            'next' => 1,
        ];
    }

    /**
     * @return array{type: string, ref: string, reason: ?string}
     */
    public static function origin(string $type, string $ref, ?string $reason = null): array
    {
        if (! in_array($type, self::ORIGINS, true)) {
            throw new DraftException("Unknown origin {$type}.");
        }

        return ['type' => $type, 'ref' => mb_substr($ref, 0, 200), 'reason' => $reason === null || str_starts_with($reason, self::MESSAGE) ? $reason : mb_substr($reason, 0, 500)];
    }

    /** Prefix of a note or reason stored as a translation key, so it reads in the language of whoever opens the draft. */
    public const string MESSAGE = 'trans:';

    /**
     * A note or reason stored as a translation key with its parameters (see say()).
     *
     * @param  array<string, string|int>  $params
     */
    public static function message(string $key, array $params = []): string
    {
        return self::MESSAGE.$key.'|'.json_encode($params, JSON_UNESCAPED_UNICODE);
    }

    /**
     * A stored note or reason in the current language: message() keys are translated now, older plain texts
     * are shown as they were stored.
     */
    public static function say(?string $text): string
    {
        if ($text === null || ! str_starts_with($text, self::MESSAGE)) {
            return (string) $text;
        }

        [$key, $params] = array_pad(explode('|', substr($text, strlen(self::MESSAGE)), 2), 2, '[]');

        return (string) __($key, (array) json_decode($params, true));
    }

    /**
     * @return array<string, mixed>
     */
    public function data(): array
    {
        $this->assertValid();

        return $this->data;
    }

    /**
     * @param  array{name?: array<string, string>, sector?: ?string, storage?: ?string, batch_code?: ?string, activity?: ?string, recall_example?: ?string}  $fields
     */
    public function setProduct(array $fields): void
    {
        if (array_key_exists('sector', $fields) && $fields['sector'] !== null && ! Sector::query()->where('key', $fields['sector'])->exists()) {
            throw new DraftException("Unknown sector {$fields['sector']}: use list_sectors_and_storage.");
        }

        if (array_key_exists('storage', $fields) && $fields['storage'] !== null && ! StorageType::query()->where('code', $fields['storage'])->exists()) {
            throw new DraftException("Unknown storage type {$fields['storage']}: use list_sectors_and_storage.");
        }

        if (isset($fields['batch_code']) && $fields['batch_code'] !== null) {
            $fields['batch_code'] = strtoupper($fields['batch_code']);

            if (preg_match('/^[A-Z0-9]{2,8}$/', $fields['batch_code']) !== 1) {
                throw new DraftException('A batch code is 2 to 8 Latin letters or digits.');
            }
        }

        if (isset($fields['name'])) {
            $fields['name'] = array_filter(array_merge($this->data['product']['name'], $fields['name']), fn (?string $value): bool => $value !== null && trim($value) !== '');
        }

        $this->data['product'] = array_merge($this->data['product'], array_intersect_key($fields, array_flip(['name', 'sector', 'storage', 'batch_code', 'activity', 'recall_example'])));
    }

    /**
     * @param  array<string, string>  $name
     * @param  array{type: string, ref: string, reason: ?string}  $origin
     * @param  string|null  $after  the stage key to insert after, 'start', or null for the end
     */
    public function addStage(array $name, bool $conditional, array $origin, ?string $after = null, ?string $status = null): string
    {
        if (trim($name['ar'] ?? '') === '') {
            throw new DraftException('A stage needs an Arabic name.');
        }

        $stage = [
            'key' => $this->nextKey(),
            'name' => array_filter($name, fn (?string $value): bool => $value !== null && trim($value) !== ''),
            'is_conditional' => $conditional,
            'origin' => $origin,
            'status' => $this->status($origin, $status),
            'hazards' => [],
        ];

        $this->insertStage($stage, $after);

        return $stage['key'];
    }

    /**
     * Copies stages of a library product (all, or the given stage codes, in the product's order) with their hazards,
     * S×L, classes, control measures and every limit option.
     *
     * @param  list<string>|null  $stageCodes
     * @return list<string> the new stage keys
     */
    public function copyStagesFrom(string $productCode, ?array $stageCodes = null, ?string $after = null, string $status = self::ACCEPTED, ?string $reason = null): array
    {
        $product = Product::query()->whereNull('client_id')->where('code', $productCode)->first();

        if ($product === null) {
            throw new DraftException("No library product {$productCode}.");
        }

        $stages = $product->stages()->with(['hazards' => fn ($query) => $query->with(['generalHazard', 'criticalLimits'])->orderBy('id')])->get();

        if ($stageCodes !== null) {
            $stages = $stages->filter(fn (ProductStage $stage): bool => in_array($stage->code, $stageCodes, true));

            if ($stages->count() !== count(array_unique($stageCodes))) {
                throw new DraftException("Some of these stages are not stages of {$productCode}: ".implode(', ', $stageCodes).'.');
            }
        }

        $keys = [];

        foreach ($stages as $stage) {
            $origin = self::origin('similar', "{$product->code} · {$stage->code}", $reason);
            $key = $this->addStage($stage->getTranslations('name'), (bool) $stage->is_conditional, $origin, $after, $status);
            $after = $key;
            $keys[] = $key;

            foreach ($stage->hazards as $hazard) {
                $this->appendCopiedHazard($key, $hazard, $product);
            }
        }

        return $keys;
    }

    /**
     * @param  array{name: array<string, string>, group: ?string}|null  $newHazard
     * @param  array{type: string, ref: string, reason: ?string}  $origin
     */
    public function addHazard(string $stageKey, ?string $hazardCode, ?array $newHazard, ?int $severity, ?int $likelihood, ?string $planClass, ?string $controlMeasure, array $origin, ?string $status = null): string
    {
        [$stageIndex] = $this->locate($stageKey, 'stage');

        if ($hazardCode !== null) {
            if (! GeneralHazard::query()->where('code', $hazardCode)->exists()) {
                throw new DraftException("No general hazard {$hazardCode}: use search_general_hazards.");
            }

            foreach ($this->data['stages'][$stageIndex]['hazards'] as $hazard) {
                if (($hazard['hazard'] ?? null) === $hazardCode && $hazard['status'] !== self::REJECTED) {
                    throw new DraftException("{$hazardCode} is already at this stage ({$hazard['key']}).");
                }
            }
        } elseif ($newHazard === null || trim($newHazard['name']['ar'] ?? '') === '') {
            throw new DraftException('A hazard needs a library code (LH-xx) or a new hazard with an Arabic name.');
        }

        if ($newHazard !== null && ($newHazard['group'] ?? null) !== null && HazardGroup::tryFrom((string) $newHazard['group']) === null) {
            throw new DraftException('Unknown hazard group: '.implode(', ', array_column(HazardGroup::cases(), 'value')).'.');
        }

        $hazard = [
            'key' => $this->nextKey(),
            'hazard' => $hazardCode,
            'new_hazard' => $hazardCode === null ? ['name' => array_filter($newHazard['name']), 'group' => $newHazard['group'] ?? null] : null,
            'severity' => $this->rating($severity),
            'likelihood' => $this->rating($likelihood),
            'sl_origin' => null,
            'sl_status' => null,
            'plan_class' => $this->planClass($planClass),
            'control_measure' => $controlMeasure === null || trim($controlMeasure) === '' ? [] : ['ar' => trim($controlMeasure)],
            'justification' => [],
            'origin' => $origin,
            // A proposed new library hazard always waits for the admin.
            'status' => $hazardCode === null ? self::SUGGESTED : $this->status($origin, $status),
            'limits' => [],
        ];

        $this->data['stages'][$stageIndex]['hazards'][] = $hazard;

        return $hazard['key'];
    }

    /**
     * Changes a hazard's S×L, class or control measure. The assistant's own rating is a suggestion on the hazard
     * (sl_status suggested) until the admin accepts it; the admin's own words apply at once.
     *
     * @param  array{type: string, ref: string, reason: ?string}  $origin
     */
    public function setHazard(string $key, ?int $severity, ?int $likelihood, ?string $planClass, ?string $controlMeasure, array $origin): void
    {
        [$stage, $index] = $this->locate($key, 'hazard');
        $hazard = &$this->data['stages'][$stage]['hazards'][$index];

        if ($severity !== null || $likelihood !== null) {
            $hazard['severity'] = $this->rating($severity) ?? $hazard['severity'];
            $hazard['likelihood'] = $this->rating($likelihood) ?? $hazard['likelihood'];
            $hazard['sl_origin'] = $origin;
            $hazard['sl_status'] = $origin['type'] === 'assistant' ? self::SUGGESTED : self::ACCEPTED;
        }

        if ($planClass !== null) {
            $hazard['plan_class'] = $this->planClass($planClass);
        }

        if ($controlMeasure !== null && trim($controlMeasure) !== '') {
            $hazard['control_measure'] = ['ar' => trim($controlMeasure)];
        }
    }

    /**
     * Fills a hazard's missing S×L with a suggestion worked out from the library (DraftGapFinder).
     *
     * @param  array{type: string, ref: string, reason: ?string}  $origin
     */
    public function suggestRating(string $key, int $severity, int $likelihood, array $origin): void
    {
        [$stage, $index] = $this->locate($key, 'hazard');
        $hazard = &$this->data['stages'][$stage]['hazards'][$index];
        $hazard['severity'] = $this->rating($severity);
        $hazard['likelihood'] = $this->rating($likelihood);
        $hazard['sl_origin'] = $origin;
        $hazard['sl_status'] = self::SUGGESTED;
    }

    /**
     * Copies an existing limit of the library onto a hazard of the draft, by its code. The values are read from the
     * database: nothing of the limit comes from the caller.
     */
    public function copyLimit(string $hazardKey, string $limitCode, string $status = self::ACCEPTED, ?string $reason = null): string
    {
        [$stage, $index] = $this->locate($hazardKey, 'hazard');
        $limit = StageCriticalLimit::query()->where('code', $limitCode)
            ->whereHas('stageHazard.stage.product', fn ($query) => $query->whereNull('client_id'))
            ->with('stageHazard.stage.product')
            ->first();

        if ($limit === null) {
            throw new DraftException("No library limit {$limitCode}: take limit codes from get_product_plan.");
        }

        if (! self::limitHasValue(self::limitFields($limit))) {
            throw new DraftException("{$limitCode} is an empty card with no limit to copy.");
        }

        $copy = [
            'key' => $this->nextKey(),
            'fields' => self::limitFields($limit),
            'origin' => self::origin('similar', $limit->stageHazard->stage->product->code.' · '.$limit->code, $reason),
            'status' => $status,
        ];

        $this->data['stages'][$stage]['hazards'][$index]['limits'][] = $copy;

        return $copy['key'];
    }

    /**
     * A limit read from the uploaded workbook (WorkbookDraftReader only).
     *
     * @param  array<string, mixed>  $fields
     */
    public function addWorkbookLimit(string $hazardKey, array $fields, string $ref): string
    {
        [$stage, $index] = $this->locate($hazardKey, 'hazard');
        $limit = [
            'key' => $this->nextKey(),
            'fields' => array_intersect_key($fields, array_flip(self::LIMIT_FIELDS)),
            'origin' => self::origin('excel', $ref),
            'status' => self::ACCEPTED,
        ];

        $this->data['stages'][$stage]['hazards'][$index]['limits'][] = $limit;

        return $limit['key'];
    }

    /**
     * What a key is: 'stage', 'hazard' or 'limit'.
     */
    public function kindOf(string $key): string
    {
        [, $hazard, $limit] = $this->locate($key);

        return $limit !== null ? 'limit' : ($hazard !== null ? 'hazard' : 'stage');
    }

    /**
     * The admin edits a stage on the draft page.
     *
     * @param  array<string, string>  $name
     */
    public function updateStage(string $key, array $name, bool $conditional): void
    {
        $this->renameStage($key, $name);
        [$stage] = $this->locate($key, 'stage');
        $this->data['stages'][$stage]['is_conditional'] = $conditional;
    }

    /**
     * The admin edits a hazard on the draft page: an S×L they type counts as theirs (accepted); an empty class or
     * control measure clears it.
     */
    public function updateHazard(string $key, ?int $severity, ?int $likelihood, ?string $planClass, string $controlMeasure): void
    {
        [$stage, $index] = $this->locate($key, 'hazard');
        $hazard = &$this->data['stages'][$stage]['hazards'][$index];

        if ($severity !== $hazard['severity'] || $likelihood !== $hazard['likelihood'] || ($hazard['sl_status'] ?? null) !== null) {
            $hazard['severity'] = $this->rating($severity);
            $hazard['likelihood'] = $this->rating($likelihood);
            $hazard['sl_origin'] = self::origin('admin', 'edit');
            $hazard['sl_status'] = self::ACCEPTED;
        }

        $hazard['plan_class'] = $this->planClass($planClass);
        $hazard['control_measure'] = trim($controlMeasure) === '' ? [] : array_filter([...$hazard['control_measure'], 'ar' => trim($controlMeasure)]);
    }

    /**
     * The admin edits a limit on the draft page. The values are the admin's own, so the limit's origin becomes the
     * admin (with where it came from before). The assistant has no way to call this.
     *
     * @param  array<string, mixed>  $fields
     */
    public function updateLimit(string $key, array $fields): void
    {
        [$stage, $hazard, $index] = $this->locate($key, 'limit');
        $limit = &$this->data['stages'][$stage]['hazards'][$hazard]['limits'][$index];
        $fields = array_intersect_key($fields, array_flip(self::LIMIT_FIELDS));

        foreach (array_intersect(self::LIMIT_TRANSLATABLE, array_keys($fields)) as $field) {
            $fields[$field] = array_filter([...(array) ($limit['fields'][$field] ?? []), 'ar' => $fields[$field]['ar'] ?? null]);
        }

        $limit['fields'] = array_merge($limit['fields'], $fields);
        // The admin's values now, with where the limit first came from (a workbook row or a library limit code).
        $limit['origin'] = self::origin('admin', $limit['origin']['ref']);
        $limit['status'] = self::ACCEPTED;
    }

    public function renameStage(string $key, array $name): void
    {
        [$stage] = $this->locate($key, 'stage');

        if (trim($name['ar'] ?? '') === '') {
            throw new DraftException('A stage needs an Arabic name.');
        }

        $this->data['stages'][$stage]['name'] = array_filter($name, fn (?string $value): bool => $value !== null && trim($value) !== '');
    }

    public function moveStage(string $key, ?string $after): void
    {
        [$index] = $this->locate($key, 'stage');
        $stage = $this->data['stages'][$index];
        array_splice($this->data['stages'], $index, 1);
        $this->insertStage($stage, $after);
    }

    /**
     * Removes a stage, a hazard or a limit from the draft.
     */
    public function remove(string $key): void
    {
        [$stage, $hazard, $limit] = $this->locate($key);

        if ($limit !== null) {
            array_splice($this->data['stages'][$stage]['hazards'][$hazard]['limits'], $limit, 1);
        } elseif ($hazard !== null) {
            array_splice($this->data['stages'][$stage]['hazards'], $hazard, 1);
        } else {
            array_splice($this->data['stages'], $stage, 1);
        }
    }

    /**
     * The admin accepts or rejects a suggestion: an item (k12) or a suggested S×L (k12:sl).
     */
    public function decide(string $key, bool $accept): void
    {
        $status = $accept ? self::ACCEPTED : self::REJECTED;

        if (str_ends_with($key, ':sl')) {
            [$stage, $index] = $this->locate(substr($key, 0, -3), 'hazard');
            $hazard = &$this->data['stages'][$stage]['hazards'][$index];
            $hazard['sl_status'] = $status;

            return;
        }

        [$stage, $hazard, $limit] = $this->locate($key);

        if ($limit !== null) {
            $this->data['stages'][$stage]['hazards'][$hazard]['limits'][$limit]['status'] = $status;
        } elseif ($hazard !== null) {
            $this->data['stages'][$stage]['hazards'][$hazard]['status'] = $status;
        } else {
            $this->data['stages'][$stage]['status'] = $status;
        }
    }

    public function note(string $note): void
    {
        $this->data['notes'][] = mb_substr($note, 0, str_starts_with($note, self::MESSAGE) ? 2000 : 500);
    }

    public function wasChecked(string $signature): bool
    {
        return in_array($signature, $this->data['checked'], true);
    }

    public function markChecked(string $signature): void
    {
        if (! $this->wasChecked($signature)) {
            $this->data['checked'][] = $signature;
        }
    }

    /**
     * The limit fields of a library limit, translatable ones as {ar, en}.
     *
     * @return array<string, mixed>
     */
    public static function limitFields(StageCriticalLimit $limit): array
    {
        $fields = [];

        foreach (self::LIMIT_FIELDS as $field) {
            $fields[$field] = in_array($field, self::LIMIT_TRANSLATABLE, true)
                ? array_filter($limit->getTranslations($field))
                : $limit->getAttribute($field);
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public static function limitHasValue(array $fields): bool
    {
        foreach (self::LIMIT_VALUE_FIELDS as $field) {
            $value = $fields[$field] ?? null;

            if (is_array($value) ? array_filter($value, fn (mixed $text): bool => trim((string) $text) !== '') !== [] : ($value !== null && trim((string) $value) !== '')) {
                return true;
            }
        }

        return false;
    }

    /**
     * The draft rule on limits, checked whenever the draft is saved: a limit with a value comes from the workbook or
     * from an existing limit of the library.
     */
    private function assertValid(): void
    {
        foreach ($this->data['stages'] as $stage) {
            foreach ($stage['hazards'] as $hazard) {
                foreach ($hazard['limits'] as $limit) {
                    if (! self::limitHasValue($limit['fields'] ?? [])) {
                        continue;
                    }

                    $type = $limit['origin']['type'] ?? null;

                    // 'admin' only through updateLimit(): the admin's own edit on the draft page.
                    if (! in_array($type, ['excel', 'similar', 'admin'], true)) {
                        throw new DraftException('A critical limit value can only come from the uploaded workbook or be copied from a library limit (copy_limit).');
                    }

                    if ($type === 'similar') {
                        $code = trim((string) strrchr(' '.($limit['origin']['ref'] ?? ''), ' '));

                        if (! StageCriticalLimit::query()->where('code', $code)->exists()) {
                            throw new DraftException("The limit {$code} this copy points at does not exist.");
                        }
                    }
                }
            }
        }
    }

    private function appendCopiedHazard(string $stageKey, StageHazard $hazard, Product $product): void
    {
        [$stageIndex] = $this->locate($stageKey, 'stage');
        $origin = self::origin('similar', $product->code.' · '.$hazard->stage->code.' · '.$hazard->generalHazard->code);
        $copy = [
            'key' => $this->nextKey(),
            'hazard' => $hazard->generalHazard->code,
            'new_hazard' => null,
            'severity' => $hazard->severity,
            'likelihood' => $hazard->likelihood,
            'sl_origin' => null,
            'sl_status' => null,
            'plan_class' => $hazard->plan_class?->value,
            'control_measure' => array_filter($hazard->getTranslations('control_measure')),
            'justification' => array_filter($hazard->getTranslations('justification')),
            'origin' => $origin,
            'status' => self::ACCEPTED,
            'limits' => [],
        ];

        foreach ($hazard->criticalLimits as $limit) {
            $fields = self::limitFields($limit);

            if (self::limitHasValue($fields)) {
                $copy['limits'][] = [
                    'key' => $this->nextKey(),
                    'fields' => $fields,
                    'origin' => self::origin('similar', "{$product->code} · {$limit->code}"),
                    'status' => self::ACCEPTED,
                ];
            }
        }

        $this->data['stages'][$stageIndex]['hazards'][] = $copy;
    }

    /**
     * @param  array<string, mixed>  $stage
     */
    private function insertStage(array $stage, ?string $after): void
    {
        if ($after === 'start') {
            array_unshift($this->data['stages'], $stage);

            return;
        }

        if ($after === null) {
            $this->data['stages'][] = $stage;

            return;
        }

        [$index] = $this->locate($after, 'stage');
        array_splice($this->data['stages'], $index + 1, 0, [$stage]);
    }

    /**
     * Where a key is: [stage index, hazard index or null, limit index or null].
     *
     * @return array{0: int, 1: ?int, 2: ?int}
     */
    private function locate(string $key, ?string $kind = null): array
    {
        foreach ($this->data['stages'] as $s => $stage) {
            if ($stage['key'] === $key) {
                return $kind === null || $kind === 'stage' ? [$s, null, null] : throw new DraftException("{$key} is a stage, not a {$kind}.");
            }

            foreach ($stage['hazards'] as $h => $hazard) {
                if ($hazard['key'] === $key) {
                    return $kind === null || $kind === 'hazard' ? [$s, $h, null] : throw new DraftException("{$key} is a hazard, not a {$kind}.");
                }

                foreach ($hazard['limits'] as $l => $limit) {
                    if ($limit['key'] === $key) {
                        return $kind === null || $kind === 'limit' ? [$s, $h, $l] : throw new DraftException("{$key} is a limit, not a {$kind}.");
                    }
                }
            }
        }

        throw new DraftException("No {$key} in this draft: read it with get_draft.");
    }

    /**
     * The assistant's own suggestions always wait for the admin.
     *
     * @param  array{type: string}  $origin
     */
    private function status(array $origin, ?string $status): string
    {
        if ($origin['type'] === 'assistant') {
            return self::SUGGESTED;
        }

        return in_array($status, [self::ACCEPTED, self::SUGGESTED], true) ? $status : self::ACCEPTED;
    }

    private function rating(?int $value): ?int
    {
        if ($value === null) {
            return null;
        }

        if ($value < 1 || $value > 5) {
            throw new DraftException('Severity and likelihood are 1 to 5.');
        }

        return $value;
    }

    private function planClass(?string $class): ?string
    {
        if ($class === null || trim($class) === '') {
            return null;
        }

        return StageHazardClass::tryFrom(strtoupper(trim($class)))?->value
            ?? throw new DraftException('A class is CCP, OPRP or PRP.');
    }

    private function nextKey(): string
    {
        return 'k'.$this->data['next']++;
    }
}
