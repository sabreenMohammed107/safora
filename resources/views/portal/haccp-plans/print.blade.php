@php
    $locale = app()->getLocale();
    $dir = config('safora.locales.'.$locale.'.dir');
    $ccpRows = $controlRows->filter(fn ($row) => $row->effectiveDecision() === 'CCP')->values();
    $oprpRows = $controlRows->filter(fn ($row) => $row->effectiveDecision() === 'OPRP')->values();
    $dash = __('haccp_plan.document.none');
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('haccp_plan.document.title') }} — {{ $plan->product->name }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        .sheet { font-size: 10.5px; color: #111; }
        .sheet h2 { font-size: 13px; font-weight: 800; margin: 14px 0 6px; padding-bottom: 3px; border-bottom: 2px solid #111; }
        .sheet table { width: 100%; border-collapse: collapse; }
        .sheet th, .sheet td { border: 1px solid #333; padding: 3px 5px; vertical-align: top; text-align: start; }
        .sheet th { background: #eef0f2; font-weight: 800; }
        .sheet .ccp { color: #b4232c; font-weight: 800; }
        @media print { .no-print { display: none !important; } body { background: #fff !important; } .sheet { box-shadow: none !important; margin: 0 !important; } section { break-inside: avoid; } }
    </style>
</head>
<body class="bg-canvas">
    <div class="no-print sticky top-0 z-10 flex items-center gap-3 bg-ink text-white px-5 py-2.5 text-[13px]">
        <span class="font-bold">{{ __('haccp_plan.document.title') }} · {{ $plan->product->name }}</span>
        <button type="button" onclick="window.print()" class="ms-auto px-3 py-1.5 rounded-lg bg-brand font-bold"><i class="fa-solid fa-print"></i> {{ __('haccp_plan.print') }}</button>
    </div>

    <div class="sheet bg-white max-w-[297mm] mx-auto my-5 p-6 shadow">
        <table>
            <tr>
                <th colspan="6" style="font-size: 15px; text-align: center;">{{ __('haccp_plan.document.title') }} — {{ $plan->product->name }}</th>
            </tr>
            <tr>
                <th>{{ __('haccp_plan.document.company') }}</th><td>{{ $plan->client->company }}</td>
                <th>{{ __('haccp_plan.document.branch') }}</th><td>{{ $plan->branch->name }}</td>
                <th>{{ __('haccp_plan.document.sector') }}</th><td>{{ $plan->product->sector?->name }}</td>
            </tr>
            <tr>
                <th>{{ __('haccp_plan.document.version') }}</th><td>{{ $plan->version ?: $dash }}</td>
                <th>{{ __('haccp_plan.document.approved') }}</th>
                <td>{{ $plan->isApproved() ? __('haccp_plan.approved_on', ['name' => $plan->approver?->name ?? $dash, 'date' => $plan->approved_at->toDateString()]) : __('haccp_plan.document.not_approved') }}</td>
                <th>{{ __('haccp_plan.document.review_due') }}</th><td>{{ $plan->review_due_on?->toDateString() ?? $dash }}</td>
            </tr>
        </table>
        @if ($changedSinceApproval)<p class="ccp mt-2">{{ __('haccp_plan.changed_since_approval') }}</p>@endif

        <section>
            <h2>{{ __('haccp_plan.document.team') }}</h2>
            <table>
                <tr><th>{{ __('team.fields.role') }}</th><th>{{ __('team.fields.name') }}</th><th>{{ __('team.fields.job_title') }}</th><th>{{ __('team.fields.qualification') }}</th><th>{{ __('team.fields.responsibilities') }}</th><th>{{ __('team.fields.training_expires_on') }}</th></tr>
                @forelse ($team as $member)
                    <tr><td>{{ $member->role->label() }}</td><td>{{ $member->name }}</td><td>{{ $member->job_title }}</td><td>{{ $member->qualification }}</td><td>{{ $member->responsibilities }}</td><td>{{ $member->training_expires_on?->toDateString() }}</td></tr>
                @empty
                    <tr><td colspan="6">{{ $dash }}</td></tr>
                @endforelse
            </table>
        </section>

        <section>
            <h2>{{ __('haccp_plan.document.product_description') }}</h2>
            @if ($description)
                <table>
                    <tr><th style="width: 22%">{{ __('haccp_plan.document.composition') }}</th>
                        <td>{{ $description->rawMaterials->map(fn ($material) => $material->name.($material->pivot->percentage !== null ? ' ('.(float) $material->pivot->percentage.'%)' : ''))->join(__('common.list_separator')) ?: $dash }}</td></tr>
                    <tr><th>{{ __('haccp_plan.document.allergens') }}</th><td>{{ $description->allergens()->map->label()->join(__('common.list_separator')) ?: __('materials.no_allergens') }}</td></tr>
                    <tr><th>{{ __('haccp_plan.document.packaging') }}</th><td>{{ $description->packagingMaterials->map(fn ($material) => $material->name.' ('.$material->material_type->label().')')->join(__('common.list_separator')) ?: $dash }}</td></tr>
                    <tr><th>pH / aw / {{ __('materials.description.fields.moisture') }}</th><td dir="ltr">{{ $description->ph ?? $dash }} / {{ $description->water_activity ?? $dash }} / {{ $description->moisture ?? $dash }}</td></tr>
                    @foreach (['processing', 'shelf_life', 'storage_conditions', 'intended_use', 'target_consumers', 'distribution', 'labelling'] as $field)
                        <tr><th>{{ __('materials.description.fields.'.$field) }}</th><td>{{ $description->{$field} ?? $dash }}</td></tr>
                    @endforeach
                </table>
            @else
                <p>{{ __('haccp_plan.overview.not_described') }}</p>
            @endif
        </section>

        <section>
            <h2>{{ __('haccp_plan.document.flow') }}</h2>
            <table>
                <tr><th style="width: 4%">#</th><th>{{ __('flows.fields.name') }}</th><th>{{ __('flows.fields.inputs') }}</th><th>{{ __('flows.fields.outputs') }}</th><th>{{ __('flows.fields.rework_to') }}</th></tr>
                @forelse ($flow?->steps ?? [] as $step)
                    <tr><td>{{ $step->sequence }}</td><td>{{ $step->name }}</td><td>{{ $step->inputs }}</td><td>{{ $step->outputs }}</td><td>{{ $step->reworkTo ? $step->reworkTo->sequence.' · '.$step->reworkTo->name : '' }}</td></tr>
                @empty
                    <tr><td colspan="5">{{ $dash }}</td></tr>
                @endforelse
            </table>
            <p class="mt-1">{{ $flow?->isVerified() ? __('flows.verified_by', ['name' => $flow->verifier?->name ?? $dash, 'date' => $flow->verified_at->toDateString(), 'version' => $flow->version]) : __('flows.not_verified') }}</p>
        </section>

        <section>
            <h2>{{ __('haccp_plan.document.hazards') }}</h2>
            <table>
                <tr><th>{{ __('haccp_plan.document.step') }}</th><th>{{ __('haccp_plan.document.hazard') }}</th><th>{{ __('hazards.fields.group') }}</th><th>S</th><th>L</th><th>S×L</th><th>{{ __('hazards.fields.control_measures') }}</th><th>{{ __('hazards.fields.decision') }}</th><th>{{ __('hazards.fields.justification') }}</th></tr>
                @forelse ($analyses as $row)
                    <tr>
                        <td>{{ $row->step?->name ?? __('haccp_plan.document.whole_process') }}</td>
                        <td>{{ $row->hazard->code }} · {{ $row->hazard->name }}</td>
                        <td>{{ $row->hazard->group->label() }}</td>
                        <td>{{ $row->severity }}</td><td>{{ $row->likelihood }}</td><td>{{ $row->score }}</td>
                        <td>{{ $row->control_measures }}</td>
                        <td @class(['ccp' => $row->effectiveDecision() === 'CCP'])>{{ $row->effectiveDecision() ?? $dash }}</td>
                        <td>{{ $row->justification }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9">{{ $dash }}</td></tr>
                @endforelse
            </table>
        </section>

        @foreach (['ccp_plan' => $ccpRows, 'oprp_plan' => $oprpRows] as $title => $rows)
            <section>
                <h2>{{ __('haccp_plan.document.'.$title) }}</h2>
                <table>
                    <tr><th>#</th><th>{{ __('haccp_plan.document.step') }}</th><th>{{ __('haccp_plan.document.hazard') }}</th><th>{{ __('haccp_plan.poster.limit') }}</th><th>{{ __('haccp_plan.fields.monitoring_what') }} / {{ __('haccp_plan.fields.monitoring_how') }} / {{ __('haccp_plan.fields.monitoring_frequency') }}</th><th>{{ __('haccp_plan.fields.responsible') }}</th><th>{{ __('haccp_plan.fields.corrective_action') }}</th><th>{{ __('haccp_plan.fields.verification') }}</th><th>{{ __('haccp_plan.fields.records') }}</th></tr>
                    @forelse ($rows as $row)
                        @php($control = $controls->get($row->id))
                        <tr>
                            <td class="ccp">{{ $row->effectiveDecision() }}-{{ $loop->iteration }}</td>
                            <td>{{ $row->step?->name ?? __('haccp_plan.document.whole_process') }}</td>
                            <td>{{ $row->hazard->name }}</td>
                            <td>{{ $control?->limitDisplay() ?? $dash }}</td>
                            <td>{{ collect([$control?->monitoring_what, $control?->monitoring_how, $control?->monitoring_frequency])->filter()->join(' / ') ?: $dash }}</td>
                            <td>{{ $control?->responsible?->name ?? $dash }}</td>
                            <td>{{ $control?->corrective_action ?? $dash }}</td>
                            <td>{{ $control?->verification ?? $dash }}</td>
                            <td>{{ $control?->records ?? $dash }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9">{{ $dash }}</td></tr>
                    @endforelse
                </table>
            </section>
        @endforeach

        <p class="mt-4 text-[9.5px] text-ink/60">{{ __('haccp_plan.document.printed', ['date' => now()->toDateTimeString()]) }}</p>
    </div>
</body>
</html>
