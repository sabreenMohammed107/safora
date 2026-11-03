<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A company's own version of a PRP program ("تخصيص لمنشأتي", company manager only). `fields` holds the
 * customised content fields (each `{ar, en}`); anything not customised shows the SAFORA template.
 * It is `draft` until marked `internally_reviewed`, which needs a reference, evidence, reviewer and approver.
 *
 * @property array<string, array{ar?: string, en?: string}> $fields
 * @property array{reference?: string, evidence?: string, reviewer?: string, approver?: string}|null $review
 */
#[Fillable(['client_id', 'program_id', 'fields', 'status', 'version', 'review'])]
class HaccpProgramCustom extends Model
{
    public const string DRAFT = 'draft';

    public const string REVIEWED = 'internally_reviewed';

    /**
     * Program content a company may customise (the name and code stay SAFORA's).
     *
     * @var list<string>
     */
    public const array FIELDS = ['summary', 'responsible', 'frequency', 'acceptance', 'limit_text', 'steps', 'evidence', 'failure', 'haccp_link', 'checks'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'review' => 'array',
            'version' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<HaccpProgram, $this>
     */
    public function program(): BelongsTo
    {
        return $this->belongsTo(HaccpProgram::class, 'program_id');
    }

    public function isReviewed(): bool
    {
        return $this->status === self::REVIEWED;
    }
}
