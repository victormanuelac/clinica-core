<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SupportSuggestionStatus;
use App\Enums\SupportTicketCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Sugerencia comunitaria moderada y anónima entre clínicas (sin revelar nombre de IPS a otras sedes).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $author_user_id
 * @property SupportTicketCategory $category
 * @property string $title
 * @property string $description
 * @property SupportSuggestionStatus $status
 * @property string|null $landlord_note
 * @property int $votes_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'author_user_id',
    'category',
    'title',
    'description',
    'status',
    'landlord_note',
    'votes_count',
])]
class SupportSuggestion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => SupportTicketCategory::class,
            'status' => SupportSuggestionStatus::class,
            'votes_count' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    /**
     * @return HasMany<SupportSuggestionVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(SupportSuggestionVote::class);
    }
}
