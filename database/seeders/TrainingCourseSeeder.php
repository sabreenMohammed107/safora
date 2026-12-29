<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\TrainingAudience;
use App\Models\TrainingCourse;
use Illuminate\Database\Seeder;

/**
 * SAFORA's starter training courses (the library every company sees). Run by the migration that creates
 * the table, so a deploy needs no seeding; existing codes are left as the admin edited them.
 */
class TrainingCourseSeeder extends Seeder
{
    /**
     * @var list<array{code: string, ar: string, en: string, months: int|null, audience: TrainingAudience}>
     */
    public const array COURSES = [
        ['code' => 'TRN-01', 'ar' => 'البرنامج التثقيفي للشهادة الصحية', 'en' => 'Health certificate education programme', 'months' => 12, 'audience' => TrainingAudience::Everyone],
        ['code' => 'TRN-02', 'ar' => 'النظافة الشخصية وغسل اليدين', 'en' => 'Personal hygiene and hand washing', 'months' => 12, 'audience' => TrainingAudience::FoodHandlers],
        ['code' => 'TRN-03', 'ar' => 'الهاسب — المستوى الثاني', 'en' => 'HACCP — Level 2', 'months' => 36, 'audience' => TrainingAudience::Supervisors],
        ['code' => 'TRN-04', 'ar' => 'مسؤول سلامة الغذاء (الهاسب / ISO 22000)', 'en' => 'Food safety officer (HACCP / ISO 22000)', 'months' => 36, 'audience' => TrainingAudience::FoodSafetyOfficers],
        ['code' => 'TRN-05', 'ar' => 'مسببات الحساسية الغذائية', 'en' => 'Food allergens', 'months' => 24, 'audience' => TrainingAudience::FoodHandlers],
        ['code' => 'TRN-06', 'ar' => 'التنظيف والتعقيم', 'en' => 'Cleaning and sanitation', 'months' => 24, 'audience' => TrainingAudience::Optional],
        ['code' => 'TRN-07', 'ar' => 'الإسعافات الأولية', 'en' => 'First aid', 'months' => 24, 'audience' => TrainingAudience::Optional],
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
}
