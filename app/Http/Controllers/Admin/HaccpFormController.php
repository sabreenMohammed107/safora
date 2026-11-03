<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\FormLayout;
use App\Enums\ProgramStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\HaccpFormRequest;
use App\Models\HaccpForm;
use App\Models\HaccpProgram;
use App\Services\Forms\FormConfigNormalizer;
use App\Services\Forms\LayoutConverter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * HACCP form studio (Sprint 4–5, prototype 2_FormBuilder.html?std=haccp): library with filters,
 * create from one of the ten layouts, edit in both languages, active/draft in one click, copy,
 * delete (soft — records stay) and an EIB-style preview/print. Opening the studio from a program
 * (`?return=program`) comes back to that program after saving or cancelling.
 */
class HaccpFormController extends Controller
{
    private const string MAP_DISK = 'local';

    public function __construct(
        private readonly LayoutConverter $converter,
        private readonly FormConfigNormalizer $normalizer,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'layout' => ['nullable', Rule::enum(FormLayout::class)],
            'program' => ['nullable', 'string', 'max:16'],
            'status' => ['nullable', Rule::enum(ProgramStatus::class)],
        ]);

        $forms = HaccpForm::query()
            ->with('program')
            ->when($filters['q'] ?? null, function ($query, string $search): void {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $query->where(fn ($inner) => $inner->where('code', 'like', $like)->orWhere('eib_code', 'like', $like)
                    ->orWhere('title->ar', 'like', $like)->orWhere('title->en', 'like', $like));
            })
            ->when($filters['layout'] ?? null, fn ($query, string $layout) => $query->where('layout_type', $layout))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['program'] ?? null, fn ($query, string $code) => $query->whereRelation('program', 'code', $code))
            ->orderBy('code')
            ->paginate(30)
            ->withQueryString();

        $counts = HaccpForm::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('admin.haccp.forms.index', [
            'forms' => $forms,
            'filters' => $filters,
            'programs' => HaccpProgram::query()->orderBy('sort_order')->get(['id', 'code', 'name']),
            'stats' => [
                'forms' => (int) $counts->sum(),
                'active' => (int) ($counts[ProgramStatus::Active->value] ?? 0),
                'draft' => (int) ($counts[ProgramStatus::Draft->value] ?? 0),
            ],
        ]);
    }

    /**
     * Step 1 picks the layout (and program); step 2 is the editor with a blank structure.
     */
    public function create(Request $request): View
    {
        $programs = HaccpProgram::query()->orderBy('sort_order')->get();
        $program = $programs->firstWhere('code', $request->string('program')->value());
        $layout = FormLayout::tryFrom($request->string('layout')->value());

        if ($layout === null || $program === null) {
            return view('admin.haccp.forms.layouts', ['programs' => $programs, 'program' => $program, 'returnToProgram' => $this->returnsToProgram($request)]);
        }

        $form = new HaccpForm([
            'program_id' => $program->id,
            'status' => ProgramStatus::Draft,
            'layout_type' => $layout,
            'config' => FormConfigNormalizer::blank($layout),
        ]);
        $form->setRelation('program', $program);

        return $this->editor($form, $request, nextCode: HaccpForm::nextCodeFor($program));
    }

    public function store(HaccpFormRequest $request): RedirectResponse
    {
        $program = HaccpProgram::findOrFail($request->integer('program_id'));

        $form = HaccpForm::createInProgram($program, [...$request->formData(), 'layout_type' => $request->layout()]);
        $this->syncMap($form, $request);

        return $this->afterSave($request, $form, __('forms.flash.created', ['code' => $form->code]));
    }

    public function edit(Request $request, HaccpForm $form): View
    {
        return $this->editor($form->load('program'), $request);
    }

    public function update(HaccpFormRequest $request, HaccpForm $form): RedirectResponse
    {
        $form->update($request->formData());
        $this->syncMap($form, $request);

        return $this->afterSave($request, $form, __('forms.flash.saved', ['code' => $form->code]));
    }

    /**
     * Active ⇄ draft in one click from the library or the program's form table.
     */
    public function updateStatus(Request $request, HaccpForm $form): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::enum(ProgramStatus::class)]])['status'];

        $form->update(['status' => $status]);

        return back()->with('status', __('forms.flash.status', ['code' => $form->code, 'status' => $form->status->label()]));
    }

    /**
     * Duplicates the form in the same program under the next code, as a draft.
     */
    public function copy(HaccpForm $form): RedirectResponse
    {
        $copy = HaccpForm::createInProgram($form->program, [
            'title' => collect($form->getTranslations('title'))->map(fn (string $title, string $locale): string => $title.__('forms.studio.copy_suffix', locale: $locale))->all(),
            'frequency' => $form->getTranslations('frequency'),
            'status' => ProgramStatus::Draft,
            'layout_type' => $form->layout_type,
            'config' => $form->config,
        ]);

        if ($form->map_path && Storage::disk(self::MAP_DISK)->exists($form->map_path)) {
            $path = 'haccp-maps/'.$copy->code.'-'.basename($form->map_path);
            Storage::disk(self::MAP_DISK)->copy($form->map_path, $path);
            $copy->update(['map_path' => $path]);
        }

        return redirect()->route('admin.haccp.forms.edit', $copy)->with('status', __('forms.flash.copied', ['code' => $copy->code]));
    }

    /**
     * Soft delete: the form disappears for clients, its code is never reused and records stay.
     */
    public function destroy(HaccpForm $form): RedirectResponse
    {
        $form->delete();

        return back()->with('status', __('forms.flash.deleted', ['code' => $form->code]));
    }

    /**
     * Preview / print in the EIB paper layout, in the chosen language.
     */
    public function print(Request $request, HaccpForm $form): View
    {
        $locale = $request->validate(['lang' => ['nullable', Rule::in(array_keys(config('safora.locales')))]])['lang'] ?? app()->getLocale();
        app()->setLocale($locale);

        return view('admin.haccp.forms.print', [
            'form' => $form->load('program'),
            'fields' => $form->fields(),
            'seedRows' => $this->converter->seedRows($form->layout_type, $form->config),
            'locale' => $locale,
            'mapUrl' => $form->map_path ? route('admin.haccp.forms.map', $form) : null,
        ]);
    }

    /**
     * The site-map image, kept on private storage.
     */
    public function map(HaccpForm $form): StreamedResponse
    {
        abort_unless($form->map_path && Storage::disk(self::MAP_DISK)->exists($form->map_path), 404);

        return Storage::disk(self::MAP_DISK)->response($form->map_path, headers: ['Cache-Control' => 'private, max-age=300']);
    }

    private function editor(HaccpForm $form, Request $request, ?string $nextCode = null): View
    {
        return view('admin.haccp.forms.edit', [
            'form' => $form,
            'code' => $form->exists ? $form->code : $nextCode,
            'fields' => $this->converter->fields($form->layout_type, $form->config),
            'returnToProgram' => $this->returnsToProgram($request),
            'mapUrl' => $form->exists && $form->map_path ? route('admin.haccp.forms.map', $form) : null,
        ]);
    }

    private function afterSave(Request $request, HaccpForm $form, string $message): RedirectResponse
    {
        $target = $this->returnsToProgram($request)
            ? route('admin.haccp.programs.index', ['program' => $form->program->code])
            : route('admin.haccp.forms.edit', $form);

        return redirect($target)->with('status', $message);
    }

    /**
     * Only the fixed "back to program" target is honoured, never a caller-supplied URL.
     */
    private function returnsToProgram(Request $request): bool
    {
        return $request->input('return') === 'program';
    }

    private function syncMap(HaccpForm $form, HaccpFormRequest $request): void
    {
        if (! $request->wantsMapUpload() && ! $request->wantsMapRemoved()) {
            return;
        }

        if ($form->map_path) {
            Storage::disk(self::MAP_DISK)->delete($form->map_path);
        }

        $form->update([
            'map_path' => $request->wantsMapUpload() ? $request->file('map_image')->store('haccp-maps', self::MAP_DISK) : null,
        ]);
    }
}
