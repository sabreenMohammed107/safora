<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\AdminRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create or update a staff role. Staff may only grant permissions they hold themselves.
 */
class AdminRoleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request (checked by the controller's policy call).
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
        /** @var AdminRole|null $role */
        $role = $this->route('role');

        return [
            'name' => ['required', 'string', 'max:60', Rule::unique('admin_roles', 'name')->ignore($role)],
            'name_en' => ['nullable', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:255'],
            'description_en' => ['nullable', 'string', 'max:255'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(array_map(fn (AdminPermission $permission): string => $permission->value, self::grantableBy($this->user('admin'))))],
        ];
    }

    /**
     * @return array{name: string, name_en: ?string, description: ?string, description_en: ?string, permissions: list<AdminPermission>}
     */
    public function roleData(): array
    {
        return [
            'name' => $this->string('name')->trim()->value(),
            'name_en' => $this->filled('name_en') ? $this->string('name_en')->trim()->value() : null,
            'description' => $this->filled('description') ? $this->string('description')->trim()->value() : null,
            'description_en' => $this->filled('description_en') ? $this->string('description_en')->trim()->value() : null,
            'permissions' => array_map(AdminPermission::from(...), array_values(array_unique($this->input('permissions', [])))),
        ];
    }

    /**
     * @return list<AdminPermission>
     */
    public static function grantableBy(Admin $actor): array
    {
        return array_values(array_filter(AdminPermission::cases(), $actor->hasPermission(...)));
    }
}
