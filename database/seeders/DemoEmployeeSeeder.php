<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EmployeeCategory;
use App\Enums\TrainingAudience;
use App\Models\Client;
use App\Models\ClientBranch;
use App\Models\Employee;
use App\Models\EmployeeHealthCertificate;
use App\Models\EmployeeTraining;
use App\Models\TrainingCourse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Demo «العاملون والشهادات» data: 15 employees per company (spread over its active branches), each with
 * a health certificate (mostly valid, some expiring within the alert window, two expired, one missing;
 * some with an earlier renewal) and the trainings their job requires (mostly valid, a few expiring,
 * expired or missing; group sessions share a session code), plus optional courses and one company
 * course (CT-01). Deterministic per company code. Companies that already have 15 employees are
 * skipped; one with fewer gets the rest. Run on a server with `--class=DemoEmployeeSeeder --force`.
 */
class DemoEmployeeSeeder extends Seeder
{
    public const int PER_CLIENT = 15;

    /**
     * Job slots: title, category, handles food, English title. The first two are the food safety officers.
     *
     * @var list<array{0: string, 1: EmployeeCategory, 2: bool, 3: string}>
     */
    private const array ROSTER = [
        ['مسؤول سلامة الغذاء', EmployeeCategory::Supervisor, true, 'Food safety officer'],
        ['مشرف المطبخ', EmployeeCategory::Supervisor, true, 'Kitchen supervisor'],
        ['مشرف وردية', EmployeeCategory::Supervisor, true, 'Shift supervisor'],
        ['طاهٍ رئيسي', EmployeeCategory::FoodHandler, true, 'Head chef'],
        ['طاهٍ', EmployeeCategory::FoodHandler, true, 'Cook'],
        ['طاهٍ', EmployeeCategory::FoodHandler, true, 'Cook'],
        ['مساعد طاهٍ', EmployeeCategory::FoodHandler, true, 'Assistant cook'],
        ['مساعد طاهٍ', EmployeeCategory::FoodHandler, true, 'Assistant cook'],
        ['معد سلطات ومقبلات', EmployeeCategory::FoodHandler, true, 'Salad and starters maker'],
        ['خباز', EmployeeCategory::FoodHandler, true, 'Baker'],
        ['عامل تحضير', EmployeeCategory::FoodHandler, true, 'Prep worker'],
        ['أمين مستودع', EmployeeCategory::Other, true, 'Storekeeper'],
        ['عامل نظافة', EmployeeCategory::Other, false, 'Cleaner'],
        ['سائق توصيل', EmployeeCategory::Other, false, 'Delivery driver'],
        ['محاسب', EmployeeCategory::Administrative, false, 'Accountant'],
    ];

    /**
     * Name, nationality, Saudi (national ID starts with 1, iqama with 2), English name.
     *
     * @var list<array{0: string, 1: string, 2: bool, 3: string}>
     */
    private const array PEOPLE = [
        ['عبدالرحمن محمد العتيبي', 'سعودي', true, 'Abdulrahman Mohammed Al-Otaibi'], ['فيصل سعد القحطاني', 'سعودي', true, 'Faisal Saad Al-Qahtani'], ['نوف عبدالله الشهري', 'سعودية', true, 'Nouf Abdullah Al-Shehri'],
        ['تركي ناصر الدوسري', 'سعودي', true, 'Turki Nasser Al-Dosari'], ['ريم خالد الزهراني', 'سعودية', true, 'Reem Khalid Al-Zahrani'], ['ماجد فهد الحربي', 'سعودي', true, 'Majed Fahad Al-Harbi'],
        ['محمد أحمد عبدالعزيز', 'مصري', false, 'Mohamed Ahmed Abdelaziz'], ['أحمد سمير حسن', 'مصري', false, 'Ahmed Samir Hassan'], ['محمود إبراهيم السيد', 'مصري', false, 'Mahmoud Ibrahim El-Sayed'],
        ['خالد يوسف النابلسي', 'أردني', false, 'Khaled Yousef Al-Nabulsi'], ['سامر عادل الحلبي', 'سوري', false, 'Samer Adel Al-Halabi'], ['عمر حسين اليمني', 'يمني', false, 'Omar Hussein Al-Yamani'],
        ['راجيش كومار', 'هندي', false, 'Rajesh Kumar'], ['أنيل نير', 'هندي', false, 'Anil Nair'], ['محمد عرفان', 'باكستاني', false, 'Muhammad Irfan'],
        ['عمران علي خان', 'باكستاني', false, 'Imran Ali Khan'], ['جون كارلو سانتوس', 'فلبيني', false, 'John Carlo Santos'], ['ماريا كريستينا رييس', 'فلبينية', false, 'Maria Cristina Reyes'],
        ['رحيم الدين', 'بنغلاديشي', false, 'Rahim Uddin'], ['كمال حسين', 'بنغلاديشي', false, 'Kamal Hossain'], ['بيكاش ثابا', 'نيبالي', false, 'Bikash Thapa'],
        ['يوسف عبدالله آدم', 'سوداني', false, 'Yousif Abdalla Adam'], ['مصطفى عثمان الطيب', 'سوداني', false, 'Mustafa Osman Al-Tayeb'], ['إسماعيل حسن علي', 'إثيوبي', false, 'Ismail Hassen Ali'],
        ['حسن محمود فرج', 'مصري', false, 'Hassan Mahmoud Farag'], ['سارة محمد العمري', 'سعودية', true, 'Sarah Mohammed Al-Omari'], ['بدر علي المطيري', 'سعودي', true, 'Bader Ali Al-Mutairi'],
        ['وليد كمال منصور', 'لبناني', false, 'Walid Kamal Mansour'], ['أرجون ميهتا', 'هندي', false, 'Arjun Mehta'], ['ناصر سالم باوزير', 'سعودي', true, 'Nasser Salem Bawazir'],
    ];

    /**
     * Who gives each SAFORA course: provider, trainer, external certificate (with a number) or not.
     *
     * @var array<string, array{0: string, 1: string, 2: bool}>
     */
    private const array PROVIDERS = [
        'TRN-01' => ['مركز سلامة الغذاء للتدريب', 'د. هالة منصور', true],
        'TRN-02' => ['تدريب داخلي', 'مسؤول سلامة الغذاء', false],
        'TRN-03' => ['أكاديمية الجودة الغذائية', 'م. سامي الخطيب', true],
        'TRN-04' => ['أكاديمية الجودة الغذائية', 'د. وائل الشريف', true],
        'TRN-05' => ['تدريب داخلي', 'مسؤول سلامة الغذاء', false],
        'TRN-06' => ['شركة حلول التعقيم', 'أ. منى عبدالكريم', true],
        'TRN-07' => ['مركز الإسعافات الأولية المعتمد', 'أ. طارق الغامدي', true],
    ];

    private Randomizer $random;

    private CarbonImmutable $today;

    public function run(): void
    {
        $this->today = CarbonImmutable::today();

        Client::query()->orderBy('code')->get()->each(function (Client $client): void {
            $branches = $client->branches()->where('active', true)->orderBy('code')->get();
            $existing = Employee::query()->where('client_id', $client->id)->count();

            if ($branches->isEmpty() || $existing >= self::PER_CLIENT) {
                return;
            }

            $this->random = new Randomizer(new Mt19937(crc32($client->code)));
            DB::transaction(fn () => $this->seedClient($client, $branches, self::PER_CLIENT - $existing));
        });
    }

    /**
     * @param  Collection<int, ClientBranch>  $branches
     */
    private function seedClient(Client $client, Collection $branches, int $count): void
    {
        $courses = $this->courses($client);
        $people = $this->random->shuffleArray(self::PEOPLE);
        $certificates = $this->random->shuffleArray(array_merge(array_fill(0, 9, 'valid'), array_fill(0, 3, 'expiring'), ['expired', 'expired', 'missing']));
        $lastCode = Employee::query()->where('client_id', $client->id)->pluck('code')->map(fn (string $code): int => (int) preg_replace('/\D/', '', $code))->max() ?? 0;
        $sessions = [];

        for ($slot = 0; $slot < $count; $slot++) {
            [$title, $category, $handlesFood, $titleEn] = self::ROSTER[$slot];
            [$name, $nationality, $saudi, $nameEn] = $people[$slot];
            $branch = $branches[$slot % $branches->count()];
            $officer = $slot === 0 || ($slot === 1 && $branches->count() > 1);

            $employee = Employee::create([
                'client_id' => $client->id,
                'branch_id' => $branch->id,
                'code' => sprintf('EMP-%03d', ++$lastCode),
                'name' => $name,
                'name_en' => $nameEn,
                'job_title' => $title,
                'job_title_en' => $titleEn,
                'category' => $category,
                'handles_food' => $handlesFood,
                'nationality' => $nationality,
                'phone' => sprintf('+966 5%d %03d %04d', $this->random->getInt(0, 9), $this->random->getInt(100, 999), $this->random->getInt(1000, 9999)),
                'national_id' => ($saudi ? '1' : '2').$this->random->getInt(100000000, 999999999),
                'hired_on' => $this->today->subDays($this->random->getInt(60, 2200))->toDateString(),
                'is_food_safety_officer' => $officer,
                'active' => true,
            ]);

            $this->addCertificate($employee, $branch, $officer ? 'valid' : $certificates[$slot]);

            foreach ($courses as $course) {
                $this->addTraining($employee, $course, $officer, $sessions);
            }
        }
    }

    /**
     * SAFORA's active courses plus the company's own CT-01 (added when the company has none).
     *
     * @return Collection<int, TrainingCourse>
     */
    private function courses(Client $client): Collection
    {
        if (! TrainingCourse::query()->where('client_id', $client->id)->exists()) {
            TrainingCourse::create([
                'client_id' => $client->id,
                'code' => 'CT-01',
                'name' => ['ar' => 'استلام المواد الغذائية وتخزينها', 'en' => 'Receiving and storing food'],
                'description' => [
                    'ar' => 'فحص الشحنات عند الاستلام، وحرارة المبرد والمجمد، وترتيب المخزون بنظام الوارد أولاً يصرف أولاً.',
                    'en' => 'Checking deliveries on arrival, chiller and freezer temperatures, and stock rotation first in, first out.',
                ],
                'topics' => [
                    'ar' => "فحص المركبة والمنتج عند الاستلام\nحرارة الاستلام للمبرد والمجمد\nالوارد أولاً يصرف أولاً\nفصل المواد الخام عن الجاهزة",
                    'en' => "Checking the vehicle and goods on arrival\nReceiving temperatures for chilled and frozen goods\nFirst in, first out\nKeeping raw and ready-to-eat apart",
                ],
                'validity_months' => 24,
                'hours' => 2,
                'icon' => 'fa-truck-fast',
                'color' => 'amber',
                'audience' => TrainingAudience::Optional,
                'sort_order' => 1,
                'active' => true,
            ]);
        }

        return TrainingCourse::query()->availableTo($client->id)->get();
    }

    private function addCertificate(Employee $employee, ClientBranch $branch, string $scenario): void
    {
        if ($scenario === 'missing') {
            return;
        }

        $expires = match ($scenario) {
            'expiring' => $this->today->addDays($this->random->getInt(4, 26)),
            'expired' => $this->today->subDays($this->random->getInt(3, 70)),
            default => $this->today->addDays($this->random->getInt(45, 330)),
        };
        $issuer = $this->issuer((string) $branch->city);

        if ($scenario === 'valid' && $this->random->getInt(1, 10) <= 4) {
            $this->certificate($employee, $issuer, $expires->subYear());
        }

        $this->certificate($employee, $issuer, $expires);
    }

    private function certificate(Employee $employee, string $issuer, CarbonImmutable $expires): void
    {
        EmployeeHealthCertificate::create([
            'client_id' => $employee->client_id,
            'employee_id' => $employee->id,
            'number' => (string) $this->random->getInt(1000000000, 9999999999),
            'issuer' => $issuer,
            'issued_on' => $expires->subYear()->toDateString(),
            'expires_on' => $expires->toDateString(),
        ]);
    }

    /**
     * One training (or none) for a course: required courses are mostly valid, some expiring / expired
     * / missing (never for the officer's courses); optional ones are taken by some. Valid group
     * trainings of a branch share a date and a session code.
     *
     * @param  array<string, array{0: CarbonImmutable, 1: string}>  $sessions
     */
    private function addTraining(Employee $employee, TrainingCourse $course, bool $officer, array &$sessions): void
    {
        $required = $course->audience->requires($employee);
        $months = $course->expires() ? (int) $course->validity_months : 24;
        $roll = $this->random->getInt(1, 100);

        if (! $required) {
            $takes = match ($course->code) {
                'TRN-06' => $employee->category !== EmployeeCategory::Administrative && $roll <= 35,
                'TRN-07' => $employee->category === EmployeeCategory::Supervisor ? $roll <= 70 : $roll <= 15,
                'CT-01' => $employee->job_title === 'أمين مستودع' || ($employee->handles_food && $roll <= 25),
                default => false,
            };

            if (! $takes) {
                return;
            }

            $scenario = 'valid';
        } else {
            $scenario = match (true) {
                $officer => 'valid',
                $roll <= 8 => 'missing',
                $roll <= 16 => 'expiring',
                $roll <= 22 => 'expired',
                default => 'valid',
            };
        }

        if ($scenario === 'missing') {
            return;
        }

        $session = null;

        if ($scenario === 'valid' && in_array($course->code, ['TRN-01', 'TRN-02', 'TRN-05', 'TRN-06'], true)) {
            $key = $employee->branch_id.'-'.$course->id;
            $sessions[$key] ??= (function () use ($months): array {
                $date = $this->today->subMonths($this->random->getInt(1, max(1, $months - 3)))->setTime(9, $this->random->getInt(0, 59));

                return [$date->startOfDay(), 'SES-'.$date->format('ymd-Hi').sprintf('%02d', $this->random->getInt(0, 59))];
            })();
            [$trainedOn, $session] = $sessions[$key];
        } else {
            $trainedOn = match ($scenario) {
                'expiring' => $this->today->addDays($this->random->getInt(5, 25))->subMonths($months),
                'expired' => $this->today->subDays($this->random->getInt(10, 120))->subMonths($months),
                default => $this->today->subMonths($this->random->getInt(1, max(1, $months - 3)))->subDays($this->random->getInt(0, 20)),
            };
        }

        [$provider, $trainer, $external] = self::PROVIDERS[$course->code] ?? ['تدريب داخلي', 'أمين المستودع الرئيسي', false];
        $scored = in_array($course->code, ['TRN-03', 'TRN-04'], true);

        EmployeeTraining::create([
            'client_id' => $employee->client_id,
            'employee_id' => $employee->id,
            'training_course_id' => $course->id,
            'trained_on' => $trainedOn->toDateString(),
            'provider' => $provider,
            'trainer' => $trainer,
            'certificate_number' => $external ? sprintf('%s-%s-%04d', str_replace('-', '', $course->code), $trainedOn->format('y'), $this->random->getInt(1, 9999)) : null,
            'result' => ! $required && $course->code === 'TRN-07' && $roll % 3 === 0 ? 'attended' : 'passed',
            'score' => $scored ? $this->random->getInt(72, 98).'%' : null,
            'expires_on' => $course->expires() ? $trainedOn->addMonths($months)->toDateString() : null,
            'session_code' => $session,
        ]);
    }

    private function issuer(string $city): string
    {
        return match (true) {
            str_contains($city, 'الرياض') => 'أمانة منطقة الرياض',
            str_contains($city, 'جدة') => 'أمانة محافظة جدة',
            str_contains($city, 'مكة') => 'أمانة العاصمة المقدسة',
            str_contains($city, 'الدمام'), str_contains($city, 'الخبر') => 'أمانة المنطقة الشرقية',
            str_contains($city, 'المدينة') => 'أمانة منطقة المدينة المنورة',
            $city !== '' => 'أمانة '.$city,
            default => 'منصة بلدي',
        };
    }
}
