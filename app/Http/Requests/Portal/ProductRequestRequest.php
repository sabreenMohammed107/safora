<?php

declare(strict_types=1);

namespace App\Http\Requests\Portal;

use App\Enums\ClientPermission;
use App\Models\Client;
use App\Models\ClientRequest;
use App\Models\ClientUser;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A branch's request for a product missing from the catalog. The sector must be one the company is
 * allowed; a name already in that sector (catalog or the company's own) or already requested and
 * pending is refused, so the user picks it from the list instead.
 */
class ProductRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('client')?->can(ClientPermission::ProductRequestsCreate->value) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'sector_id' => ['required', 'integer', Rule::in($this->client()->allowedSectors()->pluck('id')->all())],
            'description' => ['required', 'string', 'max:1000'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $name = mb_strtolower(trim($this->string('name')->value()));

            $inCatalog = Product::query()->visibleTo($this->client())->where('sector_id', $this->integer('sector_id'))->get()
                ->contains(fn (Product $product): bool => collect($product->getTranslations('name'))->contains(fn (string $existing): bool => mb_strtolower(trim($existing)) === $name));

            if ($inCatalog) {
                $validator->errors()->add('name', __('requests.validation.in_catalog'));

                return;
            }

            $alreadyRequested = ClientRequest::query()->products()->pending()->where('client_id', $this->client()->id)->get()
                ->contains(fn (ClientRequest $request): bool => mb_strtolower(trim($request->payload['name'])) === $name);

            if ($alreadyRequested) {
                $validator->errors()->add('name', __('requests.validation.pending'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('requests.fields.name'),
            'sector_id' => __('requests.fields.sector'),
            'description' => __('requests.fields.description'),
            'reason' => __('requests.fields.reason'),
        ];
    }

    /**
     * @return array{name: string, sector_id: int, description: string, reason: string}
     */
    public function payload(): array
    {
        return [
            'name' => trim($this->string('name')->value()),
            'sector_id' => $this->integer('sector_id'),
            'description' => trim($this->string('description')->value()),
            'reason' => trim($this->string('reason')->value()),
        ];
    }

    private function client(): Client
    {
        /** @var ClientUser $user */
        $user = $this->user('client');

        return $user->client;
    }
}
