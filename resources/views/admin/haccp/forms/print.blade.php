@php
    use App\Enums\FormLayout;
    use App\Services\Forms\FormText;

    $t = fn (array|string|null $text): string => FormText::in($text, $locale);
    $config = $form->config;
    $layout = $form->layout_type;
    $dir = config('safora.locales.'.$locale.'.dir');
    $wide = in_array($layout, [FormLayout::EibLog, FormLayout::ReportEntry, FormLayout::DatedGrid, FormLayout::MatrixMonth, FormLayout::TrendReport], true);
    $byKey = collect($fields)->keyBy('key');
    $choices = fn (array $field): string => collect($field['options'] ?? [])->map(fn (array $option): string => '☐ '.$t($option))->implode('   ');
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $form->code }} — {{ $form->getTranslation('title', $locale) }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 {{ $wide ? 'landscape' : 'portrait' }}; margin: 10mm; }
        .sheet { font-size: 11px; color: #111; }
        .sheet table { width: 100%; border-collapse: collapse; }
        .sheet th, .sheet td { border: 1px solid #333; padding: 3px 5px; vertical-align: top; }
        .sheet th { background: #eef0f2; font-weight: 800; }
        .sheet .blank td { height: 22px; }
        .sheet .box { border: 1px solid #333; padding: 6px 8px; }
        @media print { .no-print { display: none !important; } body { background: #fff !important; } .sheet { box-shadow: none !important; margin: 0 !important; } }
    </style>
</head>
<body class="bg-canvas">
    <div class="no-print sticky top-0 z-10 flex flex-wrap items-center gap-3 bg-ink text-white px-5 py-2.5 text-[13px]">
        <span class="font-bold">{{ __('forms.print.preview_banner') }}</span>
        <span class="ms-auto flex items-center gap-1">
            <span class="text-white/60">{{ __('forms.print.language') }}:</span>
            @foreach (config('safora.locales') as $code => $meta)
                <a href="{{ route('admin.haccp.forms.print', [$form, 'lang' => $code]) }}" @class(['px-2 py-1 rounded-md font-bold', 'bg-white text-ink' => $code === $locale, 'hover:bg-white/10' => $code !== $locale])>{{ $meta['name'] }}</a>
            @endforeach
        </span>
        <button type="button" onclick="window.print()" class="px-3 py-1.5 rounded-lg bg-brand font-bold"><i class="fa-solid fa-print"></i> {{ __('forms.print.print_button') }}</button>
    </div>

    <main class="sheet bg-white mx-auto my-5 p-6 shadow-sm space-y-3 {{ $wide ? 'max-w-[297mm]' : 'max-w-[210mm]' }}">
        {{-- ───── Header (EIB) ───── --}}
        <table>
            <tr>
                <td rowspan="2" class="w-36 text-center align-middle"><span class="wordmark text-lg" dir="ltr">SAFORA</span></td>
                <td colspan="4" class="text-center text-[15px] font-extrabold align-middle">{{ $form->getTranslation('title', $locale) }}</td>
                <td class="w-40"><b>{{ __('forms.print.code') }}:</b> <span class="font-mono" dir="ltr">{{ $form->code }}</span>@if ($form->eib_code)<br><span class="font-mono text-[10px]" dir="ltr">EIB {{ $form->eib_code }}</span>@endif</td>
            </tr>
            <tr>
                <td><b>{{ __('forms.print.facility') }}:</b></td>
                <td><b>{{ __('forms.print.branch') }}:</b></td>
                <td><b>{{ __('forms.print.program') }}:</b> {{ $form->program->code }} — {{ $form->program->getTranslation('name', $locale) }}</td>
                <td><b>{{ __('forms.print.frequency') }}:</b> {{ $form->getTranslation('frequency', $locale) ?: '—' }}</td>
                <td><b>{{ __('forms.print.version') }}:</b> <span class="font-mono">{{ $config['version'] ?? '01' }}</span> · <b>{{ __('forms.print.page') }}:</b> ___</td>
            </tr>
        </table>

        @if (filled($config['purpose']['ar'] ?? null) || filled($config['acceptance']['ar'] ?? null))
            <table>
                @if (filled($config['purpose']['ar'] ?? null))<tr><th class="w-36 text-start">{{ __('forms.print.purpose') }}</th><td>{{ $t($config['purpose']) }}</td></tr>@endif
                @if (filled($config['acceptance']['ar'] ?? null))<tr><th class="w-36 text-start">{{ __('forms.print.acceptance') }}</th><td>{{ $t($config['acceptance']) }}</td></tr>@endif
            </table>
        @endif

        {{-- ───── Body per layout ───── --}}
        @switch($layout)
            @case(FormLayout::EibLog)
            @case(FormLayout::ReportEntry)
                <table>
                    <thead><tr>
                        <th class="w-8">{{ __('forms.print.no') }}</th>
                        @foreach ($fields as $field)<th>{{ $t($field['label']) }}@isset($field['unit']) <span dir="ltr">({{ $field['unit'] }})</span>@endisset</th>@endforeach
                    </tr></thead>
                    <tbody>
                        @for ($row = 1; $row <= ($layout === FormLayout::EibLog ? $config['rows'] : $config['blankRows']); $row++)
                            <tr class="blank"><td class="text-center font-mono">{{ $row }}</td>@foreach ($fields as $field)<td></td>@endforeach</tr>
                        @endfor
                    </tbody>
                </table>
                @if ($layout === FormLayout::EibLog && isset($byKey['result']))
                    <p class="text-[10px]"><b>{{ $t($byKey['result']['label']) }}:</b> {{ $choices($byKey['result']) }}</p>
                @endif
                @break

            @case(FormLayout::Simple)
                <table>
                    @foreach ($fields as $field)
                        <tr class="blank">
                            <th class="w-1/3 text-start">{{ $t($field['label']) }}@if ($field['required']) *@endif</th>
                            <td>{{ $field['type'] === 'select' ? $choices($field) : '' }}@if ($field['type'] === 'textarea')<div class="h-12"></div>@endif</td>
                        </tr>
                    @endforeach
                </table>
                @break

            @case(FormLayout::DatedGrid)
                @php($meta = collect($config['metaFields'])->map($t)->implode(' : ________   ').' : ________')
                @if ($config['metaFields'] !== [])<p class="font-bold">{{ $meta }}</p>@endif
                @foreach ($config['multiSection'] ? $config['sections'] : [null] as $section)
                    @if ($section)<p class="font-extrabold mt-2">{{ $t($section) }}</p>@endif
                    <table>
                        <thead><tr>
                            <th class="w-16">{{ $t(filled($config['dateLabel']['ar'] ?? null) ? $config['dateLabel'] : FormText::trans('forms.print.day')) }}</th>
                            @foreach ($config['columns'] as $column)<th>{{ $t($column['label']) }}</th>@endforeach
                        </tr></thead>
                        <tbody>
                            @for ($day = 1; $day <= $config['rowCount']; $day++)
                                <tr class="blank"><td class="text-center font-mono">{{ $day }}</td>@foreach ($config['columns'] as $column)<td></td>@endforeach</tr>
                            @endfor
                        </tbody>
                    </table>
                @endforeach
                @break

            @case(FormLayout::MatrixMonth)
                <table class="text-[9.5px]">
                    <thead><tr>
                        <th class="text-start">{{ __('forms.print.item') }}</th>
                        @for ($day = 1; $day <= 31; $day++)<th class="font-mono px-0.5! w-5">{{ $day }}</th>@endfor
                    </tr></thead>
                    <tbody>
                        @foreach ($config['categories'] as $category)
                            <tr><th colspan="32" class="text-start bg-teal-soft!">{{ $t($category['name']) }}</th></tr>
                            @foreach ($category['items'] as $item)
                                <tr class="blank"><td>{{ $t($item) }}</td>@for ($day = 1; $day <= 31; $day++)<td class="px-0!"></td>@endfor</tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
                @break

            @case(FormLayout::AuditSections)
                @if ($config['metaFields'] !== [])
                    <p class="font-bold">{{ $t(filled($config['dateLabel']['ar'] ?? null) ? $config['dateLabel'] : FormText::trans('forms.fields.record_date')) }}: ________ @foreach ($config['metaFields'] as $metaField) · {{ $t($metaField) }}: ________ @endforeach</p>
                @endif
                <table>
                    <thead><tr>
                        <th class="w-8">{{ __('forms.print.no') }}</th><th class="text-start">{{ __('forms.print.item') }}</th>
                        @foreach (['pass', 'fail', 'na'] as $result)<th class="w-20">{{ __('forms.results.'.$result, locale: $locale) }}</th>@endforeach
                        <th class="w-1/4">{{ __('forms.fields.notes', locale: $locale) }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($config['sections'] as $section)
                            <tr><th colspan="6" class="text-start bg-teal-soft!">{{ $t($section['title']) }}</th></tr>
                            @foreach ($section['criteria'] as $criterion)
                                <tr class="blank"><td class="text-center font-mono">{{ $loop->iteration }}</td><td>{{ $t($criterion) }}</td><td></td><td></td><td></td><td></td></tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
                <div class="box"><b>{{ $t($byKey['notes']['label']) }}:</b><div class="h-16"></div></div>
                @break

            @case(FormLayout::ReferenceTable)
                <table>
                    <thead><tr><th class="w-8">{{ __('forms.print.no') }}</th>@foreach ($config['columns'] as $column)<th>{{ $t($column) }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($seedRows as $row)
                            <tr class="blank"><td class="text-center font-mono">{{ $loop->iteration }}</td>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
                        @endforeach
                        @for ($blank = 0; $blank < 3; $blank++)
                            <tr class="blank"><td></td>@foreach ($config['columns'] as $column)<td></td>@endforeach</tr>
                        @endfor
                    </tbody>
                </table>
                @break

            @case(FormLayout::TagCard)
                <div class="grid grid-cols-2 gap-3">
                    @for ($card = 0; $card < 2; $card++)
                        <div class="box space-y-2">
                            <p class="text-center font-extrabold">{{ $form->getTranslation('title', $locale) }}</p>
                            @foreach ($config['fixedFields'] as $fixed)<p><b>{{ $t($fixed) }}:</b> ______________</p>@endforeach
                            <table class="text-[10px]">
                                <thead><tr><th>{{ $t($byKey['date']['label']) }}</th>@foreach ($config['columns'] as $column)<th>{{ $t($column['label']) }}</th>@endforeach</tr></thead>
                                <tbody>
                                    @for ($row = 0; $row < $config['rows']; $row++)
                                        <tr class="blank"><td></td>@foreach ($config['columns'] as $column)<td></td>@endforeach</tr>
                                    @endfor
                                </tbody>
                            </table>
                        </div>
                    @endfor
                </div>
                @break

            @case(FormLayout::SiteMap)
                <div class="box min-h-[120mm] flex items-center justify-center">
                    @if ($mapUrl)
                        <img src="{{ $mapUrl }}" alt="{{ $form->getTranslation('title', $locale) }}" class="max-h-[150mm] max-w-full object-contain">
                    @else
                        <p class="text-ink/50">{{ __('forms.print.no_image') }}</p>
                    @endif
                </div>
                <table>
                    <thead><tr><th colspan="3" class="text-start">{{ __('forms.print.legend') }}</th></tr></thead>
                    <tbody>
                        @foreach ($config['legend'] as $entry)
                            <tr>
                                <td class="w-10 text-center">@include('admin.haccp.forms.partials.legend-shape', ['entry' => $entry])</td>
                                <td>{{ $t($entry['label']) }}</td>
                                <td class="w-40">{{ __('forms.fields.count', locale: $locale) }}: ______</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <table><tr class="blank">
                    <th class="w-1/4">{{ $t($byKey['rev']['label']) }}</th><td></td>
                    <th class="w-1/4">{{ $t($byKey['date']['label']) }}</th><td></td>
                </tr></table>
                @break

            @case(FormLayout::TrendReport)
                <p class="font-bold">{{ $t($byKey['period']['label']) }}: {{ $choices($byKey['period']) }} · {{ $t($byKey['label']['label']) }}: ____________</p>
                <table>
                    <thead><tr>
                        <th class="text-start">{{ $t(FormText::trans('forms.print.item')) }}</th>
                        @foreach ($config['pests'] as $pest)<th>{{ $t($pest) }}</th>@endforeach
                    </tr></thead>
                    <tbody>
                        @foreach ($config['areas'] as $area)
                            <tr class="blank"><th class="text-start">{{ $t($area) }}</th>@foreach ($config['pests'] as $pest)<td></td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="text-[10px] text-ink/60">{{ __('forms.print.chart_note') }}</p>
                @foreach (['eval', 'plan'] as $key)
                    <div class="box"><b>{{ $t($byKey[$key]['label']) }}:</b><div class="h-12"></div></div>
                @endforeach
                @break
        @endswitch

        @if (filled($config['note']['ar'] ?? null))
            <p class="text-[10px] font-bold">⚠ {{ $t($config['note']) }}</p>
        @endif

        {{-- ───── Approval footer ───── --}}
        <table>
            <tr>@foreach (['prepared_by', 'reviewed_by', 'approved_by'] as $role)<th>{{ __('forms.print.'.$role) }}</th>@endforeach</tr>
            <tr class="blank">@foreach (['prepared_by', 'reviewed_by', 'approved_by'] as $role)<td>{{ __('forms.print.name_signature') }}:<br>{{ __('forms.print.date') }}:</td>@endforeach</tr>
        </table>
    </main>
</body>
</html>
