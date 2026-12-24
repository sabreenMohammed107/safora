@php
    use App\Services\Forms\FormText;

    $config = $form->config;
    $dir = config('safora.locales.'.$locale.'.dir');
    $t = fn (array|string|null $text): string => FormText::in($text, $locale);
    $value = function (array $field, mixed $raw) use ($t): string {
        $option = isset($field['options']) && $raw !== null ? collect($field['options'])->firstWhere('value', $raw) : null;

        return $option ? $t($option) : (string) ($raw ?? '');
    };
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $form->code }} — {{ $branch->name }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        .sheet { font-size: 10.5px; color: #111; }
        .sheet table { width: 100%; border-collapse: collapse; }
        .sheet th, .sheet td { border: 1px solid #333; padding: 3px 5px; vertical-align: top; }
        .sheet th { background: #eef0f2; font-weight: 800; }
        .sheet tr.row td { height: 20px; }
        @media print { .no-print { display: none !important; } body { background: #fff !important; } .sheet { box-shadow: none !important; margin: 0 !important; } }
    </style>
</head>
<body class="bg-canvas">
    <div class="no-print sticky top-0 z-10 flex flex-wrap items-center gap-3 bg-ink text-white px-5 py-2.5 text-[13px]">
        <span class="font-bold">{{ $form->code }} · {{ $branch->name }}</span>
        <span class="ms-auto flex items-center gap-1">
            <span class="text-white/60">{{ __('forms.print.language') }}:</span>
            @foreach (config('safora.locales') as $code => $meta)
                <a href="{{ route('portal.prp.forms.print', [$form, 'lang' => $code]) }}" @class(['px-2 py-1 rounded-md font-bold', 'bg-white text-ink' => $code === $locale, 'hover:bg-white/10' => $code !== $locale])>{{ $meta['name'] }}</a>
            @endforeach
        </span>
        <button type="button" onclick="window.print()" class="px-3 py-1.5 rounded-lg bg-brand font-bold"><i class="fa-solid fa-print"></i> {{ __('forms.print.print_button') }}</button>
    </div>

    <main class="sheet bg-white mx-auto my-5 p-6 shadow-sm space-y-3 max-w-[297mm]">
        <table>
            <tr>
                <td rowspan="3" class="w-36 text-center align-middle">
                    @if ($logo = $client->logoDataUri())
                        <img src="{{ $logo }}" alt="{{ $client->company }}" class="mx-auto max-h-16 max-w-32 object-contain">
                    @else
                        <span class="wordmark text-lg" dir="ltr">SAFORA</span>
                    @endif
                </td>
                <td colspan="4" class="text-center text-[15px] font-extrabold align-middle">{{ $form->getTranslation('title', $locale) }}</td>
                <td class="w-44"><b>{{ __('forms.print.code') }}:</b> <span class="font-mono" dir="ltr">{{ $form->code }}</span>@if ($form->eib_code) <span class="font-mono text-[9px]" dir="ltr">· EIB {{ $form->eib_code }}</span>@endif</td>
            </tr>
            <tr>
                <td><b>{{ __('forms.print.facility') }}:</b> {{ $client->company }}</td>
                <td><b>{{ __('forms.print.branch') }}:</b> {{ $branch->name }}</td>
                <td><b>{{ __('forms.print.program') }}:</b> {{ $form->program->code }} — {{ $form->program->getTranslation('name', $locale) }}</td>
                <td><b>{{ __('prp.header_fields.record_owner') }}:</b> {{ $header['record_owner'] ?? '' }}</td>
                <td><b>{{ __('prp.header_fields.version') }}:</b> {{ $header['version'] ?? ($config['version'] ?? '01') }}</td>
            </tr>
            <tr>
                <td><b>{{ __('prp.header_fields.period') }}:</b> {{ $header['period'] ?? '' }}</td>
                <td><b>{{ __('prp.header_fields.review_date') }}:</b> <span dir="ltr">{{ $header['review_date'] ?? '' }}</span></td>
                <td><b>{{ __('prp.header_fields.approval_status') }}:</b> {{ $header['approval_status'] ?? '' }}</td>
                <td colspan="2"><b>{{ __('forms.print.frequency') }}:</b> {{ $form->getTranslation('frequency', $locale) ?: '—' }}</td>
            </tr>
        </table>

        @if (filled($config['purpose']['ar'] ?? null) || filled($config['acceptance']['ar'] ?? null))
            <table>
                @if (filled($config['purpose']['ar'] ?? null))<tr><th class="w-36 text-start">{{ __('forms.print.purpose') }}</th><td>{{ $t($config['purpose']) }}</td></tr>@endif
                @if (filled($config['acceptance']['ar'] ?? null))<tr><th class="w-36 text-start">{{ __('forms.print.acceptance') }}</th><td>{{ $t($config['acceptance']) }}</td></tr>@endif
            </table>
        @endif

        <table>
            <thead><tr>
                <th class="w-8">{{ __('forms.print.no') }}</th>
                @foreach ($fields as $field)<th>{{ $t($field['label']) }}</th>@endforeach
            </tr></thead>
            <tbody>
                @foreach ($records as $record)
                    <tr class="row"><td class="text-center font-mono">{{ $loop->iteration }}</td>
                        @foreach ($fields as $field)<td>{{ $value($field, $record->data[$field['key']] ?? null) }}</td>@endforeach
                    </tr>
                @endforeach
                @for ($blank = $records->count() + 1; $blank <= max($rows, $records->count()); $blank++)
                    <tr class="row"><td class="text-center font-mono text-ink/40">{{ $blank }}</td>@foreach ($fields as $field)<td></td>@endforeach</tr>
                @endfor
            </tbody>
        </table>

        @if (filled($config['note']['ar'] ?? null))
            <p class="text-[10px] font-bold">⚠ {{ $t($config['note']) }}</p>
        @endif

        <table>
            <tr>@foreach (['prepared_by', 'reviewed_by', 'approved_by'] as $role)<th>{{ __('forms.print.'.$role) }}</th>@endforeach</tr>
            <tr class="row">
                @foreach (['prepared_by', 'reviewed_by', 'approved_by'] as $role)
                    <td>{{ __('forms.print.name_signature') }}: {{ $header[$role] ?? '' }}<br>{{ __('forms.print.date') }}: @if ($role === 'approved_by')<span dir="ltr">{{ $header['approval_date'] ?? '' }}</span>@endif</td>
                @endforeach
            </tr>
        </table>
    </main>
</body>
</html>
