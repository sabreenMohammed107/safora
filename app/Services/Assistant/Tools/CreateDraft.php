<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Admin;
use App\Services\Haccp\Drafts\PlanDraftBuilder;
use App\Services\Haccp\Drafts\PlanDrafts;

/**
 * Starts a draft plan for a new product, optionally built on a library product (its stages, hazards, S×L,
 * classes and limits copied with their codes), and compares it with the library at once.
 */
class CreateDraft extends Tool
{
    use DescribesDrafts;

    public function __construct(private PlanDrafts $drafts) {}

    public function name(): string
    {
        return 'create_draft';
    }

    public function description(): string
    {
        return 'Create a DRAFT HACCP plan (DRF-xxxx) for a new product. It never touches the library: the admin reviews '
            .'it and creates the product on the draft page. With base_product, every stage, hazard, S×L, class and '
            .'limit of that library product is copied with its code. The draft is then compared with similar products '
            .'and what they have and it lacks is added as suggestions. Returns the draft with the keys edit_draft takes.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name_ar' => ['type' => 'string', 'description' => 'Product name in Arabic.'],
                'name_en' => ['type' => 'string'],
                'sector' => ['type' => 'string', 'description' => 'Sector key, e.g. SEC-05.'],
                'storage' => ['type' => 'string', 'description' => 'Storage type code, e.g. FROZEN.'],
                'batch_code' => ['type' => 'string', 'description' => '2-8 Latin letters/digits, only if the admin gave one.'],
                'base_product' => ['type' => 'string', 'description' => 'Library product code to copy the plan from, e.g. PRD-0118.'],
            ],
            'required' => ['name_ar'],
        ];
    }

    public function handle(array $input, Admin $admin): array
    {
        $name = $this->str($input, 'name_ar');

        if ($name === null) {
            return ['error' => 'Give the product name in Arabic.'];
        }

        $base = $this->str($input, 'base_product', 16);
        $builder = new PlanDraftBuilder(PlanDraftBuilder::emptyData(
            array_filter(['ar' => $name, 'en' => $this->str($input, 'name_en')]),
            PlanDraftBuilder::origin('admin', 'chat'),
        ));
        $builder->setProduct([
            'sector' => $this->str($input, 'sector', 16),
            'storage' => $this->str($input, 'storage', 32),
            'batch_code' => $this->str($input, 'batch_code', 8),
        ]);

        if ($base !== null) {
            $builder->copyStagesFrom(strtoupper($base));
        }

        $draft = $this->drafts->create($builder->data(), $admin, $this->conversation);
        $gaps = $this->drafts->findGaps($draft, $base !== null ? strtoupper($base) : null);
        $draft->refresh();

        return [
            'draft' => $this->describe($draft),
            'suggestions_added' => $gaps['added'],
            'compared_with' => $gaps['compared'],
            '_ui' => $this->card($draft),
        ];
    }
}
