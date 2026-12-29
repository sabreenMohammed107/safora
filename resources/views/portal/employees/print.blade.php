@php
    $locale = app()->getLocale();
    $dir = config('safora.locales.'.$locale.'.dir');
    $logo = $client->logoDataUri();
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $dir }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ __('employees.print.title') }} — {{ $branch?->name ?? $client->name }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        .sheet { font-size: 10.5px; color: #111; }
        .sheet table { width: 100%; border-collapse: collapse; }
        .sheet th, .sheet td { border: 1px solid #333; padding: 3px 5px; vertical-align: top; }
        .sheet th { background: #eef0f2; font-weight: 800; }
        @media print { .no-print { display: none !important; } body { background: #fff !important; } .sheet { box-shadow: none !important; margin: 0 !important; } }
    </style>
</head>
<body class="bg-canvas">
    <div class="no-print sticky top-0 z-10 flex items-center gap-3 bg-ink text-white px-5 py-2.5 text-[13px]">
        <span class="font-bold">{{ __('employees.print.title') }}</span>
        <button type="button" onclick="window.print()" class="ms-auto px-3 py-1.5 rounded-lg bg-brand font-bold"><i class="fa-solid fa-print"></i> {{ __('employees.print.print_button') }}</button>
    </div>

    <div class="sheet bg-white shadow-card mx-auto my-5 max-w-[1100px] p-6">
        <header class="flex items-center justify-between gap-4 border-b-2 border-ink pb-3">
            <div>
                <h1 class="text-[16px] font-extrabold">{{ __('employees.print.title') }}</h1>
                <p class="mt-1">{{ $client->name }} · {{ $branch?->name ?? __('employees.all_branches') }} · {{ __('employees.print.printed') }}: <span dir="ltr">{{ today()->toDateString() }}</span></p>
            </div>
            @if ($logo)
                <img src="{{ $logo }}" alt="{{ $client->name }}" class="max-h-14 max-w-[160px] object-contain">
            @else
                <span class="text-[18px] font-extrabold tracking-wide">SAFORA</span>
            @endif
        </header>

        <table class="mt-4">
            <thead>
                <tr>
                    <th>#</th>
                    <th>{{ __('employees.fields.code') }}</th>
                    <th>{{ __('employees.fields.name') }}</th>
                    @if ($branch === null)<th>{{ __('employees.fields.branch') }}</th>@endif
                    <th>{{ __('employees.fields.job_title') }}</th>
                    <th>{{ __('employees.fields.handles_food') }}</th>
                    <th>{{ __('employees.fields.certificate_number') }}</th>
                    <th>{{ __('employees.fields.expires_on') }}</th>
                    <th>{{ __('employees.columns.certificate') }}</th>
                    <th>{{ __('employees.columns.training') }}</th>
                    <th>{{ __('employees.print.missing_courses') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $index => $row)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td dir="ltr">{{ $row->employee->code }}</td>
                        <td>{{ $row->employee->name }}@if ($row->employee->is_food_safety_officer) ★@endif</td>
                        @if ($branch === null)<td>{{ $row->employee->branch->name }}</td>@endif
                        <td>{{ collect([$row->employee->job_title, $row->employee->category->label()])->filter()->join(' · ') }}</td>
                        <td>{{ $row->employee->handles_food ? __('employees.yes') : __('employees.no') }}</td>
                        <td dir="ltr">{{ $row->certificate?->number ?? '—' }}</td>
                        <td dir="ltr">{{ $row->certificate?->expires_on->toDateString() ?? '—' }}</td>
                        <td>{{ $row->certificateStanding->label() }}</td>
                        <td>{{ $row->heldCount() }} / {{ $row->requiredCount() }}</td>
                        <td>{{ collect($row->courses)->filter(fn ($course) => $course['required'] && $course['standing']->isProblem())->map(fn ($course) => $course['course']->name)->join('، ') ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="text-center">{{ __('employees.empty.list') }}</td></tr>
                @endforelse
            </tbody>
        </table>

        <footer class="mt-8 grid grid-cols-2 gap-8">
            <p>{{ __('employees.print.officer') }}: <strong>{{ $officers->join('، ') ?: '................................' }}</strong></p>
            <p>{{ __('employees.print.signature') }}: ................................</p>
        </footer>
    </div>
</body>
</html>
