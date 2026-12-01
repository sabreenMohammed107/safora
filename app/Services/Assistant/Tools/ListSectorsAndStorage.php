<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Admin;
use App\Models\Sector;
use App\Models\StorageType;

/** Sector keys and storage type codes, for a draft's product. */
class ListSectorsAndStorage extends Tool
{
    public function name(): string
    {
        return 'list_sectors_and_storage';
    }

    public function description(): string
    {
        return 'The sectors (keys SEC-01…) and storage types (codes DRY, CHILLED, FROZEN…) a product can have, with names.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => (object) []];
    }

    public function handle(array $input, Admin $admin): array
    {
        return [
            'sectors' => Sector::query()->where('active', true)->orderBy('key')->get()
                ->map(fn (Sector $sector): string => $sector->key.' '.$this->text($sector->getTranslations('name')))->all(),
            'storage_types' => StorageType::query()->orderBy('sort_order')->orderBy('code')->get()
                ->map(fn (StorageType $type): string => $type->code.' '.$this->text($type->getTranslations('name')))->all(),
        ];
    }
}
