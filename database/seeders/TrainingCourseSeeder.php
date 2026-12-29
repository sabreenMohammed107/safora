<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\TrainingAudience;
use App\Models\TrainingCourse;
use Illuminate\Database\Seeder;

/**
 * SAFORA's starter training courses (the library every company sees). Run by the migration that creates
 * the table, so a deploy needs no seeding; existing codes are left as the admin edited them.
 * `fillDetails()` adds the card details (description, topics, hours, cover) where they are still empty.
 */
class TrainingCourseSeeder extends Seeder
{
    /**
     * @var list<array{code: string, ar: string, en: string, months: int|null, audience: TrainingAudience, hours: int, icon: string, color: string, description: array{ar: string, en: string}, topics: array{ar: list<string>, en: list<string>}}>
     */
    public const array COURSES = [
        [
            'code' => 'TRN-01', 'ar' => 'البرنامج التثقيفي للشهادة الصحية', 'en' => 'Health certificate education programme',
            'months' => 12, 'audience' => TrainingAudience::Everyone, 'hours' => 3, 'icon' => 'fa-notes-medical', 'color' => 'teal',
            'description' => [
                'ar' => 'البرنامج الإلزامي قبل إصدار الشهادة الصحية أو تجديدها: أساسيات سلامة الغذاء والأمراض المنقولة بالغذاء ومسؤولية العامل الصحية.',
                'en' => 'The compulsory programme before a health certificate is issued or renewed: food safety basics, foodborne illness and the worker\'s health duties.',
            ],
            'topics' => [
                'ar' => ['الأمراض المنقولة بالغذاء وطرق انتقالها', 'متى يبلّغ العامل عن المرض ويتوقف عن العمل', 'النظافة الشخصية والزي والمجوهرات', 'اشتراطات البلدية للشهادة الصحية'],
                'en' => ['Foodborne illnesses and how they spread', 'When to report illness and stop work', 'Personal hygiene, uniform and jewellery', 'Municipal health certificate requirements'],
            ],
        ],
        [
            'code' => 'TRN-02', 'ar' => 'النظافة الشخصية وغسل اليدين', 'en' => 'Personal hygiene and hand washing',
            'months' => 12, 'audience' => TrainingAudience::FoodHandlers, 'hours' => 2, 'icon' => 'fa-hands-bubbles', 'color' => 'emerald',
            'description' => [
                'ar' => 'تدريب عملي على غسل اليدين الصحيح ومتى يجب، واستخدام القفازات، والعادات التي تنقل التلوث إلى الغذاء.',
                'en' => 'Hands-on training in correct hand washing and when to do it, glove use, and habits that carry contamination into food.',
            ],
            'topics' => [
                'ar' => ['خطوات غسل اليدين ومدتها', 'لحظات غسل اليدين الإلزامية', 'الاستخدام الصحيح للقفازات وتغييرها', 'التعامل مع الجروح والإصابات'],
                'en' => ['The hand-washing steps and timing', 'The compulsory hand-washing moments', 'Correct glove use and changing', 'Dealing with cuts and wounds'],
            ],
        ],
        [
            'code' => 'TRN-03', 'ar' => 'الهاسب — المستوى الثاني', 'en' => 'HACCP — Level 2',
            'months' => 36, 'audience' => TrainingAudience::Supervisors, 'hours' => 16, 'icon' => 'fa-shield-halved', 'color' => 'brand',
            'description' => [
                'ar' => 'مبادئ الهاسب السبعة وتطبيقها في خط الإنتاج: تحليل المخاطر، نقاط التحكم الحرجة، الحدود الحرجة، المراقبة والإجراءات التصحيحية.',
                'en' => 'The seven HACCP principles applied on the line: hazard analysis, critical control points, critical limits, monitoring and corrective action.',
            ],
            'topics' => [
                'ar' => ['المخاطر البيولوجية والكيميائية والفيزيائية ومسببات الحساسية', 'تحديد نقاط التحكم الحرجة بشجرة القرار', 'الحدود الحرجة ومراقبتها وتسجيلها', 'الإجراءات التصحيحية والتحقق', 'البرامج الأولية PRPs'],
                'en' => ['Biological, chemical, physical and allergen hazards', 'Finding CCPs with the decision tree', 'Critical limits, monitoring and records', 'Corrective action and verification', 'Prerequisite programmes (PRPs)'],
            ],
        ],
        [
            'code' => 'TRN-04', 'ar' => 'مسؤول سلامة الغذاء (الهاسب / ISO 22000)', 'en' => 'Food safety officer (HACCP / ISO 22000)',
            'months' => 36, 'audience' => TrainingAudience::FoodSafetyOfficers, 'hours' => 40, 'icon' => 'fa-user-shield', 'color' => 'ink',
            'description' => [
                'ar' => 'إعداد مسؤول سلامة الغذاء في المنشأة لقيادة فريق الهاسب وبناء الخطة ومراجعتها والاستعداد لتفتيش الجهات الرقابية.',
                'en' => 'Prepares the site\'s food safety officer to lead the HACCP team, build and review the plan, and get ready for inspections.',
            ],
            'topics' => [
                'ar' => ['قيادة فريق الهاسب وتوزيع المسؤوليات', 'بناء خطة الهاسب ومراجعتها السنوية', 'متطلبات ISO 22000 الأساسية', 'التدقيق الداخلي والاستعداد للتفتيش', 'إدارة الاستدعاء والشكاوى'],
                'en' => ['Leading the HACCP team', 'Building and reviewing the HACCP plan', 'ISO 22000 essentials', 'Internal audit and inspection readiness', 'Recall and complaint handling'],
            ],
        ],
        [
            'code' => 'TRN-05', 'ar' => 'مسببات الحساسية الغذائية', 'en' => 'Food allergens',
            'months' => 24, 'audience' => TrainingAudience::FoodHandlers, 'hours' => 3, 'icon' => 'fa-wheat-awn-circle-exclamation', 'color' => 'amber',
            'description' => [
                'ar' => 'مسببات الحساسية الرئيسية وكيف نمنع التلامس العرضي ونضمن صحة الملصق وإبلاغ العميل.',
                'en' => 'The major allergens, preventing cross-contact, and keeping labels and customer information right.',
            ],
            'topics' => [
                'ar' => ['مسببات الحساسية الرئيسية حسب اللوائح الخليجية', 'منع التلامس العرضي في التحضير والتخزين', 'مراجعة الملصق وقائمة المكونات', 'الرد على استفسار العميل عن الحساسية'],
                'en' => ['Major allergens under the GSO rules', 'Preventing cross-contact in prep and storage', 'Checking labels and ingredient lists', 'Answering a customer\'s allergy question'],
            ],
        ],
        [
            'code' => 'TRN-06', 'ar' => 'التنظيف والتعقيم', 'en' => 'Cleaning and sanitation',
            'months' => 24, 'audience' => TrainingAudience::Optional, 'hours' => 4, 'icon' => 'fa-spray-can-sparkles', 'color' => 'teal',
            'description' => [
                'ar' => 'الفرق بين التنظيف والتعقيم، وتركيز المواد ومدة التلامس، وجداول التنظيف وتوثيقها.',
                'en' => 'Cleaning versus sanitising, chemical strength and contact time, and keeping cleaning schedules and records.',
            ],
            'topics' => [
                'ar' => ['خطوات التنظيف والتعقيم الصحيحة', 'تحضير المحاليل وقياس التركيز', 'التخزين الآمن للمواد الكيميائية', 'جداول التنظيف وسجلاتها'],
                'en' => ['The right cleaning and sanitising steps', 'Mixing solutions and checking strength', 'Safe chemical storage', 'Cleaning schedules and records'],
            ],
        ],
        [
            'code' => 'TRN-07', 'ar' => 'الإسعافات الأولية', 'en' => 'First aid',
            'months' => 24, 'audience' => TrainingAudience::Optional, 'hours' => 8, 'icon' => 'fa-kit-medical', 'color' => 'rose',
            'description' => [
                'ar' => 'التعامل مع الجروح والحروق والاختناق والإغماء في بيئة المطبخ والمصنع حتى وصول المساعدة.',
                'en' => 'Handling cuts, burns, choking and fainting in a kitchen or plant until help arrives.',
            ],
            'topics' => [
                'ar' => ['الجروح والنزيف والحروق', 'الاختناق والإنعاش القلبي الرئوي', 'حقيبة الإسعافات ومحتوياتها', 'الإبلاغ عن الإصابة وتسجيلها'],
                'en' => ['Cuts, bleeding and burns', 'Choking and CPR', 'The first-aid kit and its contents', 'Reporting and recording injuries'],
            ],
        ],
    ];

    public function run(): void
    {
        foreach (self::COURSES as $index => $course) {
            TrainingCourse::query()->firstOrCreate(
                ['client_id' => null, 'code' => $course['code']],
                [
                    'name' => ['ar' => $course['ar'], 'en' => $course['en']],
                    'validity_months' => $course['months'],
                    'audience' => $course['audience'],
                    'sort_order' => $index + 1,
                    'active' => true,
                ],
            );
        }
    }

    /**
     * Gives the library courses their description, topics, hours and cover where still empty (never
     * overwrites what the admin typed). Called by the migration that adds those columns, so `run()`
     * (called by the earlier migration that creates the table) must not.
     */
    public static function fillDetails(): void
    {
        foreach (self::COURSES as $course) {
            $model = TrainingCourse::query()->whereNull('client_id')->where('code', $course['code'])->first();

            if ($model === null) {
                continue;
            }

            $changes = [];

            if ($model->getTranslations('description') === []) {
                $changes['description'] = $course['description'];
            }

            if ($model->getTranslations('topics') === []) {
                $changes['topics'] = array_map(fn (array $lines): string => implode("\n", $lines), $course['topics']);
            }

            foreach (['hours', 'icon', 'color'] as $field) {
                if ($model->{$field} === null) {
                    $changes[$field] = $course[$field];
                }
            }

            if ($changes !== []) {
                $model->forceFill($changes)->saveQuietly();
            }
        }
    }
}
