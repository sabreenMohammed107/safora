<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Enums\AdminPermission;
use App\Services\ProductRequestService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * An admin's decision on a product request: approving may correct the name, add the English name,
 * move it to another sector and choose whether the product is private to the client or catalog-wide;
 * rejecting needs a reason the client will read.
 */
class ProductRequestDecisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->can(AdminPermission::ClientsApprove->value) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->routeIs('admin.requests.reject')) {
            return ['note' => ['required', 'string', 'max:500']];
        }

        return [
            'name_ar' => ['required', 'string', 'max:120'],
            'name_en' => ['nullable', 'string', 'max:120'],
            'sector_id' => ['required', 'integer', Rule::exists('sectors', 'id')->where('active', true)],
            'scope' => ['required', Rule::in([ProductRequestService::SCOPE_PRIVATE, ProductRequestService::SCOPE_CATALOG])],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name_ar' => __('requests.fields.name_ar'),
            'name_en' => __('requests.fields.name_en'),
            'sector_id' => __('requests.fields.sector'),
            'scope' => __('requests.fields.scope'),
            'note' => __('requests.fields.note'),
        ];
    }
}
