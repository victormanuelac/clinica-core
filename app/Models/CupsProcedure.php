<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $code
 * @property string $description
 * @property string|null $group_code
 * @property string|null $service_code
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'description', 'group_code', 'service_code', 'is_active'])]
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
        $driver = DB::getDriverName();
        $booleanTokens = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $clean) ?? '';
        $words = array_values(array_filter(
            preg_split('/\s+/', trim($booleanTokens)) ?: [],
            static fn (string $word): bool => mb_strlen($word) >= 3,
        ));

        if ($driver === 'mysql' && $words !== []) {
            $booleanQuery = implode(' ', array_map(static fn (string $word): string => '+'.$word.'*', $words));

            return $query->where(function (Builder $sub) use ($booleanQuery, $like): void {
                $sub->whereRaw('MATCH(code, description) AGAINST (? IN BOOLEAN MODE)', [$booleanQuery])
                    ->orWhere('code', 'like', $like);
            });
        }

        return $query->where(function (Builder $sub) use ($like): void {
            $sub->where('code', 'like', $like)
                ->orWhere('description', 'like', $like);
        });
    }
}
