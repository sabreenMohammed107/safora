<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Allergen;
use App\Enums\HaccpPlanStatus;
use App\Enums\HaccpTeamRole;
use App\Enums\PackagingType;
use App\Models\CcpReading;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\HaccpCriticalLimit;
use App\Models\HaccpPlan;
use App\Models\HaccpPlanControl;
use App\Models\HaccpTeamMember;
use App\Models\Hazard;
use App\Models\HazardAnalysis;
use App\Models\ProcessFlow;
use App\Models\ProcessStep;
use App\Models\ProcessStepType;
use App\Models\Product;
use App\Models\ProductDescription;
use App\Services\Haccp\HazardAnalysisService;
use Illuminate\Database\Seeder;

/**
 * Local demo of the whole HACCP plan builder (powdered infant formula, main branch of the demo
 * hospital CL-1001): HACCP team, raw and packaging materials, product description, a verified flow
 * diagram, the hazard analysis pre-filled from the library plus two hazards added by hand, decisions,
 * two CCPs and one OPRP with control plans, monitoring readings (one deviation) and an approved plan.
 * Requires DemoClientSeeder, ProductSeeder, HaccpLibrarySeeder and HazardLibrarySeeder. Runs once.
 */
class DemoHaccpPlanSeeder extends Seeder
{
    public function run(HazardAnalysisService $analyses): void
    {
        app()->setLocale('ar');

        $client = Client::query()->where('code', 'CL-1001')->first();
        $branch = $client?->branches()->where('code', 'BR-01')->first();
        $product = Product::query()->where('code', 'PRD-0088')->first();

        if (! $client || ! $branch || ! $product || ! Hazard::query()->exists()) {
            $this->command?->warn('DemoHaccpPlanSeeder skipped: demo client, product PRD-0088 or hazard library missing.');

            return;
        }

        if (HaccpPlan::query()->where('branch_id', $branch->id)->where('product_id', $product->id)->exists()) {
            return;
        }

        $branch->products()->syncWithoutDetaching([$product->id]);
        $owner = $client->users()->where('role', 'owner')->firstOrFail();

        $team = $this->team($branch, $owner->id);
        $this->description($client, $branch, $product, $owner->id);
        $flow = $this->flow($analyses, $branch, $product, $owner->id);

        $analyses->prefillForBranchProduct($branch, $product, $flow, $owner);
        $rows = $this->assess($flow, $owner->id);

        $plan = HaccpPlan::create([
            'client_id' => $client->id,
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'status' => HaccpPlanStatus::Draft,
            'scope' => 'تصنيع وتعبئة تركيبة الرضع المسحوقة من الاستلام حتى الإفراج',
        ]);

        $this->controls($plan, $rows, $team, $branch, $owner->id);

        $plan->update([
            'status' => HaccpPlanStatus::Approved,
            'version' => 1,
            'approved_by' => $owner->id,
            'approved_at' => now()->addSeconds(5),
            'approval_note' => 'اعتماد فريق الهاسب بعد مراجعة كاملة للخطة',
            'review_due_on' => now()->addYear()->toDateString(),
        ]);
    }

    /**
     * @return array<string, HaccpTeamMember>
     */
    private function team(ClientBranch $branch, int $ownerId): array
    {
        $member = fn (array $attributes): HaccpTeamMember => HaccpTeamMember::create([
            'client_id' => $branch->client_id,
            'branch_id' => $branch->id,
            'appointed_on' => now()->subMonths(8)->toDateString(),
            ...$attributes,
        ]);

        $team = [
            'leader' => $member(['client_user_id' => $ownerId, 'name' => 'د. سارة القحطاني', 'role' => HaccpTeamRole::Leader, 'job_title' => 'مديرة سلامة الغذاء',
                'qualification' => 'HACCP المستوى 4 + ISO 22000 Lead Auditor', 'responsibilities' => 'قيادة الدراسة، الاجتماعات، اعتماد الخطة وتحديثها',
                'evidence' => 'شهادة رقم HC-4-2291', 'training_expires_on' => now()->addMonths(14)->toDateString()]),
            'process' => $member(['name' => 'م. خالد العتيبي', 'role' => HaccpTeamRole::ProcessExpert, 'job_title' => 'مدير الإنتاج',
                'qualification' => 'هندسة أغذية + HACCP المستوى 3', 'responsibilities' => 'مخطط التدفق، حدود التشغيل، البسترة والتجفيف',
                'training_expires_on' => now()->addMonths(9)->toDateString()]),
            'quality' => $member(['name' => 'د. نورة الشهري', 'role' => HaccpTeamRole::Quality, 'job_title' => 'مديرة المختبر',
                'qualification' => 'ماجستير أحياء دقيقة', 'responsibilities' => 'خطة الفحص، المراقبة البيئية، الإفراج عن التشغيلات',
                'training_expires_on' => now()->addMonths(20)->toDateString()]),
            'maintenance' => $member(['name' => 'م. فهد الدوسري', 'role' => HaccpTeamRole::Maintenance, 'job_title' => 'مسؤول الصيانة',
                'qualification' => 'هندسة ميكانيكية', 'responsibilities' => 'معايرة الحساسات، جهاز كشف المعادن، المناخل',
                'training_expires_on' => now()->subMonth()->toDateString()]),
            'purchasing' => $member(['name' => 'أ. ريم السبيعي', 'role' => HaccpTeamRole::Purchasing, 'job_title' => 'مسؤولة سلسلة الإمداد',
                'qualification' => 'اعتماد الموردين', 'responsibilities' => 'اعتماد الموردين، شهادات التحليل، الاستلام',
                'training_expires_on' => now()->addMonths(6)->toDateString()]),
        ];

        $team['process']->update(['backup_member_id' => $team['leader']->id]);
        $team['maintenance']->update(['backup_member_id' => $team['process']->id]);
        $team['quality']->update(['backup_member_id' => $team['leader']->id]);

        return $team;
    }

    private function description(Client $client, ClientBranch $branch, Product $product, int $ownerId): void
    {
        $raw = fn (string $code, string $name, string $supplier, string $origin, array $allergens, string $storage) => $client->rawMaterials()->create([
            'code' => $code, 'name' => $name, 'supplier' => $supplier, 'origin' => $origin, 'allergens' => $allergens,
            'storage_conditions' => $storage, 'specification' => 'شهادة تحليل لكل تشغيلة: ميكروبيولوجي، ميلامين، معادن ثقيلة', 'active' => true,
        ]);
        $pack = fn (string $code, string $name, PackagingType $type, bool $foodContact, ?string $closure) => $client->packagingMaterials()->create([
            'code' => $code, 'name' => $name, 'material_type' => $type, 'food_contact' => $foodContact, 'closure_system' => $closure,
            'supplier' => 'شركة العبوات المتقدمة', 'active' => true,
        ]);

        $materials = [
            [$raw('RM-001', 'حليب فرز مجفف', 'شركة الألبان الوطنية', 'نيوزيلندا', [Allergen::Milk], 'جاف، أقل من 25 °C'), 38.5],
            [$raw('RM-002', 'مركز بروتين مصل اللبن', 'مصانع البروتين الأوروبية', 'هولندا', [Allergen::Milk], 'جاف، أقل من 25 °C'), 15],
            [$raw('RM-003', 'لاكتوز غذائي', 'شركة الألبان الوطنية', 'نيوزيلندا', [Allergen::Milk], 'جاف، أقل من 25 °C'), 24],
            [$raw('RM-004', 'زيوت نباتية مخلوطة (نخيل، صويا، دوار الشمس)', 'شركة الزيوت المكررة', 'ماليزيا', [], 'مبرد 10–15 °C، بعيد عن الضوء'), 20],
            [$raw('RM-005', 'ليسيثين الصويا', 'شركة المستحلبات', 'البرازيل', [Allergen::Soybeans], 'جاف، أقل من 25 °C'), 0.5],
            [$raw('RM-006', 'خليط فيتامينات ومعادن', 'شركة المغذيات الدقيقة', 'سويسرا', [], 'مبرد 2–8 °C'), 2],
        ];

        $packaging = [
            $pack('PK-001', 'علبة صفيح 400 جم بغطاء بلاستيك وملعقة', PackagingType::Metal, true, 'غطاء محكم + رقاقة ألمنيوم ملحومة'),
            $pack('PK-002', 'كيس رقائق متعدد الطبقات تحت نيتروجين', PackagingType::Composite, true, 'لحام حراري'),
            $pack('PK-003', 'كرتون شحن خارجي', PackagingType::Paper, false, null),
        ];

        $description = ProductDescription::create([
            'client_id' => $client->id,
            'branch_id' => $branch->id,
            'product_id' => $product->id,
            'ph' => 6.8,
            'water_activity' => 0.2,
            'moisture' => 2.5,
            'processing' => 'خلط رطب ← بسترة HTST ← تجفيف بالرذاذ ← خلط جاف وغربلة ← تعبئة تحت نيتروجين ← كشف معادن',
            'shelf_life' => '18 شهرًا من تاريخ الإنتاج (العلبة مغلقة)؛ 4 أسابيع بعد الفتح',
            'storage_conditions' => 'مكان جاف وبارد أقل من 25 °C، بعيدًا عن الشمس والرطوبة',
            'intended_use' => 'يحضّر بماء مغلي مبرد إلى 70 °C على الأقل حسب تعليمات الملصق، ويستهلك خلال ساعتين',
            'target_consumers' => 'الرضع من الولادة حتى 6 أشهر — فئة شديدة الحساسية (مناعة غير مكتملة)',
            'distribution' => 'شاحنات جافة نظيفة إلى صيدليات المستشفى ومستودعاتها',
            'labelling' => 'المكونات، مسببات الحساسية (حليب، صويا)، طريقة التحضير الآمنة، التشغيلة، تاريخا الإنتاج والانتهاء، متطلبات SFDA للأغذية الرضع',
            'version' => 2,
            'updated_by' => $ownerId,
        ]);

        foreach ($materials as $index => [$material, $percentage]) {
            $description->rawMaterials()->attach($material->id, ['percentage' => $percentage, 'sort_order' => $index + 1]);
        }

        $description->packagingMaterials()->attach(collect($packaging)->pluck('id')->all());
    }

    private function flow(HazardAnalysisService $analyses, ClientBranch $branch, Product $product, int $ownerId): ProcessFlow
    {
        $flow = $analyses->flowFor($branch, $product);
        $type = fn (string $code): ?int => ProcessStepType::query()->where('code', $code)->value('id');

        $steps = [
            ['استلام المواد الخام وفحصها', 'receiving', 'حليب مجفف، بروتين مصل، لاكتوز، زيوت، ليسيثين، فيتامينات', 'مواد مقبولة / مرفوضة', 'فحص شهادات التحليل، العينات، سلامة العبوات'],
            ['التخزين الجاف والمبرد', 'dry_storage', null, null, 'FIFO/FEFO، مراقبة الحرارة والرطوبة'],
            ['الوزن والخلط الرطب', 'preparation', 'ماء معالج، المواد حسب الوصفة', 'مزيج رطب', 'وزن دقيق حسب BOM، خلط في خزان مغلق'],
            ['بسترة المزيج HTST', 'pasteurization', null, null, 'معالجة حرارية للمزيج الرطب قبل التجفيف'],
            ['التجفيف بالرذاذ', 'heat_treatment', 'هواء ساخن مفلتر', 'مسحوق، بخار ماء', 'برج تجفيف مغلق في المنطقة عالية النظافة'],
            ['الخلط الجاف والغربلة', null, 'خليط فيتامينات ومعادن', 'مسحوق متجانس، مخلفات الغربال', 'منطقة عالية النظافة (High-hygiene zone)'],
            ['التعبئة تحت نيتروجين والغلق', 'packaging', 'علب صفيح، أكياس رقائق، نيتروجين غذائي', 'عبوات مغلقة', 'أكسجين متبقٍ أقل من 2%'],
            ['كشف المعادن', 'foreign_body_detection', null, 'عبوات مرفوضة', 'رفض تلقائي للعبوة الملوثة'],
            ['التغليف الخارجي والإفراج', 'transport', 'كرتون شحن', 'منتج مفرج عنه', 'إفراج بعد نتائج المختبر لكل تشغيلة'],
        ];

        $created = [];
        foreach ($steps as $index => [$name, $typeCode, $inputs, $outputs, $description]) {
            $created[$index + 1] = ProcessStep::create([
                'process_flow_id' => $flow->id,
                'step_type_id' => $typeCode ? $type($typeCode) : null,
                'sequence' => $index + 1,
                'name' => ['ar' => $name, 'en' => $name],
                'description' => $description,
                'inputs' => $inputs,
                'outputs' => $outputs,
            ]);
        }

        // Rejected packs go back to re-sieving and re-packing.
        $created[8]->update(['rework_to_step_id' => $created[6]->id]);

        $flow->update([
            'version' => 1,
            'verified_at' => now(),
            'verified_by' => $ownerId,
            'verification_note' => 'مرور ميداني لفريق الهاسب على الخط كاملًا — مطابق للمخطط',
        ]);

        return $flow->fresh();
    }

    /**
     * Rates the pre-filled hazards, adds the process hazards by hand, and records the decisions.
     *
     * @return array<string, HazardAnalysis>
     */
    private function assess(ProcessFlow $flow, int $ownerId): array
    {
        $stepAt = fn (int $sequence): int => $flow->steps()->where('sequence', $sequence)->value('id');
        $rate = function (HazardAnalysis $row, int $severity, int $likelihood, ?string $decision, string $justification, array $answers = []) use ($ownerId): HazardAnalysis {
            $row->forceFill([
                'severity' => $severity,
                'likelihood' => $likelihood,
                'score' => $severity * $likelihood,
                'decision' => $decision,
                'decision_answers' => $answers ?: null,
                'justification' => $justification,
                'updated_by' => $ownerId,
            ])->save();

            return $row;
        };
        $prefilled = fn (string $code): ?HazardAnalysis => $flow->analyses()->whereHas('hazard', fn ($query) => $query->where('code', $code))->first();
        $add = fn (string $code, int $sequence, string $controls): HazardAnalysis => HazardAnalysis::create([
            'client_id' => $flow->client_id,
            'branch_id' => $flow->branch_id,
            'process_flow_id' => $flow->id,
            'process_step_id' => $stepAt($sequence),
            'hazard_id' => Hazard::query()->where('code', $code)->value('id'),
            'control_measures' => $controls,
            'created_by' => $ownerId,
        ]);

        foreach ([
            'HZ-C-012' => [5, 1, 'مورد معتمد + شهادة تحليل لكل تشغيلة + تحليل تحقق دوري (CL-0165)'],
            'HZ-C-007' => [4, 1, 'مورد معتمد + شهادة تحليل + برنامج رصد المعادن الثقيلة'],
            'HZ-C-003' => [3, 1, 'لا يحتوي المنتج على حبوب — مراقبة عبر اعتماد الموردين'],
            'HZ-P-001' => [4, 1, 'صيانة وقائية، مناخل ومغناطيس — والكشف النهائي في خطوة 8'],
            'HZ-P-002' => [4, 1, 'سياسة الزجاج والبلاستيك الهش وسجل الفحص'],
            'HZ-P-003' => [3, 2, 'سلامة الأدوات والعبوات، فحص المناخل'],
            'HZ-A-001' => [4, 1, 'الحليب والصويا مكونات معلنة — التحقق من الملصق لكل تشغيلة'],
            'HZ-C-016' => [3, 2, 'برنامج التنظيف CIP المعتمد، تحقق الشطف بقياس الموصلية'],
        ] as $code => [$severity, $likelihood, $justification]) {
            if ($row = $prefilled($code)) {
                $rate($row, $severity, $likelihood, 'PRP', $justification);
            }
        }

        $salmonella = $rate(
            $add('HZ-B-001', 4, 'بسترة HTST مسجلة ومراقبة مستمرًا، صمام تحويل تلقائي للتدفق'),
            5, 3, 'CCP', 'الخطوة مصممة لإزالة الممرضات من المزيج الرطب',
            ['q1' => 'yes', 'q2' => 'yes'],
        );

        $metal = $rate(
            $add('HZ-P-001', 8, 'جهاز كشف معادن برفض تلقائي واختبار بعينات معيارية'),
            4, 2, 'CCP', 'آخر خطوة يمكنها كشف الأجسام المعدنية قبل وصول المنتج للرضيع',
            ['q1' => 'yes', 'q2' => 'yes'],
        );

        $cronobacter = $rate(
            $add('HZ-B-009', 6, 'منطقة عالية النظافة، هواء مفلتر HEPA، تنظيف جاف، مراقبة بيئية'),
            5, 2, 'OPRP', 'لا توجد خطوة قتل بعد التجفيف؛ يضبط بإجراءات تشغيلية للنظافة والمراقبة البيئية (ISO 22000 OPRP)',
        );

        return ['salmonella' => $salmonella, 'metal' => $metal, 'cronobacter' => $cronobacter];
    }

    /**
     * @param  array<string, HazardAnalysis>  $rows
     * @param  array<string, HaccpTeamMember>  $team
     */
    private function controls(HaccpPlan $plan, array $rows, array $team, ClientBranch $branch, int $ownerId): void
    {
        $pasteurization = HaccpPlanControl::create([
            'haccp_plan_id' => $plan->id,
            'hazard_analysis_id' => $rows['salmonella']->id,
            'critical_limit_id' => HaccpCriticalLimit::query()->where('code', 'CL-0001')->value('id'),
            'monitoring_what' => 'درجة حرارة وزمن احتجاز المزيج في البسترة',
            'monitoring_how' => 'مسجل حرارة مستمر + قراءة يدوية بالمجس المعاير',
            'monitoring_frequency' => 'مستمر، وقراءة يدوية كل ساعة',
            'responsible_member_id' => $team['process']->id,
            'corrective_action' => 'تحويل التدفق تلقائيًا للإعادة، حجز المنتج منذ آخر قراءة مطابقة، إعادة البسترة، إبلاغ قائد الفريق',
            'verification' => 'مراجعة يومية للسجلات، معايرة الحساسات شهريًا، فحص ميكروبيولوجي لكل تشغيلة',
            'records' => 'سجل البسترة CCP-1 · سجل المعايرة',
        ]);

        $metalDetection = HaccpPlanControl::create([
            'haccp_plan_id' => $plan->id,
            'hazard_analysis_id' => $rows['metal']->id,
            'limit_text' => 'Fe ≥ 1.5 مم · Non-Fe ≥ 2.0 مم · Stainless ≥ 2.5 مم ← رفض تلقائي لكل عبوة',
            'monitoring_what' => 'كفاءة جهاز كشف المعادن وآلية الرفض',
            'monitoring_how' => 'تمرير عينات اختبار معيارية الثلاث',
            'monitoring_frequency' => 'بداية كل وردية وكل ساعة وبعد أي توقف',
            'responsible_member_id' => $team['maintenance']->id,
            'corrective_action' => 'إيقاف الخط، إعادة فحص كل العبوات منذ آخر اختبار ناجح، إصلاح الجهاز وإعادة الاختبار',
            'verification' => 'مراجعة السجلات أسبوعيًا، معايرة الجهاز سنويًا من جهة معتمدة',
            'records' => 'سجل كشف المعادن CCP-2',
        ]);

        HaccpPlanControl::create([
            'haccp_plan_id' => $plan->id,
            'hazard_analysis_id' => $rows['cronobacter']->id,
            'limit_text' => 'غياب Cronobacter في 30 عينة × 10 جم لكل تشغيلة؛ مسحات بيئية سلبية في المنطقة عالية النظافة',
            'monitoring_what' => 'المسحات البيئية وعينات المنتج النهائي',
            'monitoring_how' => 'خطة أخذ عينات ISO 22964',
            'monitoring_frequency' => 'مسحات أسبوعية + عينات كل تشغيلة',
            'responsible_member_id' => $team['quality']->id,
            'corrective_action' => 'حجز التشغيلة، تنظيف عميق للمنطقة، تكثيف المسحات، تحقيق في السبب الجذري',
            'verification' => 'مراجعة شهرية لاتجاه نتائج المراقبة البيئية',
            'records' => 'سجل المراقبة البيئية OPRP-1 · شهادات الإفراج',
        ]);

        $reading = fn (HaccpPlanControl $control, ?float $value, ?bool $within, string $hoursAgo, ?string $observation = null, ?string $action = null) => CcpReading::create([
            'client_id' => $branch->client_id,
            'branch_id' => $branch->id,
            'haccp_plan_control_id' => $control->id,
            'value' => $value,
            'observation' => $observation,
            'within_limit' => $within,
            'corrective_action' => $action,
            'recorded_at' => now()->subHours((int) $hoursAgo),
            'recorded_by' => $ownerId,
        ]);

        $reading($pasteurization, 72.6, true, '6');
        $reading($pasteurization, 73.1, true, '5');
        $reading($pasteurization, 71.2, false, '4', 'انخفاض ضغط البخار', 'تحويل التدفق تلقائيًا وإعادة بسترة 1,200 لتر؛ حجز المنتج من 09:00 حتى 10:00');
        $reading($pasteurization, 72.9, true, '3');
        $reading($pasteurization, 73.4, true, '2');
        $reading($metalDetection, null, null, '5', 'اجتاز الجهاز اختبار العينات الثلاث');
        $reading($metalDetection, null, null, '1', 'اجتاز الجهاز اختبار العينات الثلاث');
    }
}
