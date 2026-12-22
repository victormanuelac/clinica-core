<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\ClinicalAddendumFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $evolution_id
 * @property int $encounter_id
 * @property int $author_user_id
 * @property string $reason
 * @property string $addendum_text_encrypted
 * @property string $integrity_hash_sha256
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'evolution_id',
    'encounter_id',
    'author_user_id',
    'reason',
    'addendum_text_encrypted',
    'integrity_hash_sha256',
])]
#[Hidden([
    'addendum_text_encrypted',
])]
class ClinicalAddendum extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ClinicalAddendumFactory> */
    use HasFactory;

    protected $table = 'clinical_addenda';

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('Las notas aclaratorias de historia clínica son estrictamente inmutables (Res. 1995/1999).');
        });

        static::deleting(function (): void {
            throw new LogicException('Prohibido eliminar notas aclaratorias de historia clínica (Res. 1995/1999).');
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'addendum_text_encrypted' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<ClinicalEvolution, $this>
     */
    public function evolution(): BelongsTo
    {
        return $this->belongsTo(ClinicalEvolution::class, 'evolution_id');
    }

    /**
     * @return BelongsTo<ClinicalEncounter, $this>
     */
    public function encounter(): BelongsTo
    {
        return $this->belongsTo(ClinicalEncounter::class, 'encounter_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }
}
