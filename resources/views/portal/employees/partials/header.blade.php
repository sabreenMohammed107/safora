{{-- Page header shared by the employees screens: icon, title, intro, open branch and the toolbar. Expects $heading, $intro, $branch; optional $active (toolbar key), $canManage. --}}
<div class="flex flex-wrap items-start justify-between gap-3">
    <div class="flex items-start gap-3">
        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-teal-soft text-teal-deep"><i class="fa-solid fa-id-card text-lg"></i></span>
        <div>
            <h1 class="font-extrabold text-lg">{{ $heading }}</h1>
            <p class="text-[12.5px] text-ink/65 mt-0.5 max-w-2xl">{{ $intro }}</p>
            <p class="text-[11.5px] text-ink/50 mt-1"><i class="fa-solid fa-code-branch"></i> {{ $branch?->name ?? __('employees.all_branches') }}
                @if ($branch === null) · {{ __('employees.read_only') }} @endif
            </p>
        </div>
    </div>
    <div class="flex flex-wrap items-center gap-1.5">
        @foreach ([
            'index' => ['portal.employees.index', 'fa-users', 'back'],
            'certificates' => ['portal.employees.certificates.index', 'fa-id-card', 'certificates'],
            'matrix' => ['portal.employees.matrix', 'fa-table-cells', 'matrix'],
            'courses' => ['portal.employees.courses.index', 'fa-graduation-cap', 'courses'],
        ] as $key => [$target, $icon, $label])
            <a href="{{ route($target) }}" @class(['btn-ghost px-3 py-1.5 text-xs font-bold', 'bg-canvas' => ($active ?? null) === $key])><i class="fa-solid {{ $icon }}"></i> {{ __('employees.actions.'.$label) }}</a>
        @endforeach
        <a href="{{ route('portal.employees.print') }}" target="_blank" class="btn-ghost px-3 py-1.5 text-xs font-bold"><i class="fa-solid fa-print"></i> {{ __('employees.actions.print') }}</a>
        <a href="{{ route('portal.employees.export') }}" class="btn-ghost px-3 py-1.5 text-xs font-bold"><i class="fa-solid fa-file-csv"></i> {{ __('employees.actions.export') }}</a>
        @if ($canManage ?? false)
            <a href="{{ route('portal.employees.session.create') }}" class="btn-dark px-3 py-1.5 text-xs font-bold"><i class="fa-solid fa-chalkboard-user"></i> {{ __('employees.actions.session') }}</a>
            <a href="{{ route('portal.employees.create') }}" class="btn-primary px-3 py-1.5 text-xs font-bold"><i class="fa-solid fa-user-plus"></i> {{ __('employees.actions.add') }}</a>
        @endif
    </div>
</div>
