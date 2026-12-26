<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Catálogo normativo de medicamentos CUM / IUM / DCI (Colombia / OMS).
 *
 * @property int $id
 * @property string $cum_code
 * @property string|null $ium_code
 * @property string $dci_name
 * @property string|null $product_name
 * @property string|null $concentration
 * @property string|null $pharmaceutical_form
 * @property string|null $unit_measure
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'cum_code',
    'ium_code',
    'dci_name',
    'product_name',
    'concentration',
    'pharmaceutical_form',
    'unit_measure',
    'is_active',
])]
class MedicationCode extends Model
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
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        // Cada palabra debe aparecer: «losartan 50» separa entre las decenas de presentaciones de un mismo principio activo.
        foreach (preg_split('/\s+/', trim($term), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $word).'%';
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('cum_code', 'like', $like)
                    ->orWhere('ium_code', 'like', $like)
                    ->orWhere('dci_name', 'like', $like)
                    ->orWhere('product_name', 'like', $like)
                    ->orWhere('concentration', 'like', $like);
            });
        }

        return $query;
    }
}
