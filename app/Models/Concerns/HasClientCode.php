<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Client;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Company-owned library rows numbered per company (RM-001, PK-001…; the model sets CODE_PREFIX).
 * Deleted rows keep their code, so codes are never reused within a company.
 */
trait HasClientCode
{
    public static function nextCodeFor(Client $client): string
    {
        $highest = static::withTrashed()
            ->where('client_id', $client->id)
            ->pluck('code')
            ->map(fn (string $code): int => (int) substr($code, strlen(static::CODE_PREFIX)))
            ->max() ?? 0;

        return sprintf('%s%03d', static::CODE_PREFIX, $highest + 1);
    }

    /**
     * Code or name contains the term.
     */
    #[Scope]
    protected function search(Builder $query, string $term): Builder
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';

        return $query->where(fn (Builder $inner) => $inner->where('code', 'like', $like)->orWhere('name', 'like', $like));
    }
}
