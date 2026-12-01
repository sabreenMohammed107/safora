<?php

declare(strict_types=1);

namespace App\Models;

use App\Services\Haccp\Drafts\DraftSummary;
use App\Services\Haccp\Drafts\PlanDraftBuilder;
use Database\Factories\PlanDraftFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The draft HACCP plan of a new product, made by the admin assistant from a description or an uploaded seed
 * workbook (DRF-0001). `data` is the product, its stages, the hazards at each stage and their critical limits;
 * every item records where it came from (the workbook, a similar product, the admin's words, the assistant's
 * own suggestion), and the assistant's suggestions wait for the admin to accept them. Nothing reaches the
 * reference library until an admin creates the product (App\Services\Haccp\Drafts\PlanDraftCommitter).
 *
 * @see PlanDraftBuilder for the shape of `data`
 */
#[Fillable(['code', 'admin_id', 'assistant_conversation_id', 'status', 'source', 'source_file', 'upload_path', 'data', 'product_id'])]
class PlanDraft extends Model
{
    /** @use HasFactory<PlanDraftFactory> */
    use HasFactory;

    public const string STATUS_DRAFT = 'draft';

    public const string STATUS_CREATED = 'created';

    public const string STATUS_DISCARDED = 'discarded';

    public const string SOURCE_CHAT = 'chat';

    public const string SOURCE_EXCEL = 'excel';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /**
     * The next free code, e.g. DRF-0007 (call inside a transaction that locks the table).
     */
    public static function nextCode(): string
    {
        $highest = static::query()->pluck('code')
            ->map(fn (string $code): int => (int) substr($code, 4))
            ->max() ?? 0;

        return sprintf('DRF-%04d', $highest + 1);
    }

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    /**
     * @return BelongsTo<AssistantConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AssistantConversation::class, 'assistant_conversation_id');
    }

    /**
     * The product created from this draft.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    /**
     * The product name for lists, in the current language (Arabic when there is no English).
     */
    public function productName(): string
    {
        $name = $this->data['product']['name'] ?? [];

        return (string) (($name[app()->getLocale()] ?? null) ?: ($name['ar'] ?? '') ?: $this->code);
    }

    /**
     * Counts for the chat card and the lists.
     *
     * @return array{stages: int, hazards: int, ccp: int, oprp: int, limits: int, ccp_without_limit: int, suggestions: int, unrated: int}
     */
    public function summary(): array
    {
        return DraftSummary::counts($this->data ?? []);
    }

    #[Scope]
    protected function open(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_DRAFT);
    }
}
