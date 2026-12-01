<?php

declare(strict_types=1);

namespace App\Services\Assistant\Tools;

use App\Models\Admin;
use App\Services\Haccp\Drafts\DraftException;
use App\Services\Haccp\Drafts\PlanDraftBuilder;
use App\Services\Haccp\Drafts\PlanDrafts;

/**
 * Changes a draft plan through PlanDraftBuilder, which keeps the draft rules. There is no operation that takes a
 * limit value: limits are only copied from the library by code.
 */
class EditDraft extends Tool
{
    use DescribesDrafts;

    private const array OPERATIONS = ['set_product', 'copy_stages', 'add_stage', 'rename_stage', 'move_stage', 'remove', 'add_hazard', 'set_hazard', 'copy_limit'];

    public function __construct(private PlanDrafts $drafts) {}

    public function name(): string
    {
        return 'edit_draft';
    }

    public function description(): string
    {
        return 'Change a draft (DRF-xxxx) with a list of operations, applied in order; if one fails nothing is saved. '
            .'Keys (k12) come from get_draft / create_draft. admin_asked=true only for what the admin explicitly asked; '
            .'otherwise the change is your suggestion: give a short reason, and it waits for the admin to accept it. '
            .'Operations: set_product {name_ar, name_en, sector, storage, batch_code, activity, recall_example}; '
            .'copy_stages {product_code, stage_codes?, after?}; add_stage {name_ar, name_en?, after? (key or "start"), '
            .'conditional?}; rename_stage {key, name_ar, name_en?}; move_stage {key, after}; remove {key}; '
            .'add_hazard {stage, hazard_code (LH-xx) or new_hazard_name_ar + new_hazard_group, severity?, likelihood?, '
            .'plan_class?, control_measure?}; set_hazard {key, severity?, likelihood?, plan_class?, control_measure?}; '
            .'copy_limit {hazard, limit_code} (copies an existing library limit; you can never write limit values).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'draft' => ['type' => 'string', 'description' => 'Draft code, e.g. DRF-0003.'],
                'operations' => [
                    'type' => 'array',
                    'minItems' => 1,
                    'maxItems' => 40,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'op' => ['type' => 'string', 'enum' => self::OPERATIONS],
                            'admin_asked' => ['type' => 'boolean'],
                            'reason' => ['type' => 'string', 'description' => 'Why, for your own suggestions (shown to the admin).'],
                            'key' => ['type' => 'string'],
                            'stage' => ['type' => 'string', 'description' => 'Stage key for add_hazard.'],
                            'hazard' => ['type' => 'string', 'description' => 'Hazard key for copy_limit.'],
                            'after' => ['type' => 'string'],
                            'product_code' => ['type' => 'string'],
                            'stage_codes' => ['type' => 'array', 'items' => ['type' => 'string']],
                            'limit_code' => ['type' => 'string'],
                            'name_ar' => ['type' => 'string'],
                            'name_en' => ['type' => 'string'],
                            'conditional' => ['type' => 'boolean'],
                            'sector' => ['type' => 'string'],
                            'storage' => ['type' => 'string'],
                            'batch_code' => ['type' => 'string'],
                            'activity' => ['type' => 'string'],
                            'recall_example' => ['type' => 'string'],
                            'hazard_code' => ['type' => 'string'],
                            'new_hazard_name_ar' => ['type' => 'string'],
                            'new_hazard_group' => ['type' => 'string', 'enum' => ['biological', 'chemical', 'physical', 'allergen', 'radiological', 'halal']],
                            'severity' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
                            'likelihood' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
                            'plan_class' => ['type' => 'string', 'enum' => ['CCP', 'OPRP', 'PRP']],
                            'control_measure' => ['type' => 'string'],
                        ],
                        'required' => ['op'],
                    ],
                ],
            ],
            'required' => ['draft', 'operations'],
        ];
    }

    public function handle(array $input, Admin $admin): array
    {
        $draft = $this->draft($this->str($input, 'draft', 16));
        $operations = array_values(array_filter((array) ($input['operations'] ?? []), 'is_array'));

        if ($operations === []) {
            return ['error' => 'Give at least one operation.'];
        }

        $done = $this->drafts->edit($draft, function (PlanDraftBuilder $builder) use ($operations): array {
            $done = [];

            foreach ($operations as $index => $operation) {
                try {
                    $done[] = $this->apply($builder, $operation);
                } catch (DraftException $exception) {
                    throw new DraftException('Operation '.($index + 1).' ('.($operation['op'] ?? '?').'): '.$exception->getMessage().' Nothing was saved.');
                }
            }

            return $done;
        });

        $draft->refresh();

        return ['done' => $done, 'draft' => $this->describe($draft), '_ui' => $this->card($draft)];
    }

    /**
     * @param  array<string, mixed>  $operation
     */
    private function apply(PlanDraftBuilder $builder, array $operation): string
    {
        $op = (string) ($operation['op'] ?? '');
        $asked = (bool) ($operation['admin_asked'] ?? false);
        $reason = $this->str($operation, 'reason', 300);
        $key = $this->str($operation, 'key', 20);
        $origin = function () use ($asked, $reason): array {
            if (! $asked && $reason === null) {
                throw new DraftException('Your own suggestions need a short reason.');
            }

            return $asked ? PlanDraftBuilder::origin('admin', 'chat') : PlanDraftBuilder::origin('assistant', '', $reason);
        };
        $int = fn (string $field): ?int => is_numeric($operation[$field] ?? null) ? (int) $operation[$field] : null;

        switch ($op) {
            case 'set_product':
                $builder->setProduct(array_filter([
                    'name' => array_filter(['ar' => $this->str($operation, 'name_ar'), 'en' => $this->str($operation, 'name_en')]) ?: null,
                    'sector' => $this->str($operation, 'sector', 16),
                    'storage' => $this->str($operation, 'storage', 32),
                    'batch_code' => $this->str($operation, 'batch_code', 8),
                    'activity' => $this->str($operation, 'activity', 120),
                    'recall_example' => $this->str($operation, 'recall_example', 500),
                ], fn (mixed $value): bool => $value !== null));

                return 'product updated';
            case 'copy_stages':
                $codes = array_values(array_filter(array_map(fn (mixed $code): string => strtoupper(trim((string) $code)), (array) ($operation['stage_codes'] ?? []))));
                $keys = $builder->copyStagesFrom(
                    strtoupper((string) $this->str($operation, 'product_code', 16)),
                    $codes === [] ? null : $codes,
                    $this->str($operation, 'after', 20),
                    $asked ? PlanDraftBuilder::ACCEPTED : PlanDraftBuilder::SUGGESTED,
                    $reason,
                );

                return 'stages copied: '.implode(', ', $keys);
            case 'add_stage':
                return 'stage added: '.$builder->addStage(
                    array_filter(['ar' => (string) $this->str($operation, 'name_ar'), 'en' => $this->str($operation, 'name_en')]),
                    (bool) ($operation['conditional'] ?? false),
                    $origin(),
                    $this->str($operation, 'after', 20),
                );
            case 'rename_stage':
                $builder->renameStage((string) $key, array_filter(['ar' => (string) $this->str($operation, 'name_ar'), 'en' => $this->str($operation, 'name_en')]));

                return "stage {$key} renamed";
            case 'move_stage':
                $builder->moveStage((string) $key, $this->str($operation, 'after', 20));

                return "stage {$key} moved";
            case 'remove':
                $builder->remove((string) $key);

                return "{$key} removed";
            case 'add_hazard':
                $newName = $this->str($operation, 'new_hazard_name_ar');

                return 'hazard added: '.$builder->addHazard(
                    (string) $this->str($operation, 'stage', 20),
                    ($code = $this->str($operation, 'hazard_code', 16)) === null ? null : strtoupper($code),
                    $newName === null ? null : ['name' => ['ar' => $newName], 'group' => $this->str($operation, 'new_hazard_group', 20)],
                    $int('severity'),
                    $int('likelihood'),
                    $this->str($operation, 'plan_class', 8),
                    $this->str($operation, 'control_measure', 1000),
                    $origin(),
                );
            case 'set_hazard':
                $builder->setHazard((string) $key, $int('severity'), $int('likelihood'), $this->str($operation, 'plan_class', 8), $this->str($operation, 'control_measure', 1000), $origin());

                return "hazard {$key} updated";
            case 'copy_limit':
                return 'limit copied: '.$builder->copyLimit(
                    (string) $this->str($operation, 'hazard', 20),
                    strtoupper((string) $this->str($operation, 'limit_code', 32)),
                    $asked ? PlanDraftBuilder::ACCEPTED : PlanDraftBuilder::SUGGESTED,
                    $reason,
                );
            default:
                throw new DraftException('Unknown operation. Limits can only be copied from the library with copy_limit; their values are never written here.');
        }
    }
}
