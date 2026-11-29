<?php

declare(strict_types=1);

namespace App\Services\Haccp;

use App\Models\BranchTraceFile;
use App\Models\ClientBranch;
use App\Models\ClientUser;
use App\Models\Product;
use App\Models\ProductTraceFile;
use Illuminate\Support\Collection;

/**
 * A product's traceability & recall file (6_TraceabilityRecall.html): the eleven forms TR-F01 … TR-F11.
 * Without a saved file it is generated from one template filled with the product's batch code, recall
 * example, storage type and recipe; a saved file replaces it until it is reset to the template.
 * A client branch reads that file until its first save keeps its own copy (BranchTraceFile).
 */
final class ProductTraceDocument
{
    /** Where the finished product is held, by storage type. */
    private const array STORE_LOCATION = [
        'FROZEN' => 'مخزن التجميد', 'CHILLED' => 'مخزن التبريد', 'DRY' => 'مخزن المنتج النهائي الجاف',
        'AMBIENT_CONTROLLED' => 'مخزن المنتج النهائي (حرارة محكومة)', 'UNSPECIFIED' => 'مخزن المنتج النهائي',
    ];

    private const array COLD_STORAGE = ['FROZEN', 'CHILLED'];

    /** Values hand-written in the eleven original sample files (pack size, main supplier wording, store, cold chain). */
    private const array SAMPLE_VALUES = [
        'PRD-0001' => ['size' => '330 مل', 'supplier' => 'مياه خام/مصدر معتمد'],
        'PRD-0002' => ['size' => '2 كجم', 'supplier' => 'مياه معالجة'],
        'PRD-0003' => ['size' => '250 مل', 'supplier' => 'مركز/فاكهة ومياه معالجة', 'cold' => true],
        'PRD-0004' => ['size' => '250 مل', 'supplier' => 'مركز فاكهة/سكر/مياه'],
        'PRD-0005' => ['size' => '330 مل', 'supplier' => 'مياه معالجة/شراب مركز/CO2'],
        'PRD-0006' => ['size' => '250 مل', 'supplier' => 'مياه/مكونات وظيفية/منكهات'],
        'PRD-0007' => ['size' => '750 مل', 'supplier' => 'سكر/مركزات/منكهات'],
        'PRD-0008' => ['size' => '330 مل', 'supplier' => 'مستخلص شعير/مياه/منكهات'],
        'PRD-0009' => ['size' => '250 مل', 'supplier' => 'قهوة/مياه/مكونات إضافية', 'location' => 'مخزن مبرد/نهائي'],
        'PRD-0010' => ['size' => '250 مل', 'supplier' => 'شاي/مياه/سكر'],
        'PRD-0011' => ['size' => '1 لتر', 'supplier' => 'حليب خام معتمد'],
    ];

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
        $sample = self::SAMPLE_VALUES[$product->code] ?? [];
        $materials = $this->materials($product);
        $saved = $product->traceFile;

        $values = [
            'batch' => $product->batch_code ?: 'PRD',
            'name' => (string) $product->getTranslation('name', 'ar', false),
            'size' => $sample['size'] ?? '',
            'supplier' => $sample['supplier'] ?? $this->mainSupplier($materials['list']),
            'hazard' => (string) $product->getTranslation('recall_example', 'ar', false) ?: 'انحراف في سلامة المنتج يستدعي الإيقاف',
            'location' => $sample['location'] ?? self::STORE_LOCATION[$storage] ?? self::STORE_LOCATION['UNSPECIFIED'],
            'cold' => $sample['cold'] ?? in_array($storage, self::COLD_STORAGE, true),
            'invoice' => sprintf('%02d', (int) preg_replace('/\D/', '', $product->code)),
        ];

        return [
            'id' => $product->code,
            'batch' => $values['batch'],
            'name' => $values['name'],
            'nameEn' => (string) $product->getTranslation('name', 'en', false),
            'category' => (string) $product->getTranslation('activity', 'ar', false),
            'recall' => (string) $product->getTranslation('recall_example', 'ar', false),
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
            $branch->client->logActivity('trace_copied', ['code' => $product->code, 'branch' => $branch->name], $user);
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
            $branch->client->logActivity('trace_restored', ['code' => $product->code, 'branch' => $branch->name], $user);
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

        return $main !== [] ? implode(' / ', $main).' – مورد معتمد' : 'المادة الرئيسية – مورد معتمد';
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

        return [
            'tr01' => [['batchCode' => $batch, 'productSize' => $size, 'prodDate' => '04/09/2026', 'mainSupplier' => $t['supplier'], 'supplierBatch' => 'SUP-'.$t['batch'].'-240903-B07',
                'receivedDate' => '03/09/2026', 'receivedQty' => 'كمية مرتبطة حسب سجل الاستلام', 'receiptStatus' => 'accepted',
                'packagingBatch' => 'PKG-'.$t['batch'].'-0826-31', 'closureBatch' => 'CLS-'.$t['batch'].'-0826-14', 'labelBatch' => 'LBL-'.$t['batch'].'-0904-08',
                'supervisor' => 'مسؤول الإنتاج/التعبئة – مثال', 'notes' => 'تم التحقق من مطابقة المواد وبيانات التشغيلة قبل بدء التشغيل']],
            'tr02' => [
                ['batchCode' => $batch, 'customer' => 'عميل/موزع A', 'city' => 'الرياض', 'invoiceNo' => $invoice('512'), 'date' => '04/09/2026', 'qty' => '300', 'contact' => '05xxxxxxxx'],
                ['batchCode' => $batch, 'customer' => 'عميل/فرع B', 'city' => 'الخرج', 'invoiceNo' => $invoice('518'), 'date' => '04/09/2026', 'qty' => '250', 'contact' => '05xxxxxxxx'],
                ['batchCode' => $batch, 'customer' => 'متجر C', 'city' => 'الرياض', 'invoiceNo' => $invoice('521'), 'date' => '05/09/2026', 'qty' => '220', 'contact' => '05xxxxxxxx'],
                ['batchCode' => $batch, 'customer' => 'موزع D', 'city' => 'القصيم', 'invoiceNo' => $invoice('527'), 'date' => '05/09/2026', 'qty' => '210', 'contact' => '05xxxxxxxx'],
            ],
            'tr03' => [['incidentNo' => 'RC-'.$t['batch'].'-2026-001', 'reportedAt' => '05/09/2026 – 10:00', 'source' => 'مراجعة داخلية/نتيجة فحص/بلاغ مورد',
                'hazardDesc' => $t['hazard'], 'batchCode' => $batch, 'isDistributed' => 'yes', 'riskClass' => 'high',
                'initialDecision' => 'إيقاف البيع + عزل التشغيلة + تفعيل الاستدعاء/الاختبار الوهمي', 'teamLeader' => '________________', 'mgmtApproval' => '________________']],
            'tr04' => [
                ['location' => $t['location'], 'qtyOnHand' => '220', 'holdStatus' => 'held', 'holdTag' => 'yes', 'responsible' => 'أمين المخزن', 'dateTime' => '05/09/2026 – 10:15'],
                ['location' => 'منطقة المرتجعات/الحجز', 'qtyOnHand' => '0', 'holdStatus' => 'under_review', 'holdTag' => 'yes', 'responsible' => 'الجودة', 'dateTime' => '05/09/2026 – 10:20'],
            ],
            'tr05' => [
                ['time' => '10:25', 'party' => 'عميل/موزع A', 'channel' => 'هاتف + بريد', 'message' => 'إيقاف البيع وعزل 300 وحدة', 'response' => 'تم التأكيد 10:32', 'responsible' => 'المبيعات'],
                ['time' => '10:35', 'party' => 'عميل/فرع B', 'channel' => 'هاتف', 'message' => 'إيقاف وعزل 250 وحدة', 'response' => 'تم 10:45', 'responsible' => 'المبيعات'],
                ['time' => '10:40', 'party' => 'متجر C', 'channel' => 'هاتف + واتساب أعمال', 'message' => 'عزل 220 وحدة', 'response' => '218 متاحة؛ 2 بيعت', 'responsible' => 'المبيعات'],
                ['time' => '10:50', 'party' => 'موزع D', 'channel' => 'هاتف', 'message' => 'إيقاف 210 وحدة قبل البيع', 'response' => 'تم 10:58', 'responsible' => 'المبيعات'],
            ],
            'tr06' => [
                ['item' => 'إنتاج التشغيلة', 'category' => 'batch_production', 'qty' => '1200', 'source' => 'سجل الإنتاج/التعبئة'],
                ['item' => 'مخزون المنشأة', 'category' => 'site_stock', 'qty' => '220', 'source' => 'الجرد – '.$t['location']],
                ['item' => 'موزع', 'category' => 'distributed', 'qty' => '980', 'source' => 'الفواتير/أذونات التسليم'],
                ['item' => 'مسترجع/موقوف', 'category' => 'recovered', 'qty' => '978', 'source' => 'تأكيدات العملاء'],
                ['item' => 'وصل للمستهلك/غير مسترجع', 'category' => 'consumed', 'qty' => '2', 'source' => 'إفادة متجر C'],
            ],
            'tr07' => [
                ['checkItem' => 'هل تم التواصل مع 100% من العملاء/الموزعين؟', 'result' => '4/4', 'verdict' => 'passed'],
                ['checkItem' => 'هل تم تحديد الكميات لدى كل عميل؟', 'result' => 'نعم', 'verdict' => 'passed'],
                ['checkItem' => 'هل توجد كميات غير محددة الموقع؟', 'result' => 'لا', 'verdict' => 'passed'],
                ['checkItem' => 'هل توجد كمية وصلت للمستهلك؟', 'result' => '2 وحدة', 'verdict' => 'follow_up'],
                ['checkItem' => $t['cold'] ? 'هل تم إيقاف البيع والمحافظة على سلسلة التبريد/التجميد؟' : 'هل تم إيقاف البيع والحفاظ على شروط التخزين المعتمدة؟', 'result' => 'نعم', 'verdict' => 'passed'],
                ['checkItem' => 'هل يمكن إغلاق الاستدعاء؟', 'result' => 'بعد تقييم الوحدات المباعة واعتماد CAPA', 'verdict' => ''],
            ],
            'tr08' => [
                ['problem' => $t['hazard'], 'rootCause' => 'قصور في خطوة تحقق/فحص قبل الإفراج أو نقص في الضوابط الوقائية',
                    'action' => 'تحديث نقطة التحقق وقائمة الفحص قبل الإفراج عن التشغيلة', 'responsible' => 'الجودة', 'dueDate' => '10/09/2026', 'verification' => 'مراجعة أول 3 تشغيلات', 'status' => 'open'],
                ['problem' => 'تأخر بسيط في تأكيد أحد العملاء', 'rootCause' => 'بيانات اتصال بديلة غير محدثة',
                    'action' => 'تحديث سجل العملاء وإضافة جهة اتصال بديلة', 'responsible' => 'المبيعات', 'dueDate' => '07/09/2026', 'verification' => 'اختبار اتصال ربع سنوي', 'status' => 'in_progress'],
                ['problem' => 'الحاجة لتعزيز ربط الفواتير بالتشغيلة', 'rootCause' => 'إدخال رقم التشغيلة غير إلزامي في نموذج التسليم',
                    'action' => 'إضافة حقل إلزامي لرقم التشغيلة في التسليم', 'responsible' => 'الإدارة/IT', 'dueDate' => '30/09/2026', 'verification' => 'تدقيق 10 فواتير', 'status' => 'open'],
            ],
            'tr09' => [['testNo' => 'MR-'.$t['batch'].'-2026-01', 'testDate' => '05/09/2026', 'startTime' => '10:00', 'traceCompleteTime' => '11:20', 'commCompleteTime' => '11:05',
                'traceRate' => '100', 'balanceRate' => '100', 'controlRate' => '100', 'overallResult' => 'passed_with_improvements', 'keyImprovements' => '',
                'closureDecision' => 'تعزيز التحقق المرتبط بالخطر: '.$t['hazard'].' – تحديث بيانات العملاء – ربط رقم التشغيلة بالفواتير']],
            'tr10' => [['date' => '', 'customerName' => '', 'productName' => $t['name'], 'size' => $t['size'], 'batchNo' => $t['batch'].'-________', 'qtySent' => '________ وحدة',
                'reason' => $t['hazard'], 'responsibleName' => '', 'phone' => '']],
            'tr11' => array_map(fn (string $item): array => ['item' => $item, 'yesNo' => '', 'evidence' => ''], [
                'كل تشغيلة نهائية لمنتج '.$t['name'].' مرتبطة بالمادة/تشغيلة المورد الرئيسية',
                'مواد التعبئة والملصقات مرتبطة بالتشغيلة',
                'كل فاتورة/إذن تسليم يحمل رقم التشغيلة',
                'بيانات اتصال العملاء والموزعين محدثة',
                'منطقة العزل والمرتجعات محددة ومناسبة لـ '.$t['location'],
                'فريق الاستدعاء وأرقام الاتصال معروفة',
                'النماذج TR-F01 إلى TR-F09 متاحة',
                'اختبار استدعاء وهمي منفذ ومراجع',
                'CAPA للاختبار السابق مغلقة',
                'سجلات المرتجعات/التصرف النهائي وشروط التخزين محفوظة',
            ]),
        ];
    }
}
