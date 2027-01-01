<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EmployeeCategory;
use App\Models\Concerns\HasEnglishText;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An employee of a branch (portal «العاملون والشهادات», code EMP-001 per company). Not a portal account,
 * though one may be linked. Holds health certificates (no medical details) and training records.
 * Employees who leave are deactivated, never deleted. The ID / iqama number is stored encrypted.
 */
#[Fillable([
    'client_id', 'branch_id', 'client_user_id', 'code', 'name', 'name_en', 'job_title', 'job_title_en', 'category', 'handles_food',
    'nationality', 'phone', 'national_id', 'hired_on', 'is_food_safety_officer', 'active', 'notes',
])]
#[Hidden(['national_id'])]
class Employee extends Model
{
    /** @use HasFactory<EmployeeFactory> */
    use HasEnglishText, HasFactory;

    /** Typed in one language, with an English version in `{field}_en` (HasEnglishText). */
    public const array ENGLISH_TEXT = ['name', 'job_title'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'handles_food' => true,
        'is_food_safety_officer' => false,
        'active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => EmployeeCategory::class,
            'handles_food' => 'boolean',
            'is_food_safety_officer' => 'boolean',
            'active' => 'boolean',
            'hired_on' => 'date',
            'national_id' => 'encrypted',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    /**
     * @return BelongsTo<Client, $this>
     */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(ClientUser::class, 'client_user_id');
    }

    /**
     * @return HasMany<EmployeeHealthCertificate, $this>
     */
    public function certificates(): HasMany
    {
        return $this->hasMany(EmployeeHealthCertificate::class);
    }

    /**
     * The certificate that counts: the one that runs the longest.
     *
     * @return HasOne<EmployeeHealthCertificate, $this>
     */
    public function currentCertificate(): HasOne
    {
        return $this->hasOne(EmployeeHealthCertificate::class)->ofMany(['expires_on' => 'max', 'id' => 'max']);
    }

    /**
     * @return HasMany<EmployeeTraining, $this>
     */
    public function trainings(): HasMany
    {
        return $this->hasMany(EmployeeTraining::class);
    }

    /**
     * «••••4521»: the last four characters of the ID / iqama number, for lists and screens.
     */
    public function maskedNationalId(): ?string
    {
        $value = (string) $this->national_id;

        return $value === '' ? null : '••••'.mb_substr($value, -4);
    }

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('active', true);
    }
}
