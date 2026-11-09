<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Enums\HaccpTeamRole;
use App\Models\ClientUser;
use App\Models\HaccpTeamMember;
use App\Services\PortalSession;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A member of the open branch's HACCP team. A linked account must belong to the company and appear
 * once per branch; the name may then be left empty (the account's name is used). One leader per
 * branch; the backup must be another member of the same branch.
 */
class HaccpTeamMemberRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request (route middleware: can:records.create / records.edit).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var ClientUser $user */
        $user = $this->user('client');
        $branchId = app(PortalSession::class)->currentBranch()?->id;
        $current = $this->route('haccpTeamMember');
        $currentId = $current instanceof HaccpTeamMember ? $current->id : null;

        return [
            'client_user_id' => [
                'nullable', 'integer',
                Rule::exists('client_users', 'id')->where('client_id', $user->client_id),
                Rule::unique('haccp_team_members', 'client_user_id')->where('branch_id', $branchId)->ignore($currentId),
            ],
            'name' => ['required_without:client_user_id', 'nullable', 'string', 'max:120'],
            'role' => ['required', Rule::enum(HaccpTeamRole::class)],
            'job_title' => ['nullable', 'string', 'max:120'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'responsibilities' => ['nullable', 'string', 'max:2000'],
            'backup_member_id' => [
                'nullable', 'integer',
                Rule::exists('haccp_team_members', 'id')->where('branch_id', $branchId),
                ...($currentId ? [Rule::notIn([$currentId])] : []),
            ],
            'evidence' => ['nullable', 'string', 'max:255'],
            'appointed_on' => ['nullable', 'date'],
            'training_expires_on' => ['nullable', 'date'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->input('role') !== HaccpTeamRole::Leader->value) {
                return;
            }

            $current = $this->route('haccpTeamMember');

            $otherLeader = HaccpTeamMember::query()
                ->where('branch_id', app(PortalSession::class)->currentBranch()?->id)
                ->where('role', HaccpTeamRole::Leader)
                ->when($current instanceof HaccpTeamMember, fn ($query) => $query->whereKeyNot($current->id))
                ->first();

            if ($otherLeader) {
                $validator->errors()->add('role', __('team.validation.one_leader', ['name' => $otherLeader->name]));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'client_user_id' => __('team.fields.account'),
            'name' => __('team.fields.name'),
            'role' => __('team.fields.role'),
            'backup_member_id' => __('team.fields.backup'),
            'training_expires_on' => __('team.fields.training_expires_on'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function memberData(): array
    {
        $text = fn (string $key): ?string => $this->filled($key) ? trim($this->string($key)->value()) : null;
        $account = $this->filled('client_user_id') ? ClientUser::query()->find($this->integer('client_user_id')) : null;

        return [
            'client_user_id' => $account?->id,
            'name' => $text('name') ?? $account?->name,
            'role' => $this->enum('role', HaccpTeamRole::class),
            'job_title' => $text('job_title'),
            'qualification' => $text('qualification'),
            'responsibilities' => $text('responsibilities'),
            'backup_member_id' => $this->filled('backup_member_id') ? $this->integer('backup_member_id') : null,
            'evidence' => $text('evidence'),
            'appointed_on' => $text('appointed_on'),
            'training_expires_on' => $text('training_expires_on'),
        ];
    }
}
