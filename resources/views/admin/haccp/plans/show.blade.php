@php
    use App\Services\Haccp\LibrarySchema;

    $dir = config('safora.locales.'.$locale.'.dir');
    $planTables = LibrarySchema::planTables();
    $refTables = LibrarySchema::refTables();
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $template->doc_no }} — {{ $template->getTranslation('name', $locale) }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        .sheet { font-size: 11px; color: #111; }
        .sheet table { width: 100%; border-collapse: collapse; margin-top: 4px; }
        .sheet th, .sheet td { border: 1px solid #333; padding: 3px 5px; vertical-align: top; text-align: start; }
        .sheet th { background: #eef0f2; font-weight: 800; }
        .sheet h2 { font-size: 14px; font-weight: 800; margin-top: 14px; break-after: avoid; }
        @media print { .no-print { display: none !important; } body { background: #fff !important; } .sheet { box-shadow: none !important; margin: 0 !important; } }
    </style>
</head>
<body class="bg-canvas">
    <div class="no-print sticky top-0 z-10 flex flex-wrap items-center gap-3 bg-ink text-white px-5 py-2.5 text-[13px]">
        <span class="font-bold">{{ $template->doc_no }} · {{ $template->getTranslation('name', $locale) }}</span>
        <span class="ms-auto flex items-center gap-1">
            <span class="text-white/60">{{ __('forms.print.language') }}:</span>
            @foreach (config('safora.locales') as $code => $meta)
                <a href="{{ route('admin.haccp.plans.show', [$template, 'lang' => $code]) }}" @class(['px-2 py-1 rounded-md font-bold', 'bg-white text-ink' => $code === $locale, 'hover:bg-white/10' => $code !== $locale])>{{ $meta['name'] }}</a>
            @endforeach
        </span>
        <button type="button" onclick="window.print()" class="px-3 py-1.5 rounded-lg bg-brand font-bold"><i class="fa-solid fa-print"></i> {{ __('forms.print.print_button') }}</button>
    </div>

    <main class="sheet bg-white mx-auto my-5 p-6 shadow-sm max-w-[297mm]">
        @foreach (LibrarySchema::PLAN_SECTIONS as $section => $meta)
            <h2>{{ $loop->iteration }}. {{ __('library.plans.sections.'.$section) }}</h2>
            @switch($section)
                @case('doc')
                    <table>
                        <tr><th class="w-48">{{ __('library.plans.fields.name') }}</th><td>{{ $template->getTranslation('name', $locale) }}</td>
                            <th class="w-40">{{ __('library.plans.fields.doc_no') }}</th><td class="font-mono" dir="ltr">{{ $template->doc_no }}</td></tr>
                        <tr><th>{{ __('library.plans.fields.version') }}</th><td class="font-mono">{{ $template->version }}</td>
                            <th>{{ __('library.plans.fields.issue_date') }}</th><td class="font-mono" dir="ltr">{{ $template->issue_date?->toDateString() }}</td></tr>
                        <tr><th>{{ __('library.plans.fields.scope') }}</th><td colspan="3">{{ $template->getTranslation('scope', $locale) }}</td></tr>
                        <tr><th>{{ __('library.plans.fields.review_cycle') }}</th><td>{{ $template->getTranslation('review_cycle', $locale) }}</td>
                            <th>{{ __('library.plans.fields.doc_status') }}</th><td>{{ $template->getTranslation('doc_status', $locale) }}</td></tr>
                    </table>
                    @break
                @default
                    @php($table = $meta['table'])
                    @if ($meta['source'] === 'template')
                        @include('admin.haccp.library.table-view', ['columns' => $planTables[$table], 'rows' => $template->table($table), 'locale' => $locale, 'score' => $table === 'hazards'])
                    @else
                        @include('admin.haccp.library.table-view', ['columns' => $refTables[$table], 'rows' => $refs[$table] ?? [], 'locale' => $locale])
                    @endif
            @endswitch
        @endforeach
    </main>
</body>
</html>
