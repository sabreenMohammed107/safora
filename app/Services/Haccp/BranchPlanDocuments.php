<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Models\BranchPlanDocument;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\HaccpPlanRef;
use App\Models\Product;
use App\Models\StageCriticalLimit;
use App\Services\Forms\FormText;
use App\Services\Translation\NameText;

/**
 * The HACCP plan document of a branch product in the portal («بيانات الخطة», 11_ClientCenter): the same
 * document as the admin's (ProductPlanDocument, 5_HACCPPlans), where
 *
 * - the stages, hazards and limits are the branch's plan (its copy, else SAFORA's: ProductPlans), edited on
 *   the plan page, never here;
 * - the document control, product description, raw materials and the site tables (HACCP team, PRP matrix,
 *   verification) are SAFORA's until the branch saves its own copy (BranchPlanDocument), completed with the
 *   facility's own data. Restoring drops the copy.
 */
final class BranchPlanDocuments
{
    /** The site tables a branch completes, with their columns. */
    public const array SITE_TABLES = [
        'team' => ['role', 'title', 'qualification', 'responsibilities', 'backup', 'evidence'],
        'prp' => ['name', 'controls', 'frequency', 'owner', 'record'],
        'verify' => ['type', 'activity', 'criterion', 'freq', 'owner', 'record', 'onFail'],
    ];

    /** Document-control fields of the plan. */
    public const array DOC_FIELDS = ['version', 'issueDate', 'reviewCycle', 'scope', 'docStatus'];

    private const int MAX_ROWS = 100;

    public function __construct(
        private readonly ProductPlanDocument $documents,
        private readonly ProductPlans $plans,
    ) {}

    public function copy(ClientBranch $branch, Product $product): ?BranchPlanDocument
    {
        return BranchPlanDocument::query()->where('branch_id', $branch->id)->where('product_id', $product->id)->first();
    }

    /**
     * The document as the page edits it: SAFORA's document, the branch's plan, and the branch's own data if it
     * saved a copy.
     *
     * @return array<string, mixed>
     */
    public function build(Product $product, ?ClientBranch $branch, ?BranchPlanDocument $copy = null): array
    {
        $document = $this->documents->build($product);
        $slice = $this->plans->plan($branch, $product);

        $document['flow'] = array_map(fn (array $stage): array => [
            'code' => $stage['code'], 'name' => PlanSlice::text($stage['name'] ?? null), 'cond' => (bool) $stage['cond'],
        ], $slice->stages());
        $document['hazards'] = array_map(fn (array $hazard): array => [
            'id' => $hazard['stage'].'|'.$hazard['hazard'], 'stage' => $hazard['stage'], 'hazard' => $hazard['hazard'],
            's' => $hazard['s'], 'l' => $hazard['l'], 'cls' => $hazard['cls'] ?? '',
            'measure' => PlanSlice::text($hazard['measure'] ?? null), 'just' => PlanSlice::text($hazard['just'] ?? null), 'cand' => (bool) $hazard['cand'],
        ], $slice->hazards());
        $document['limits'] = array_map(fn (array $limit): array => [
            'code' => $limit['code'], 'card' => $limit['card'], 'opt' => $limit['opt'], 'stage' => $limit['stage'], 'hazard' => $limit['hazard'],
            'label' => PlanSlice::text($limit['label'] ?? null), 'summary' => self::limitSummary($limit),
            'text' => PlanSlice::text($limit['text'] ?? null), 'mon' => PlanSlice::text($limit['mon'] ?? null), 'resp' => PlanSlice::text($limit['resp'] ?? null),
            'corr' => PlanSlice::text($limit['corr'] ?? null), 'ver' => PlanSlice::text($limit['ver'] ?? null), 'def' => (bool) $limit['def'],
        ], $slice->allLimits());

        $document['refs'] = $this->saforaTables();

        if ($copy !== null) {
            $data = $copy->data;

            foreach (self::DOC_FIELDS as $field) {
                $document[$field] = (string) ($data[$field] ?? '');
            }

            $document['product'] = ProductPlanDocument::descriptionRows($data['description'] ?? [], $data['extra'] ?? []);
            $document['raw'] = $data['raw'] ?? [];
            $document['rawEdited'] = true;
            $document['refs'] = array_merge($document['refs'], array_intersect_key($data['refs'] ?? [], self::SITE_TABLES));
        }

        return $document;
    }

    /**
     * Saves the branch's own copy of the document (the first save creates it and is logged on the client
     * timeline, and remembers SAFORA's document at that moment).
     *
     * @param  array<string, mixed>  $plan  validated by Portal\PlanDocumentRequest
     */
    public function saveForBranch(ClientBranch $branch, Product $product, array $plan, ClientUser $user): BranchPlanDocument
    {
        $copy = BranchPlanDocument::query()->firstOrNew(['branch_id' => $branch->id, 'product_id' => $product->id]);
        $created = ! $copy->exists;
        ['description' => $description, 'extra' => $extra] = ProductPlanDocument::cleanDescription($plan['product']);

        $copy->fill([
            'client_id' => $branch->client_id,
            'data' => [
                ...array_combine(self::DOC_FIELDS, array_map(fn (string $field): string => trim((string) ($plan[$field] ?? '')), self::DOC_FIELDS)),
                'description' => $description,
                'extra' => $extra,
                'raw' => ProductPlanDocument::cleanRaw($plan['raw']),
                'refs' => $this->cleanTables($plan['refs'] ?? []),
            ],
            'updated_by' => $user->id,
        ]);

        if ($created) {
            $copy->base_signature = $this->saforaSignature($product);
        }

        $copy->save();
        $copy->touch();

        if ($created) {
            $branch->client->logActivity('plan_document_copied', ['code' => $product->code, 'branch' => NameText::of($branch)], $user);
        }

        return $copy;
    }

    /**
     * Drops the branch's copy so it reads SAFORA's document again.
     */
    public function restoreForBranch(ClientBranch $branch, Product $product, ClientUser $user): bool
    {
        $deleted = BranchPlanDocument::query()->where('branch_id', $branch->id)->where('product_id', $product->id)->delete() > 0;

        if ($deleted) {
            $branch->client->logActivity('plan_document_restored', ['code' => $product->code, 'branch' => NameText::of($branch)], $user);
        }

        return $deleted;
    }

    /**
     * Whether SAFORA changed its document since the branch copied it.
     */
    public function isOutdated(BranchPlanDocument $copy, Product $product): bool
    {
        return $copy->base_signature !== null && $copy->base_signature !== $this->saforaSignature($product);
    }

    /**
     * Fingerprint of SAFORA's document for this product (the parts a branch copies).
     */
    public function saforaSignature(Product $product): string
    {
        $detail = $product->planDetail()->first();
        $refs = HaccpPlanRef::query()->whereIn('key', array_keys(self::SITE_TABLES))->orderBy('key')->pluck('data', 'key');

        return sha1((string) json_encode([
            $detail?->only(['version', 'issue_date', 'review_cycle', 'scope', 'doc_status', 'description', 'extra_rows', 'raw_materials']),
            $refs,
        ], JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * SAFORA's site tables in the current language: the HACCP team, the PRP matrix (with the facility's owner and
     * record columns) and the verification programme.
     *
     * @return array<string, list<array<string, string>>>
     */
    public function saforaTables(): array
    {
        $locale = app()->getLocale();
        $refs = HaccpPlanRef::query()->whereIn('key', array_keys(self::SITE_TABLES))->pluck('data', 'key');
        $text = fn (mixed $value): string => is_array($value) ? FormText::in($value, $locale) : FormText::plainIn((string) ($value ?? ''), $locale);
        $tables = [];

        foreach (self::SITE_TABLES as $key => $columns) {
            $tables[$key] = array_values(array_map(function (array $row, int $index) use ($key, $columns, $text): array {
                $values = array_combine($columns, array_map(fn (string $column): string => $text($row[$column] ?? ''), $columns));

                if ($key === 'prp') {
                    $values['owner'] = $values['owner'] ?: __('plans.prp.owner_value');
                    $values['record'] = $values['record'] ?: __('plans.prp.record_value', ['code' => sprintf('PRP-%02d', $index + 1)]);
                }

                return $values;
            }, array_values($refs[$key] ?? []), array_keys(array_values($refs[$key] ?? []))));
        }

        return $tables;
    }

    /**
     * Only the known columns of each site table, trimmed; rows left empty are dropped.
     *
     * @param  array<string, mixed>  $tables
     * @return array<string, list<array<string, string>>>
     */
    private function cleanTables(array $tables): array
    {
        $clean = [];

        foreach (self::SITE_TABLES as $key => $columns) {
            $rows = array_map(fn (mixed $row): array => array_combine($columns, array_map(
                fn (string $column): string => mb_substr(trim((string) (is_array($row) ? ($row[$column] ?? '') : '')), 0, 2000),
                $columns,
            )), array_values((array) ($tables[$key] ?? [])));

            $clean[$key] = array_slice(array_values(array_filter($rows, fn (array $row): bool => implode('', $row) !== '')), 0, self::MAX_ROWS);
        }

        return $clean;
    }

    /**
     * A limit of a plan slice as one short line ("≥ 72 °C · ≥ 15 s"), or '' when it has no value yet.
     *
     * @param  array<string, mixed>  $limit
     */
    private static function limitSummary(array $limit): string
    {
        if (($limit['v1'] ?? null) === null && ($limit['op'] ?? null) !== 'Validated') {
            return '';
        }

        $model = new StageCriticalLimit;
        $model->setRawAttributes([
            'operator' => $limit['op'] ?? null, 'target_value' => $limit['v1'] ?? null, 'value2' => $limit['v2'] ?? null, 'unit' => $limit['unit'] ?? null,
            'time_operator' => $limit['top'] ?? null, 'time_value' => $limit['tv'] ?? null, 'time_unit' => $limit['tu'] ?? null,
        ]);

        return $model->summary();
    }
}
