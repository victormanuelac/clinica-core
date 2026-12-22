<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code
 * @property string $description
 * @property string|null $group_code
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'description', 'group_code', 'is_active'])]
class CupsProcedure extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @param  Builder<CupsProcedure>  $query
     * @return Builder<CupsProcedure>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<CupsProcedure>  $query
     * @return Builder<CupsProcedure>
     */
    #[Scope]
    protected function search(Builder $query, string $term): Builder
    {
        $clean = trim($term);

        if ($clean === '') {
            return $query;
        }

        $like = '%'.$clean.'%';

        return $query->where(function (Builder $sub) use ($like): void {
            $sub->where('code', 'like', $like)
                ->orWhere('description', 'like', $like);
        });
    }
}
