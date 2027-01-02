<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HaccpModule;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One entry a branch made in a HACCP form (Sprint 7) or in a section of a linked HACCP module (Sprint 8:
 * `module` + `ref_id` + `section` instead of a form). `data` is keyed by the form's record field keys
 * and stores option values, not their text. Always scoped to one branch; deleting is soft (audit trail).
 *
 * @property array<string, string|int|float|null> $data
 */
#[Fillable([
    'client_id', 'branch_id', 'module', 'ref_id', 'section', 'form_id', 'form_code', 'record_date', 'data', 'status',
    'nonconforming', 'open_nc', 'created_by', 'updated_by',
])]
class HaccpRecord extends Model
{
    use SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'module' => HaccpModule::class,
            'ref_id' => 'integer',
            'record_date' => 'date',
            'data' => 'array',
            'nonconforming' => 'boolean',
            'open_nc' => 'boolean',
        ];
    }

    /**
     * Stores Arabic as text rather than \u escapes, so the workspace search (LIKE on `data`) behaves
     * the same on MySQL and SQLite.
     *
     * @param  int  $flags
     */
    protected function asJson(mixed $value, $flags = 0): string|false
    {
        return json_encode($value, $flags | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return BelongsTo<HaccpForm, $this>
     */
    public function form(): BelongsTo
    {
        return $this->belongsTo(HaccpForm::class, 'form_id')->withTrashed();
    }

    /**
     * @return BelongsTo<ClientBranch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(ClientBranch::class, 'branch_id');
    }

    /**
     * @return BelongsTo<ClientUser, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'created_by');
    }

    /**
     * Leaves out records of PRP programs the company's sector no longer shows (HaccpProgram::visibleTo());
     * they are kept and come back with the link. Module records have no form and always count.
     */
    #[Scope]
    protected function visibleTo(Builder $query, Client $client): Builder
    {
        return $query->where(fn (Builder $record) => $record->whereNull('form_id')
            ->orWhereHas('form.program', fn (Builder $program) => $program->visibleTo($client)));
    }
}
