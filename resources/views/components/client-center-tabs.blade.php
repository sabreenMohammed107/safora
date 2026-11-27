{{--
    The client center's view switch (11_ClientCenter.html): clients · requests · sector categories · plans & prices.
    Each tab shows only to staff who may open it. Usage: <x-client-center-tabs active="clients" /> in the page's actions slot.
--}}
@props(['active'])

@php
    use App\Models\Client;
    use App\Models\ClientRequest;
    use App\Models\Plan;
    use App\Models\SectorCategory;

    $tabs = array_filter([
        'clients' => auth('admin')->user()?->can('clients.view')
            ? ['route' => 'admin.clients.index', 'icon' => 'fa-address-book', 'count' => fn (): int => Client::query()->count()] : null,
        'requests' => auth('admin')->user()?->can('clients.approve')
            ? ['route' => 'admin.requests.index', 'icon' => 'fa-inbox', 'count' => fn (): int => ClientRequest::query()->products()->pending()->count()] : null,
        'categories' => auth('admin')->user()?->can('categories.manage')
            ? ['route' => 'admin.categories.index', 'icon' => 'fa-tags', 'count' => fn (): int => SectorCategory::query()->count()] : null,
        'plans' => auth('admin')->user()?->can('plans.manage')
            ? ['route' => 'admin.plans.index', 'icon' => 'fa-layer-group', 'count' => fn (): int => Plan::query()->count()] : null,
    ]);
@endphp

<nav class="inline-flex flex-wrap p-1 rounded-xl bg-white border border-black/5 shadow-card" aria-label="{{ __('admin.client_center.tabs_label') }}">
    @foreach ($tabs as $key => $tab)
        @php($current = $key === $active)
        <a href="{{ route($tab['route']) }}" @if ($current) aria-current="page" @endif
           @class(['flex items-center gap-2 px-4 py-2 rounded-lg text-xs font-bold transition', 'bg-ink text-white' => $current, 'text-ink/70 hover:bg-canvas' => ! $current])>
            <i @class(['fa-solid', $tab['icon'], 'text-brand' => $current, 'text-ink/50' => ! $current])></i>
            {{ __('admin.client_center.tabs.'.$key) }}
            <span @class(['font-mono text-[10px]', 'text-white/55' => $current, 'text-ink/50' => ! $current])>{{ $tab['count']() }}</span>
        </a>
    @endforeach
</nav>
