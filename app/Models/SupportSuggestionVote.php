<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $support_suggestion_id
 * @property int $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'support_suggestion_id',
    'user_id',
])]
class SupportSuggestionVote extends Model
{
    /**
     * @return BelongsTo<SupportSuggestion, $this>
     */
    public function suggestion(): BelongsTo
    {
        return $this->belongsTo(SupportSuggestion::class, 'support_suggestion_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
