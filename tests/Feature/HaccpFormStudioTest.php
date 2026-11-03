<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdminPermission;
use App\Enums\FormLayout;
use App\Enums\ProgramStatus;
use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\HaccpForm;
use App\Models\HaccpProgram;
use App\Services\Forms\FormConfigNormalizer;
use Database\Seeders\HaccpProgramSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The HACCP form studio: access, code rules, create/edit/copy/status/delete, return-to-program,
 * the standard forms of a new program, preview/print of every layout and the site-map image.
 */
class HaccpFormStudioTest extends TestCase
{
    use RefreshDatabase;

    private HaccpProgram $program;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(HaccpProgramSeeder::class);
        $this->program = HaccpProgram::where('code', 'PRP-05')->firstOrFail();
        $this->admin = Admin::factory()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(FormLayout $layout, array $overrides = []): array
    {
        $config = FormConfigNormalizer::blank($layout);
        array_walk_recursive($config, function (mixed &$value, string|int $key): void {
            if ($key === 'ar' && $value === '') {
                $value = 'نص';
            }
        });

        return [
            'program_id' => $this->program->id,
            'layout_type' => $layout->value,
            'title' => ['ar' => 'نموذج تجريبي', 'en' => 'Test form'],
            'frequency' => ['ar' => 'يومي', 'en' => ''],
            'status' => ProgramStatus::Active->value,
            'config' => json_encode($config),
            ...$overrides,
        ];
    }

    public function test_studio_requires_haccp_permission(): void
    {
        $form = HaccpForm::factory()->for($this->program, 'program')->create();
        $viewer = Admin::factory()->withRole(AdminRole::factory()->granting([AdminPermission::ClientsView])->create())->create();

        $this->actingAs($viewer, 'admin');
        $this->get(route('admin.haccp.forms.index'))->assertForbidden();
        $this->get(route('admin.haccp.forms.print', $form))->assertForbidden();
        $this->get(route('admin.haccp.forms.map', $form))->assertForbidden();
        $this->post(route('admin.haccp.forms.store'), $this->payload(FormLayout::Simple))->assertForbidden();
        $this->delete(route('admin.haccp.forms.destroy', $form))->assertForbidden();

        $this->assertNotSoftDeleted($form);
    }

    public function test_library_filters_by_layout_status_and_search(): void
    {
        HaccpForm::factory()->for($this->program, 'program')->create(['code' => 'PRP-05-F01', 'title' => ['ar' => 'سجل الغسيل']]);
        HaccpForm::factory()->for($this->program, 'program')->layout(FormLayout::MatrixMonth)->draft()->create(['code' => 'PRP-05-F02', 'title' => ['ar' => 'مصفوفة التعقيم']]);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.haccp.forms.index', ['layout' => 'matrix_month', 'status' => 'draft']))
            ->assertOk()->assertSee('PRP-05-F02')->assertDontSee('PRP-05-F01');

        $this->get(route('admin.haccp.forms.index', ['q' => 'الغسيل']))->assertSee('PRP-05-F01')->assertDontSee('PRP-05-F02');
    }

    public function test_create_generates_the_next_code_never_reusing_a_deleted_one(): void
    {
        HaccpForm::factory()->for($this->program, 'program')->create(['code' => 'PRP-05-F07'])->delete();

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.haccp.forms.create', ['program' => 'PRP-05', 'layout' => 'eib_log']))
            ->assertOk()->assertSee('PRP-05-F08');

        $this->post(route('admin.haccp.forms.store'), $this->payload(FormLayout::AuditSections, ['code' => 'HACK-01']))
            ->assertRedirect(route('admin.haccp.forms.edit', 'PRP-05-F08'));

        $form = HaccpForm::where('code', 'PRP-05-F08')->firstOrFail();
        $this->assertSame(FormLayout::AuditSections, $form->layout_type);
        $this->assertSame('نموذج تجريبي', $form->getTranslation('title', 'ar'));
    }

    public function test_update_keeps_code_program_and_layout(): void
    {
        $form = HaccpForm::factory()->for($this->program, 'program')->create(['code' => 'PRP-05-F01']);
        $other = HaccpProgram::where('code', 'PRP-06')->first();

        $this->actingAs($this->admin, 'admin')
            ->put(route('admin.haccp.forms.update', $form), $this->payload(FormLayout::EibLog, [
                'program_id' => $other->id, 'layout_type' => 'simple', 'title' => ['ar' => 'عنوان جديد', 'en' => ''],
            ]))
            ->assertRedirect(route('admin.haccp.forms.edit', $form));

        $form->refresh();
        $this->assertSame('PRP-05-F01', $form->code);
        $this->assertSame($this->program->id, $form->program_id);
        $this->assertSame(FormLayout::EibLog, $form->layout_type);
        $this->assertSame('عنوان جديد', $form->title);
    }

    public function test_invalid_structure_is_rejected_with_a_config_error(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.haccp.forms.store'), $this->payload(FormLayout::Simple, [
                'config' => json_encode(['fields' => [['label' => ['ar' => ''], 'type' => 'evil']]]),
            ]))
            ->assertSessionHasErrors('config');

        $this->post(route('admin.haccp.forms.store'), $this->payload(FormLayout::Simple, ['config' => 'not json']))->assertSessionHasErrors('config');

        $this->assertSame(0, HaccpForm::count());
    }

    public function test_status_toggle_copy_and_soft_delete(): void
    {
        $form = HaccpForm::factory()->for($this->program, 'program')->create(['code' => 'PRP-05-F01', 'title' => ['ar' => 'سجل', 'en' => 'Log']]);

        $this->actingAs($this->admin, 'admin')
            ->patch(route('admin.haccp.forms.status', $form), ['status' => 'draft'])->assertSessionHas('status');
        $this->assertSame(ProgramStatus::Draft, $form->fresh()->status);

        $this->post(route('admin.haccp.forms.copy', $form))->assertRedirect(route('admin.haccp.forms.edit', 'PRP-05-F02'));
        $copy = HaccpForm::where('code', 'PRP-05-F02')->firstOrFail();
        $this->assertSame(ProgramStatus::Draft, $copy->status);
        $this->assertSame($form->config, $copy->config);
        $this->assertSame('Log (copy)', $copy->getTranslation('title', 'en'));

        $this->delete(route('admin.haccp.forms.destroy', $form))->assertSessionHas('status');
        $this->assertSoftDeleted($form);
        $this->get(route('admin.haccp.forms.edit', $form))->assertNotFound();
    }

    public function test_opening_from_a_program_returns_to_it_and_ignores_other_targets(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.haccp.forms.store'), $this->payload(FormLayout::Simple, ['return' => 'program']))
            ->assertRedirect(route('admin.haccp.programs.index', ['program' => 'PRP-05']));

        $this->post(route('admin.haccp.forms.store'), $this->payload(FormLayout::Simple, ['return' => 'https://evil.example']))
            ->assertRedirect(route('admin.haccp.forms.edit', 'PRP-05-F02'));
    }

    public function test_program_page_lists_its_forms_and_new_programs_can_get_the_standard_forms(): void
    {
        HaccpForm::factory()->for($this->program, 'program')->create(['code' => 'PRP-05-F01']);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.haccp.programs.index', ['program' => 'PRP-05']))
            ->assertOk()->assertSee('PRP-05-F01');

        $group = $this->program->group_id;
        $this->post(route('admin.haccp.programs.store'), [
            'group_id' => $group, 'icon' => 'fa-star', 'status' => 'draft',
            'name' => ['ar' => 'برنامج جديد'], 'checks' => ['ar' => "سؤال أول\nسؤال ثانٍ"],
            'with_standard_forms' => '1',
        ]);

        $program = HaccpProgram::where('code', 'PRP-23')->firstOrFail();
        $forms = $program->forms()->get();
        $this->assertSame(['PRP-23-F01', 'PRP-23-F02'], $forms->pluck('code')->all());
        $this->assertSame([FormLayout::AuditSections, FormLayout::ReportEntry], $forms->pluck('layout_type')->all());
        $this->assertTrue($forms->every(fn (HaccpForm $form): bool => $form->status === ProgramStatus::Draft));
        $this->assertSame('سؤال ثانٍ', $forms[0]->config['sections'][0]['criteria'][1]['ar']);

        $this->delete(route('admin.haccp.programs.destroy', $program))->assertSessionHas('error');
        $this->assertModelExists($program);
    }

    /**
     * @return array<string, array{FormLayout, string}>
     */
    public static function layoutsAndLocales(): array
    {
        $cases = [];

        foreach (FormLayout::cases() as $layout) {
            foreach (['ar', 'en'] as $locale) {
                $cases[$layout->value.' '.$locale] = [$layout, $locale];
            }
        }

        return $cases;
    }

    #[DataProvider('layoutsAndLocales')]
    public function test_every_layout_previews_edits_and_prints_in_both_languages(FormLayout $layout, string $locale): void
    {
        $this->actingAs($this->admin, 'admin')->post(route('admin.haccp.forms.store'), $this->payload($layout))->assertSessionHasNoErrors();
        $form = HaccpForm::firstOrFail();

        $this->get(route('admin.haccp.forms.edit', $form))->assertOk()->assertSee($form->code);

        $this->get(route('admin.haccp.forms.print', [$form, 'lang' => $locale]))
            ->assertOk()
            ->assertSee('dir="'.config('safora.locales.'.$locale.'.dir').'"', false)
            ->assertSee($locale === 'ar' ? 'نموذج تجريبي' : 'Test form')
            ->assertSee(__('forms.print.approved_by', locale: $locale));
    }

    public function test_site_map_image_is_stored_privately_served_to_admins_and_replaced(): void
    {
        Storage::fake('local');

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.haccp.forms.store'), $this->payload(FormLayout::SiteMap, ['map_image' => UploadedFile::fake()->image('map.png', 800, 600)]))
            ->assertSessionHasNoErrors();

        $form = HaccpForm::firstOrFail();
        Storage::disk('local')->assertExists($form->map_path);
        $this->get(route('admin.haccp.forms.map', $form))->assertOk();
        $this->get(route('admin.haccp.forms.print', $form))->assertSee(route('admin.haccp.forms.map', $form));

        $oldPath = $form->map_path;
        $this->put(route('admin.haccp.forms.update', $form), $this->payload(FormLayout::SiteMap, ['remove_map' => '1']));
        Storage::disk('local')->assertMissing($oldPath);
        $this->assertNull($form->fresh()->map_path);
        $this->get(route('admin.haccp.forms.map', $form))->assertNotFound();

        $this->put(route('admin.haccp.forms.update', $form), $this->payload(FormLayout::SiteMap, ['map_image' => UploadedFile::fake()->create('map.php', 10, 'application/x-php')]))
            ->assertSessionHasErrors('map_image');
    }
}
