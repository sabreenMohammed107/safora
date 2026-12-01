<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Admin;

/** A draft plan with its keys, origins, suggestions and what is still missing. */
class GetDraft extends Tool
{
    use DescribesDrafts;

    public function name(): string
    {
        return 'get_draft';
    }

    public function description(): string
    {
        return 'Read a draft (DRF-xxxx): product, stages, hazards and limits with their keys, status (accepted / '
            .'suggested / rejected) and origin (excel row, similar product code, admin, assistant), what the workbook '
            .'reader noticed, and the issues still open.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'draft' => ['type' => 'string', 'description' => 'Draft code, e.g. DRF-0003.'],
            ],
            'required' => ['draft'],
        ];
    }

    public function handle(array $input, Admin $admin): array
    {
        $draft = $this->draft($this->str($input, 'draft', 16));

        return ['draft' => $this->describe($draft), '_ui' => $this->card($draft)];
    }
}
