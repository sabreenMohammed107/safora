@php
    use App\Enums\HaccpTeamRole;

    $editing = $member->exists;
    $date = fn (string $key) => old($key, $member->{$key}?->toDateString());
@endphp

<x-layouts.portal :title="$editing ? $member->name : __('team.new')">
    <div>
        <a href="{{ route('portal.haccp-team.index') }}" class="text-[12px] font-bold text-teal-deep hover:underline"><i class="fa-solid fa-arrow-right ltr:rotate-180 text-[10px]"></i> {{ __('team.title') }}</a>
        <h1 class="text-2xl font-extrabold mt-1">{{ $editing ? $member->name : __('team.new') }}</h1>
        <p class="text-[12.5px] text-ink/60 mt-1">{{ $branch->name }}</p>
    </div>

    <form method="POST" action="{{ $editing ? route('portal.haccp-team.update', $member) : route('portal.haccp-team.store') }}" class="card p-5 max-w-3xl grid sm:grid-cols-2 gap-4">
        @csrf
        @if ($editing) @method('PUT') @endif

        <label class="block">
            <span class="lbl">{{ __('team.fields.account') }}</span>
            <select name="client_user_id" class="fld">
                <option value="">{{ __('team.not_linked') }}</option>
                @foreach ($accounts as $account)<option value="{{ $account->id }}" @selected((string) old('client_user_id', $member->client_user_id) === (string) $account->id)>{{ $account->name }} — {{ $account->email }}</option>@endforeach
            </select>
            @error('client_user_id')<p class="fld-error">{{ $message }}</p>@enderror
        </label>
        <label class="block">
            <span class="lbl">{{ __('team.fields.name') }}</span>
            <input name="name" value="{{ old('name', $member->name) }}" maxlength="120" class="fld">
            <span class="text-[11px] text-ink/50">{{ __('team.use_account_name') }}</span>
            @error('name')<p class="fld-error">{{ $message }}</p>@enderror
        </label>
        <label class="block">
            <span class="lbl">{{ __('team.fields.role') }} *</span>
            <select name="role" class="fld">
                @foreach (HaccpTeamRole::cases() as $role)<option value="{{ $role->value }}" @selected(old('role', $member->role?->value) === $role->value)>{{ $role->label() }}</option>@endforeach
            </select>
            @error('role')<p class="fld-error">{{ $message }}</p>@enderror
        </label>
        <label class="block">
            <span class="lbl">{{ __('team.fields.job_title') }}</span>
            <input name="job_title" value="{{ old('job_title', $member->job_title) }}" maxlength="120" class="fld">
        </label>
        <label class="block sm:col-span-2">
            <span class="lbl">{{ __('team.fields.qualification') }}</span>
            <input name="qualification" value="{{ old('qualification', $member->qualification) }}" maxlength="255" class="fld">
        </label>
        <label class="block sm:col-span-2">
            <span class="lbl">{{ __('team.fields.responsibilities') }}</span>
            <textarea name="responsibilities" rows="2" maxlength="2000" class="fld">{{ old('responsibilities', $member->responsibilities) }}</textarea>
        </label>
        <label class="block">
            <span class="lbl">{{ __('team.fields.backup') }}</span>
            <select name="backup_member_id" class="fld">
                <option value="">—</option>
                @foreach ($backups as $backup)<option value="{{ $backup->id }}" @selected((string) old('backup_member_id', $member->backup_member_id) === (string) $backup->id)>{{ $backup->name }} · {{ $backup->role->label() }}</option>@endforeach
            </select>
            @error('backup_member_id')<p class="fld-error">{{ $message }}</p>@enderror
        </label>
        <label class="block">
            <span class="lbl">{{ __('team.fields.evidence') }}</span>
            <input name="evidence" value="{{ old('evidence', $member->evidence) }}" maxlength="255" class="fld">
        </label>
        <label class="block">
            <span class="lbl">{{ __('team.fields.appointed_on') }}</span>
            <input type="date" name="appointed_on" value="{{ $date('appointed_on') }}" class="fld" dir="ltr">
            @error('appointed_on')<p class="fld-error">{{ $message }}</p>@enderror
        </label>
        <label class="block">
            <span class="lbl">{{ __('team.fields.training_expires_on') }}</span>
            <input type="date" name="training_expires_on" value="{{ $date('training_expires_on') }}" class="fld" dir="ltr">
            @error('training_expires_on')<p class="fld-error">{{ $message }}</p>@enderror
        </label>

        <div class="sm:col-span-2 flex justify-end gap-2 pt-2 border-t border-black/5">
            <a href="{{ route('portal.haccp-team.index') }}" class="btn-ghost">{{ __('common.cancel') }}</a>
            <button type="submit" class="btn-primary"><i class="fa-solid fa-floppy-disk"></i> {{ __('common.save') }}</button>
        </div>
    </form>

    @if ($editing)
        @can('records.delete')
            <form method="POST" action="{{ route('portal.haccp-team.destroy', $member) }}" class="max-w-3xl flex justify-end" onsubmit="return confirm(@js(__('team.delete_confirm', ['name' => $member->name])))">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn-ghost text-rose-deep!"><i class="fa-regular fa-trash-can"></i> {{ __('common.delete') }}</button>
            </form>
        @endcan
    @endif
</x-layouts.portal>
