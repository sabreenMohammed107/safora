<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Models\BranchTraceFile;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\Product;
use App\Models\ProductTraceFile;
use App\Services\Translation\NameText;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;

/**
 * A product's traceability & recall file (6_TraceabilityRecall.html): the eleven forms TR-F01 … TR-F11.
 * Without a saved file it is generated from one template filled with the product's batch code, recall
 * example, storage type and recipe; a saved file replaces it until it is reset to the template.
 * A client branch reads that file until its first save keeps its own copy (BranchTraceFile).
 */
final class ProductTraceDocument
{
    private const array COLD_STORAGE = ['FROZEN', 'CHILLED'];

    /** Sample files whose chilled product keeps the cold chain although its storage type does not say so. */
    private const array COLD_SAMPLES = ['PRD-0003'];

    public function __construct(private readonly RawMaterialLibrary $raw) {}

    /**
     * The trace file of one product: the branch's copy when given, else SAFORA's saved file, else the
     * template filled from the product's data.
     *
     * @return array<string, mixed>
     */
    public function build(Product $product, ?BranchTraceFile $branchFile = null): array
    {
        $product->loadMissing(['sector', 'storageType', 'planDetail', 'traceFile']);
        $storage = (string) $product->storageType?->code;
        $sample = Lang::has('trace.template.samples.'.$product->code) ? (array) __('trace.template.samples.'.$product->code) : [];
        $materials = $this->materials($product);
        $saved = $product->traceFile;

        $values = [
            'batch' => $product->batch_code ?: 'PRD',
            'name' => (string) $product->name,
            'size' => $sample['size'] ?? '',
            'supplier' => $sample['supplier'] ?? $this->mainSupplier($materials['list']),
            'hazard' => (string) $product->recall_example ?: __('trace.template.default_hazard'),
            'location' => $sample['location'] ?? __('trace.template.store.'.(in_array($storage, ['FROZEN', 'CHILLED', 'DRY', 'AMBIENT_CONTROLLED'], true) ? $storage : 'UNSPECIFIED')),
            'cold' => in_array($product->code, self::COLD_SAMPLES, true) || in_array($storage, self::COLD_STORAGE, true),
            'invoice' => sprintf('%02d', (int) preg_replace('/\D/', '', $product->code)),
        ];

        return [
            'id' => $product->code,
            'batch' => $values['batch'],
            'name' => $values['name'],
            'nameEn' => app()->getLocale() === 'en' ? '' : (string) $product->getTranslation('name', 'en', false),
            'category' => (string) $product->activity,
            'recall' => (string) $product->recall_example,
            'sectorName' => (string) $product->sector?->name,
            'storageName' => (string) $product->storageType?->name,
            'icon' => ProductPlanDocument::SECTOR_ICONS[$product->sector?->key] ?? 'fa-box',
            'cold' => $values['cold'],
            'materials' => $materials['list'],
            'materialsEdited' => $materials['edited'],
            'notes' => match (true) {
                $branchFile !== null => (string) $branchFile->notes,
                $saved !== null => (string) $saved->notes,
                default => __('trace.default_notes'),
            },
            'records' => match (true) {
                $branchFile !== null => $this->complete($branchFile->records),
                $saved !== null => $this->complete($saved->records),
                default => $this->template($values),
            },
            'edited' => $saved !== null,
            'branchCopy' => $branchFile !== null,
            'savedAt' => ($branchFile ?? $saved)?->updated_at?->toIso8601String(),
        ];
    }

    /**
     * The eleven forms as the trace screens draw them: code, layout, icon, labels and fields (select options translated).
     *
     * @return array<string, array{code: string, mode: string, icon: string, label: string, desc: string, preview: bool, fields: list<array<string, mixed>>}>
     */
    public function formSchema(): array
    {
        return collect(LibrarySchema::traceTabs())->map(fn (array $tab, string $key): array => [
            'code' => $tab['code'],
            'mode' => $tab['mode'],
            'icon' => $tab['icon'],
            'label' => __('library.trace.tabs.'.$key),
            'desc' => __('trace.tabs.'.$key),
            'preview' => $key === 'tr10',
            'fields' => array_map(fn (array $field): array => [
                'key' => $field['key'],
                'type' => $field['type'],
                'label' => __('library.columns.'.$field['key']),
                'full' => $field['type'] === 'textarea',
                'options' => collect($field['options'] ?? [])->mapWithKeys(fn (string $option): array => [$option => __('library.options.'.$option)])->all(),
                'hint' => ['date' => 'DD/MM/YYYY', 'datetime' => 'DD/MM/YYYY – HH:MM', 'time' => 'HH:MM'][$field['type']] ?? '',
            ], $tab['fields']),
        ])->all();
    }

    /**
     * Saves the file's notes and rows (only the known fields of each form).
     *
     * @param  array<string, list<array<string, mixed>>>  $records
     */
    public function save(Product $product, ?string $notes, array $records): ProductTraceFile
    {
        $file = ProductTraceFile::query()->updateOrCreate(['product_id' => $product->id], ['notes' => $notes, 'records' => $this->clean($records)]);
        $file->touch();

        return $file;
    }

    /**
     * The branch's own copies, keyed by product id.
     *
     * @return Collection<int, BranchTraceFile>
     */
    public function branchFiles(ClientBranch $branch): Collection
    {
        return BranchTraceFile::query()->where('branch_id', $branch->id)->get()->keyBy('product_id');
    }

    public function branchFile(ClientBranch $branch, Product $product): ?BranchTraceFile
    {
        return BranchTraceFile::query()->where('branch_id', $branch->id)->where('product_id', $product->id)->first();
    }

    /**
     * Saves the branch's own copy of the file (the first save creates it and is logged on the client timeline).
     *
     * @param  array<string, list<array<string, mixed>>>  $records
     */
    public function saveForBranch(ClientBranch $branch, Product $product, ?string $notes, array $records, ClientUser $user): BranchTraceFile
    {
        $file = BranchTraceFile::query()->firstOrNew(['branch_id' => $branch->id, 'product_id' => $product->id]);
        $created = ! $file->exists;

        $file->fill(['client_id' => $branch->client_id, 'notes' => $notes, 'records' => $this->clean($records), 'updated_by' => $user->id]);
        $file->save();
        $file->touch();

        if ($created) {
            $branch->client->logActivity('trace_copied', ['code' => $product->code, 'branch' => NameText::of($branch)], $user);
        }

        return $file;
    }

    /**
     * Drops the branch's copy so it reads SAFORA's file again.
     */
    public function restoreForBranch(ClientBranch $branch, Product $product, ClientUser $user): bool
    {
        $deleted = BranchTraceFile::query()->where('branch_id', $branch->id)->where('product_id', $product->id)->delete() > 0;

        if ($deleted) {
            $branch->client->logActivity('trace_restored', ['code' => $product->code, 'branch' => NameText::of($branch)], $user);
        }

        return $deleted;
    }

    /**
     * Only the known fields of each form, as trimmed strings.
     *
     * @param  array<string, list<array<string, mixed>>>  $records
     * @return array<string, list<array<string, string>>>
     */
    private function clean(array $records): array
    {
        $clean = [];

        foreach (LibrarySchema::traceTabs() as $tab => $definition) {
            $keys = array_column($definition['fields'], 'key');
            $clean[$tab] = array_map(fn (array $row): array => array_map(
                fn (mixed $value): string => mb_substr(trim((string) $value), 0, 2000),
                array_intersect_key(array_merge(array_fill_keys($keys, ''), $row), array_flip($keys)),
            ), array_values($records[$tab] ?? []));
        }

        return $clean;
    }

    /**
     * Drops the saved file so the template is generated again.
     */
    public function reset(Product $product): void
    {
        ProductTraceFile::query()->where('product_id', $product->id)->delete();
    }

    /**
     * Products with a saved trace file.
     *
     * @return list<string>
     */
    public function editedCodes(): array
    {
        return Product::query()->whereHas('traceFile')->orderBy('code')->pluck('code')->all();
    }

    /**
     * The recipe the HACCP plan shows: its saved edit, or the suggested one.
     *
     * @return array{edited: bool, list: list<array{name: string, pct: float|null, main: bool}>}
     */
    private function materials(Product $product): array
    {
        $rows = $product->planDetail?->raw_materials;
        $edited = $rows !== null;
        $rows ??= $this->raw->suggested($product->code);

        return ['edited' => $edited, 'list' => array_map(fn (array $row): array => [
            'name' => (string) $row['name'],
            'pct' => $row['pct'] === null || $row['pct'] === '' ? null : (float) $row['pct'],
            'main' => ($row['role'] ?? '') === 'main',
        ], $rows)];
    }

    /**
     * "Main material / supplier" of TR-F01: the main ingredient(s), else the two largest ingredients.
     *
     * @param  list<array{name: string, pct: float|null, main: bool}>  $materials
     */
    private function mainSupplier(array $materials): string
    {
        $main = array_column(array_filter($materials, fn (array $m): bool => $m['main']), 'name');

        if ($main === []) {
            $ranked = array_filter($materials, fn (array $m): bool => $m['pct'] !== null);
            usort($ranked, fn (array $a, array $b): int => $b['pct'] <=> $a['pct']);
            $main = array_column(array_slice($ranked, 0, 2), 'name');
        }

        return $main !== [] ? __('trace.template.approved_supplier', ['materials' => implode(' / ', $main)]) : __('trace.template.main_material');
    }

    /**
     * Every form present, even when a saved file predates one.
     *
     * @param  array<string, mixed>  $records
     * @return array<string, list<array<string, string>>>
     */
    private function complete(array $records): array
    {
        return array_map(fn (string $tab): array => array_values($records[$tab] ?? []), array_combine(array_keys(LibrarySchema::traceTabs()), array_keys(LibrarySchema::traceTabs())));
    }

    /**
     * THE template: one trace file (TR-F01 … TR-F11) filled with a product's values. Select fields hold option keys.
     *
     * @param  array{batch: string, name: string, size: string, supplier: string, hazard: string, location: string, cold: bool, invoice: string}  $t
     * @return array<string, list<array<string, string>>>
     */
    private function template(array $t): array
    {
        $batch = $t['batch'].'-260904-01';
        $invoice = fn (string $number): string => 'INV-'.$t['invoice'].$number;
        $size = $t['size'] !== '' ? $t['name'].' – '.$t['size'] : $t['name'];
        $tx = fn (string $key): string => (string) __('trace.template.'.$key);

        return [
            'tr01' => [['batchCode' => $batch, 'productSize' => $size, 'prodDate' => '04/09/2026', 'mainSupplier' => $t['supplier'], 'supplierBatch' => 'SUP-'.$t['batch'].'-240903-B07',
                'receivedDate' => '03/09/2026', 'receivedQty' => $tx('received_qty'), 'receiptStatus' => 'accepted',
                'packagingBatch' => 'PKG-'.$t['batch'].'-0826-31', 'closureBatch' => 'CLS-'.$t['batch'].'-0826-14', 'labelBatch' => 'LBL-'.$t['batch'].'-0904-08',
                'supervisor' => $tx('supervisor'), 'notes' => $tx('tr01_notes')]],
            'tr02' => [
                ['batchCode' => $batch, 'customer' => $tx('customer_a'), 'city' => $tx('riyadh'), 'invoiceNo' => $invoice('512'), 'date' => '04/09/2026', 'qty' => '300', 'contact' => '05xxxxxxxx'],
                ['batchCode' => $batch, 'customer' => $tx('customer_b'), 'city' => $tx('kharj'), 'invoiceNo' => $invoice('518'), 'date' => '04/09/2026', 'qty' => '250', 'contact' => '05xxxxxxxx'],
                ['batchCode' => $batch, 'customer' => $tx('customer_c'), 'city' => $tx('riyadh'), 'invoiceNo' => $invoice('521'), 'date' => '05/09/2026', 'qty' => '220', 'contact' => '05xxxxxxxx'],
                ['batchCode' => $batch, 'customer' => $tx('customer_d'), 'city' => $tx('qassim'), 'invoiceNo' => $invoice('527'), 'date' => '05/09/2026', 'qty' => '210', 'contact' => '05xxxxxxxx'],
            ],
            'tr03' => [['incidentNo' => 'RC-'.$t['batch'].'-2026-001', 'reportedAt' => '05/09/2026 – 10:00', 'source' => $tx('incident_source'),
                'hazardDesc' => $t['hazard'], 'batchCode' => $batch, 'isDistributed' => 'yes', 'riskClass' => 'high',
                'initialDecision' => $tx('initial_decision'), 'teamLeader' => '________________', 'mgmtApproval' => '________________']],
            'tr04' => [
                ['location' => $t['location'], 'qtyOnHand' => '220', 'holdStatus' => 'held', 'holdTag' => 'yes', 'responsible' => $tx('storekeeper'), 'dateTime' => '05/09/2026 – 10:15'],
                ['location' => $tx('returns_area'), 'qtyOnHand' => '0', 'holdStatus' => 'under_review', 'holdTag' => 'yes', 'responsible' => $tx('quality'), 'dateTime' => '05/09/2026 – 10:20'],
            ],
            'tr05' => [
                ['time' => '10:25', 'party' => $tx('customer_a'), 'channel' => $tx('phone_email'), 'message' => $tx('msg_a'), 'response' => $tx('resp_a'), 'responsible' => $tx('sales')],
                ['time' => '10:35', 'party' => $tx('customer_b'), 'channel' => $tx('phone'), 'message' => $tx('msg_b'), 'response' => $tx('resp_b'), 'responsible' => $tx('sales')],
                ['time' => '10:40', 'party' => $tx('customer_c'), 'channel' => $tx('phone_whatsapp'), 'message' => $tx('msg_c'), 'response' => $tx('resp_c'), 'responsible' => $tx('sales')],
                ['time' => '10:50', 'party' => $tx('customer_d'), 'channel' => $tx('phone'), 'message' => $tx('msg_d'), 'response' => $tx('resp_d'), 'responsible' => $tx('sales')],
            ],
            'tr06' => [
                ['item' => $tx('batch_production'), 'category' => 'batch_production', 'qty' => '1200', 'source' => $tx('production_record')],
                ['item' => $tx('site_stock'), 'category' => 'site_stock', 'qty' => '220', 'source' => __('trace.template.stock_count', ['location' => $t['location']])],
                ['item' => $tx('distributed'), 'category' => 'distributed', 'qty' => '980', 'source' => $tx('invoices')],
                ['item' => $tx('recovered'), 'category' => 'recovered', 'qty' => '978', 'source' => $tx('customer_confirmations')],
                ['item' => $tx('consumed'), 'category' => 'consumed', 'qty' => '2', 'source' => $tx('store_c_statement')],
            ],
            'tr07' => [
                ['checkItem' => $tx('check_contacted'), 'result' => '4/4', 'verdict' => 'passed'],
                ['checkItem' => $tx('check_quantities'), 'result' => $tx('yes'), 'verdict' => 'passed'],
                ['checkItem' => $tx('check_unlocated'), 'result' => $tx('no'), 'verdict' => 'passed'],
                ['checkItem' => $tx('check_consumer'), 'result' => $tx('two_units'), 'verdict' => 'follow_up'],
                ['checkItem' => $t['cold'] ? $tx('check_cold') : $tx('check_storage'), 'result' => $tx('yes'), 'verdict' => 'passed'],
                ['checkItem' => $tx('check_close'), 'result' => $tx('close_after'), 'verdict' => ''],
            ],
            'tr08' => [
                ['problem' => $t['hazard'], 'rootCause' => $tx('root_cause_1'),
                    'action' => $tx('action_1'), 'responsible' => $tx('quality'), 'dueDate' => '10/09/2026', 'verification' => $tx('verify_1'), 'status' => 'open'],
                ['problem' => $tx('problem_2'), 'rootCause' => $tx('root_cause_2'),
                    'action' => $tx('action_2'), 'responsible' => $tx('sales'), 'dueDate' => '07/09/2026', 'verification' => $tx('verify_2'), 'status' => 'in_progress'],
                ['problem' => $tx('problem_3'), 'rootCause' => $tx('root_cause_3'),
                    'action' => $tx('action_3'), 'responsible' => $tx('management_it'), 'dueDate' => '30/09/2026', 'verification' => $tx('verify_3'), 'status' => 'open'],
            ],
            'tr09' => [['testNo' => 'MR-'.$t['batch'].'-2026-01', 'testDate' => '05/09/2026', 'startTime' => '10:00', 'traceCompleteTime' => '11:20', 'commCompleteTime' => '11:05',
                'traceRate' => '100', 'balanceRate' => '100', 'controlRate' => '100', 'overallResult' => 'passed_with_improvements', 'keyImprovements' => '',
                'closureDecision' => __('trace.template.closure_decision', ['hazard' => $t['hazard']])]],
            'tr10' => [['date' => '', 'customerName' => '', 'productName' => $t['name'], 'size' => $t['size'], 'batchNo' => $t['batch'].'-________', 'qtySent' => $tx('qty_sent'),
                'reason' => $t['hazard'], 'responsibleName' => '', 'phone' => '']],
            'tr11' => array_map(fn (string $item): array => ['item' => $item, 'yesNo' => '', 'evidence' => ''], (array) __('trace.template.checklist', ['name' => $t['name'], 'location' => $t['location']])),
        ];
    }
}
