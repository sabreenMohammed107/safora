{{-- The system-wide audit trail (read-only): sign-ins, registrations and every insert / update / delete. --}}
@php
    $eventStyles = [
        'login' => 'bg-teal-soft text-teal-deep',
        'logout' => 'bg-canvas text-ink/65',
        'login_failed' => 'bg-rose-soft text-rose-deep',
        'impersonated' => 'bg-amber-soft text-amber-deep',
        'password_viewed' => 'bg-amber-soft text-amber-deep',
        'registered' => 'bg-brand-soft text-brand-deep',
        'created' => 'bg-emerald-soft text-emerald-deep',
        'updated' => 'bg-amber-soft text-amber-deep',
        'deleted' => 'bg-rose-soft text-rose-deep',
        'restored' => 'bg-teal-soft text-teal-deep',
    ];
    $formatValue = fn (mixed $value): string => match (true) {
        $value === null => '—',
        is_bool($value) => $value ? 'true' : 'false',
        is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE),
        default => (string) $value,
    };
@endphp

<x-layouts.admin :title="__('audit.title')" eyebrow="AUDIT TRAIL" :heading="__('audit.heading')" :intro="__('audit.intro')">
    <x-slot:breadcrumbs>
        <a href="{{ route('admin.dashboard') }}" class="hover:text-ink">{{ __('admin.nav.dashboard') }}</a>
        <span class="text-ink/30">/</span>
        <span class="font-bold text-ink">{{ __('audit.title') }}</span>
    </x-slot:breadcrumbs>

    <section class="card">
        <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="p-3 border-b border-black/5 flex flex-wrap items-end gap-2">
            <label class="flex items-center gap-2 rounded-lg bg-canvas border border-black/5 px-3 py-2 w-full sm:w-64">
                <i class="fa-solid fa-magnifying-glass text-ink/50 text-xs"></i>
                <input name="q" value="{{ $search }}" placeholder="{{ __('audit.search') }}" class="bg-transparent outline-none text-sm w-full placeholder:text-ink/40">
            </label>
            <select name="event" class="rounded-lg bg-canvas border border-black/5 px-3 py-2 text-sm font-semibold text-ink/80 outline-none" aria-label="{{ __('audit.columns.event') }}">
                <option value="">{{ __('audit.all_events') }}</option>
                @foreach (\App\Models\AuditLog::EVENTS as $option)
                    <option value="{{ $option }}" @selected($event === $option)>{{ __('audit.events.'.$option) }}</option>
                @endforeach
            </select>
            <select name="area" class="rounded-lg bg-canvas border border-black/5 px-3 py-2 text-sm font-semibold text-ink/80 outline-none" aria-label="{{ __('audit.columns.area') }}">
                <option value="">{{ __('audit.all_areas') }}</option>
                @foreach (['admin', 'agent', 'portal', 'public'] as $option)
                    <option value="{{ $option }}" @selected($area === $option)>{{ __('audit.areas.'.$option) }}</option>
                @endforeach
            </select>
            <input name="client" value="{{ $clientCode }}" placeholder="CL-1001" dir="ltr" aria-label="{{ __('audit.client_code') }}"
                   class="rounded-lg bg-canvas border border-black/5 px-3 py-2 text-sm font-mono w-28 outline-none">
            <label class="flex items-center gap-1.5 text-[12px] font-bold text-ink/65">
                {{ __('audit.from') }}
                <input type="date" name="from" value="{{ $from }}" class="rounded-lg bg-canvas border border-black/5 px-2 py-1.5 text-sm font-mono outline-none">
            </label>
            <label class="flex items-center gap-1.5 text-[12px] font-bold text-ink/65">
                {{ __('audit.to') }}
                <input type="date" name="to" value="{{ $to }}" class="rounded-lg bg-canvas border border-black/5 px-2 py-1.5 text-sm font-mono outline-none">
            </label>
            <button type="submit" class="btn-dark">{{ __('common.search') }}</button>
            @if ($search !== '' || $event || $area || $clientCode !== '' || $from || $to)
                <a href="{{ route('admin.audit-logs.index') }}" class="btn-ghost">{{ __('audit.clear') }}</a>
            @endif
            <span class="ms-auto text-[12px] text-ink/55 font-bold"><i class="fa-solid fa-lock text-[10px]"></i> {{ __('audit.read_only') }}</span>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-[13px] min-w-[900px]">
                <thead>
                    <tr class="text-[11px] font-extrabold text-ink/65 bg-canvas/60">
                        <th class="px-4 py-2.5 text-start">{{ __('audit.columns.time') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('audit.columns.actor') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('audit.columns.event') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('audit.columns.subject') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('audit.columns.client') }}</th>
                        <th class="px-4 py-2.5 text-start">{{ __('audit.columns.ip') }}</th>
                        <th class="px-4 py-2.5 text-end"></th>
                    </tr>
                </thead>
                @forelse ($logs as $log)
                    @php($details = $log->details ?? [])
                    <tbody x-data="{ open: false }" class="border-t border-black/5">
                        <tr class="hover:bg-canvas/50 align-top">
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                <span class="font-mono text-[12px]" dir="ltr">{{ $log->created_at->format('Y-m-d H:i:s') }}</span>
                                <span class="block text-[11px] text-ink/50">{{ $log->created_at->diffForHumans() }}</span>
                            </td>
                            <td class="px-4 py-2.5">
                                <span class="font-bold">{{ $log->actor_name ?? __('audit.system') }}</span>
                                @if ($log->area)
                                    <span class="pill bg-canvas text-ink/60 ms-1">{{ __('audit.areas.'.$log->area) }}</span>
                                @endif
                                @if ($log->area === 'portal' && $log->actor_type === (new \App\Models\Admin)->getMorphClass())
                                    <span class="block text-[11px] text-brand-deep font-bold"><i class="fa-solid fa-user-shield text-[10px]"></i> {{ __('audit.as_admin') }}</span>
                                @endif
                                @if ($log->impersonator_name)
                                    <span class="block text-[11px] text-amber-deep font-bold"><i class="fa-solid fa-user-secret text-[10px]"></i> {{ __('audit.via', ['name' => $log->impersonator_name]) }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 whitespace-nowrap">
                                <span class="pill {{ $eventStyles[$log->event] ?? 'bg-canvas text-ink/65' }}">{{ __('audit.events.'.$log->event) }}</span>
                            </td>
                            <td class="px-4 py-2.5">
                                @if ($log->subject_type)
                                    <span class="text-[11px] font-bold text-ink/55">{{ $log->subjectName() }}</span>
                                    <span class="block font-semibold break-all">{{ $log->subject_label }}</span>
                                @else
                                    <span class="text-ink/40">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-[12px]">
                                @if ($log->client)
                                    @can('clients.view')
                                        <a href="{{ route('admin.clients.show', $log->client) }}" class="font-bold hover:text-teal-deep">{{ $log->client->company }}</a>
                                    @else
                                        <span class="font-bold">{{ $log->client->company }}</span>
                                    @endcan
                                    <span class="block font-mono text-[11px] text-ink/55">{{ $log->client->code }}</span>
                                @else
                                    <span class="text-ink/40">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 font-mono text-[12px] text-ink/65" dir="ltr">{{ $log->ip_address ?? '—' }}</td>
                            <td class="px-4 py-2.5 text-end">
                                <button type="button" @click="open = ! open" class="btn-ghost" :aria-expanded="open.toString()">
                                    <i class="fa-solid fa-chevron-down text-[10px] transition" :class="open && 'rotate-180'"></i> {{ __('audit.details') }}
                                </button>
                            </td>
                        </tr>
                        <tr x-show="open" x-cloak class="bg-canvas/40">
                            <td colspan="7" class="px-4 py-3">
                                @if (isset($details['old']) || isset($details['new']))
                                    @php($keys = array_unique([...array_keys($details['old'] ?? []), ...array_keys($details['new'] ?? [])]))
                                    <table class="w-full text-[12px] rounded-lg overflow-hidden bg-white border border-black/5">
                                        <thead>
                                            <tr class="text-[10.5px] font-extrabold text-ink/55 bg-canvas/60">
                                                <th class="px-3 py-1.5 text-start w-48">{{ __('audit.field') }}</th>
                                                @isset($details['old'])<th class="px-3 py-1.5 text-start">{{ __('audit.old_value') }}</th>@endisset
                                                @isset($details['new'])<th class="px-3 py-1.5 text-start">{{ __('audit.new_value') }}</th>@endisset
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($keys as $key)
                                                <tr class="border-t border-black/5 align-top">
                                                    <td class="px-3 py-1.5 font-mono text-ink/65">{{ $key }}</td>
                                                    @isset($details['old'])<td class="px-3 py-1.5 break-all text-rose-deep">{{ $formatValue($details['old'][$key] ?? null) }}</td>@endisset
                                                    @isset($details['new'])<td class="px-3 py-1.5 break-all text-emerald-deep">{{ $formatValue($details['new'][$key] ?? null) }}</td>@endisset
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @elseif ($details !== [])
                                    <dl class="grid sm:grid-cols-2 gap-2 text-[12px]">
                                        @foreach ($details as $key => $value)
                                            <div><dt class="font-mono text-ink/55">{{ $key }}</dt><dd class="font-semibold break-all" dir="auto">{{ $formatValue($value) }}</dd></div>
                                        @endforeach
                                    </dl>
                                @endif
                                <dl class="mt-2 grid sm:grid-cols-2 gap-x-6 gap-y-1 text-[11.5px] text-ink/60">
                                    <div><dt class="inline font-bold">{{ __('audit.request') }}:</dt> <dd class="inline font-mono break-all" dir="ltr">{{ $log->method }} {{ $log->url }}</dd></div>
                                    <div><dt class="inline font-bold">{{ __('audit.browser') }}:</dt> <dd class="inline font-mono break-all" dir="ltr">{{ $log->user_agent ?? '—' }}</dd></div>
                                </dl>
                            </td>
                        </tr>
                    </tbody>
                @empty
                    <tbody>
                        <tr>
                            <td colspan="7" class="px-4 py-12 text-center text-sm text-ink/55">
                                <i class="fa-solid fa-clock-rotate-left text-2xl text-ink/25 block mb-2"></i>{{ __('audit.empty') }}
                            </td>
                        </tr>
                    </tbody>
                @endforelse
            </table>
        </div>

        @if ($logs->hasPages())
            <div class="px-4 py-3 border-t border-black/5">{{ $logs->links() }}</div>
        @endif
    </section>
</x-layouts.admin>
