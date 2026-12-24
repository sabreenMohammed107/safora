{{-- A site table of the portal plan document (team, PRP matrix, verification): SAFORA's rows until the branch
     completes them with its own data. Rows live in plan.refs[$key]; editable in edit mode. Expects $key. --}}
@php
    $columns = \App\Services\Haccp\BranchPlanDocuments::SITE_TABLES[$key];
    $wide = ['qualification', 'responsibilities', 'controls', 'activity', 'criterion', 'onFail'];
    $label = fn (string $column): string => match (true) {
        $key === 'prp' && $column === 'owner' => __('plans.prp.owner'),
        $key === 'prp' && $column === 'record' => __('plans.prp.record'),
        default => __('library.columns.'.$column),
    };
@endphp
<div class="overflow-x-auto rounded-xl border border-black/[0.06]">
    <table class="plan-table">
        <thead><tr>
            <th>#</th>
            @foreach ($columns as $column)<th>{{ $label($column) }}</th>@endforeach
            <th x-show="editMode" x-cloak></th>
        </tr></thead>
        <tbody>
            <template x-for="(row, i) in plan.refs.{{ $key }}" :key="i">
                <tr>
                    <td class="font-mono text-ink/40" x-text="i + 1"></td>
                    @foreach ($columns as $column)
                        <td @class(['min-w-[180px]' => in_array($column, $wide, true), 'font-bold' => $loop->first])>
                            <span x-show="!editMode" x-text="row.{{ $column }} || '—'" @class(['whitespace-pre-line', 'font-mono text-[11px]' => $column === 'record'])></span>
                            @if (in_array($column, $wide, true))
                                <textarea x-show="editMode" x-cloak x-model="row.{{ $column }}" rows="2" maxlength="2000" class="w-full border border-black/10 rounded-md px-1.5 py-1 bg-white outline-none text-[12.5px] resize-y"></textarea>
                            @else
                                <input x-show="editMode" x-cloak x-model="row.{{ $column }}" maxlength="2000" class="w-full min-w-[110px] border border-black/10 rounded-md px-1.5 py-1 bg-white outline-none text-[12.5px]">
                            @endif
                        </td>
                    @endforeach
                    <td x-show="editMode" x-cloak><button type="button" @click="plan.refs.{{ $key }}.splice(i, 1)" class="text-rose/50 hover:text-rose" aria-label="{{ __('common.delete') }}"><i class="fa-solid fa-trash text-xs"></i></button></td>
                </tr>
            </template>
            <tr x-show="!plan.refs.{{ $key }}.length"><td colspan="{{ count($columns) + 2 }}" class="text-center text-ink/40 py-6">—</td></tr>
        </tbody>
    </table>
</div>
<button type="button" x-show="editMode" x-cloak @click="plan.refs.{{ $key }}.push(@js(array_fill_keys($columns, '')))" class="text-xs font-bold text-brand-deep hover:text-ink">
    <i class="fa-solid fa-plus"></i> {{ __('product_plans.document.add_row') }}
</button>
