@php
    use App\Services\Haccp\LibrarySchema;

    $user = auth('client')->user();
    $canCreate = $user->can('records.create');
    $canEdit = $user->can('records.edit');
    $canDelete = $user->can('records.delete');
@endphp

<x-layouts.portal :title="__('hazards.portal.title')">
    <div>
        <p class="font-mono text-[11px] text-teal-deep font-semibold tracking-widest">HACCP · HAZARD ANALYSIS · {{ $branch->name }}</p>
        <h1 class="text-2xl font-extrabold mt-1"><i class="fa-solid fa-biohazard text-brand-deep"></i> {{ __('hazards.portal.title') }}</h1>
        <p class="text-sm text-ink/65 mt-1 max-w-3xl">{{ __('hazards.portal.intro') }}</p>
    </div>

    @if ($errors->hasAny(['hazard_id', 'process_step_id', 'severity', 'likelihood', 'control_measures', 'decision', 'justification']))
        <ul class="card px-5 py-3 text-[12.5px] text-rose-deep list-disc ps-9">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @endif

    @if ($canCreate)
        <section class="card p-5">
            <h2 class="font-extrabold">{{ __('hazards.portal.prefill_title') }}</h2>
            <p class="text-[12.5px] text-ink/60 mt-1">{{ __('hazards.portal.prefill_intro') }}</p>

            @if ($products->isEmpty())
                <p class="mt-3 text-[12.5px] text-ink/70"><i class="fa-solid fa-circle-info text-teal-deep"></i> {{ __('hazards.portal.no_products') }}
                    <a href="{{ route('portal.products.index') }}" class="font-bold text-teal-deep hover:underline">{{ __('portal.nav.products') }}</a></p>
            @else
                <form method="POST" action="{{ route('portal.hazard-analysis.prefill') }}" class="mt-4 space-y-3">
                    @csrf
                    <label class="block max-w-md">
                        <span class="lbl">{{ __('hazards.fields.product') }} *</span>
                        <select name="product_id" required class="fld">
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected((string) old('product_id') === (string) $product->id)>{{ $product->name }} — {{ $product->sector->name }}</option>
                            @endforeach
                        </select>
                        @error('product_id')<p class="fld-error">{{ $message }}</p>@enderror
                    </label>
                    <fieldset>
                        <legend class="lbl">{{ __('hazards.fields.steps') }}</legend>
                        <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-1.5 mt-1">
                            @foreach ($stepTypes as $stepType)
                                <label class="flex items-center gap-2 text-[12.5px] rounded-lg border border-black/5 px-2.5 py-1.5 hover:bg-canvas/60">
                                    <input type="checkbox" name="step_types[]" value="{{ $stepType->id }}" @checked(in_array((string) $stepType->id, array_map('strval', (array) old('step_types', [])), true)) class="accent-teal-deep">
                                    {{ $stepType->name }}
                                </label>
                            @endforeach
                        </div>
                        @error('step_types')<p class="fld-error">{{ $message }}</p>@enderror
                        @error('step_types.*')<p class="fld-error">{{ $message }}</p>@enderror
                    </fieldset>
                    <button type="submit" class="btn-primary"><i class="fa-solid fa-wand-magic-sparkles"></i> {{ __('hazards.portal.prefill_button') }}</button>
                </form>
            @endif
        </section>
    @endif

    @forelse ($flows as $flow)
        @php($stepsById = $flow->steps->keyBy('id'))
        <section class="card">
            <div class="p-5 border-b border-black/5">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="font-extrabold flex-1"><i class="fa-solid fa-box-open text-brand-deep"></i> {{ $flow->product->name }}</h2>
                    <a href="{{ route('portal.process-flows.show', $flow) }}" class="text-[12px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-diagram-project"></i> {{ __('portal.nav.process_flows') }}</a>
                </div>
                <p class="text-[12px] text-ink/60 mt-2 flex flex-wrap items-center gap-1">
                    <span class="font-bold">{{ __('hazards.portal.flow_steps') }}:</span>
                    @forelse ($flow->steps as $step)
                        <span class="pill bg-canvas text-ink/70"><span class="font-mono">{{ $step->sequence }}</span> · {{ $step->name }}</span>
                        @unless ($loop->last)<i class="fa-solid fa-arrow-left text-[9px] text-ink/30 ltr:rotate-180"></i>@endunless
                    @empty
                        <span>{{ __('hazards.portal.no_steps') }}</span>
                    @endforelse
                </p>
            </div>

            <div class="divide-y divide-black/5">
                @foreach ($flow->analyses as $row)
                    <div class="p-4">
                        <div class="flex flex-wrap items-center gap-2 text-[13px]">
                            <span class="font-mono text-[11px] text-ink/55">{{ $row->hazard->code }}</span>
                            <span class="font-extrabold">{{ $row->hazard->name }}</span>
                            <span class="pill bg-canvas text-ink/70">{{ $row->hazard->group->label() }}</span>
                            <span class="pill bg-teal-soft text-teal-deep">{{ $row->process_step_id ? $stepsById->get($row->process_step_id)?->name : __('hazards.portal.whole_process') }}</span>
                            <span class="ms-auto">
                                @if ($row->score === null)
                                    <span class="pill bg-amber-soft text-amber-deep">{{ __('hazards.portal.not_rated') }}</span>
                                @else
                                    <span @class(['pill font-mono', 'bg-rose-soft text-rose-deep' => $row->isSignificant(), 'bg-canvas text-ink/70' => ! $row->isSignificant()])>S×L = {{ $row->score }}@if ($row->isSignificant()) · {{ __('hazards.portal.significant') }}@endif</span>
                                @endif
                            </span>
                        </div>

                        <form method="POST" action="{{ route('portal.hazard-analysis.update', $row) }}" class="mt-3 grid sm:grid-cols-2 lg:grid-cols-[5rem_5rem_minmax(0,2fr)_8rem_minmax(0,2fr)_auto] gap-2 items-end">
                            @csrf
                            @method('PUT')
                            <label class="block"><span class="lbl">{{ __('hazards.fields.severity') }}</span>
                                <input type="number" min="1" max="5" name="severity" value="{{ $row->severity }}" class="fld font-mono" dir="ltr" @disabled(! $canEdit)></label>
                            <label class="block"><span class="lbl">{{ __('hazards.fields.likelihood') }}</span>
                                <input type="number" min="1" max="5" name="likelihood" value="{{ $row->likelihood }}" class="fld font-mono" dir="ltr" @disabled(! $canEdit)></label>
                            <label class="block"><span class="lbl">{{ __('hazards.fields.control_measures') }}</span>
                                <textarea name="control_measures" rows="1" maxlength="2000" class="fld" @disabled(! $canEdit)>{{ $row->control_measures }}</textarea></label>
                            <label class="block"><span class="lbl">{{ __('hazards.fields.decision') }}</span>
                                <select name="decision" class="fld" @disabled(! $canEdit)>
                                    <option value="">—</option>
                                    @foreach (LibrarySchema::CONTROL_OUTCOMES as $decision)<option value="{{ $decision }}" @selected($row->decision === $decision)>{{ $decision }}</option>@endforeach
                                </select></label>
                            <label class="block"><span class="lbl">{{ __('hazards.fields.justification') }}</span>
                                <textarea name="justification" rows="1" maxlength="2000" class="fld" @disabled(! $canEdit)>{{ $row->justification }}</textarea></label>
                            @if ($canEdit)
                                <button type="submit" class="btn-primary" title="{{ __('common.save') }}" aria-label="{{ __('common.save') }}"><i class="fa-solid fa-floppy-disk"></i></button>
                            @endif
                        </form>

                        @if ($canDelete)
                            <form method="POST" action="{{ route('portal.hazard-analysis.destroy', $row) }}" class="flex justify-end mt-1" onsubmit="return confirm(@js(__('hazards.portal.delete_confirm', ['code' => $row->hazard->code])))">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-ghost text-rose-deep! text-[12px]"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
                            </form>
                        @endif
                    </div>
                @endforeach
            </div>

            @if ($canCreate)
                <form method="POST" action="{{ route('portal.hazard-analysis.store', $flow) }}" class="p-4 border-t border-black/5 bg-canvas/40 flex flex-wrap items-end gap-2">
                    @csrf
                    <label class="block flex-1 min-w-56"><span class="lbl">{{ __('hazards.portal.add_hazard') }}</span>
                        <select name="hazard_id" required class="fld">
                            @foreach ($hazards as $hazard)<option value="{{ $hazard->id }}">{{ $hazard->code }} · {{ $hazard->name }}</option>@endforeach
                        </select></label>
                    <label class="block w-56"><span class="lbl">{{ __('hazards.fields.step') }}</span>
                        <select name="process_step_id" class="fld">
                            <option value="">{{ __('hazards.portal.whole_process') }}</option>
                            @foreach ($flow->steps as $step)<option value="{{ $step->id }}">{{ $step->sequence }} · {{ $step->name }}</option>@endforeach
                        </select></label>
                    <button type="submit" class="btn-dark"><i class="fa-solid fa-plus"></i> {{ __('hazards.portal.add_button') }}</button>
                </form>
            @endif
        </section>
    @empty
        <p class="card px-5 py-10 text-center text-[13px] text-ink/55">{{ __('hazards.portal.empty') }}</p>
    @endforelse
</x-layouts.portal>
