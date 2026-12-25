<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\HelpArticleKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $slug
 * @property string $title
 * @property string|null $summary
 * @property string $content_markdown
 * @property HelpArticleKind $kind
 * @property string|null $video_url
 * @property int $estimated_minutes
 * @property array<int, string>|null $target_routes
 * @property array<int, string>|null $target_roles
 * @property string|null $required_feature
 * @property int|null $source_ticket_id
 * @property bool $no_phi_verified
 * @property bool $is_published
 * @property int $sort_order
 * @property int|null $created_by_user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'slug',
    'title',
    'summary',
    'content_markdown',
    'kind',
    'video_url',
    'estimated_minutes',
    'target_routes',
    'target_roles',
    'required_feature',
    'source_ticket_id',
    'no_phi_verified',
    'is_published',
    'sort_order',
    'created_by_user_id',
])]
class HelpArticle extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => HelpArticleKind::class,
            'estimated_minutes' => 'integer',
            'target_routes' => 'array',
            'target_roles' => 'array',
            'no_phi_verified' => 'boolean',
            'is_published' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<SupportTicket, $this>
     */
    public function sourceTicket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'source_ticket_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
