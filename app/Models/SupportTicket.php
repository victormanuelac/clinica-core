<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketSource;
use App\Enums\SupportTicketStatus;
use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\SupportTicketFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $requester_user_id
 * @property int|null $assigned_landlord_user_id
 * @property string $ticket_number
 * @property SupportTicketCategory $category
 * @property SupportTicketPriority $priority
 * @property SupportTicketStatus $status
 * @property SupportTicketSource $source
 * @property string $subject
 * @property string|null $context_route
 * @property string|null $context_role
 * @property string|null $context_request_id
 * @property string|null $context_browser
 * @property CarbonImmutable $first_response_due_at
 * @property CarbonImmutable|null $first_responded_at
 * @property CarbonImmutable|null $resolved_at
 * @property CarbonImmutable|null $closed_at
 * @property int|null $csat_score
 * @property string|null $csat_comment
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'tenant_id',
    'requester_user_id',
    'assigned_landlord_user_id',
    'ticket_number',
    'category',
    'priority',
    'status',
    'source',
    'subject',
    'context_route',
    'context_role',
    'context_request_id',
    'context_browser',
    'first_response_due_at',
    'first_responded_at',
    'resolved_at',
    'closed_at',
    'csat_score',
    'csat_comment',
])]
class SupportTicket extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<SupportTicketFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => SupportTicketCategory::class,
            'priority' => SupportTicketPriority::class,
            'status' => SupportTicketStatus::class,
            'source' => SupportTicketSource::class,
            'first_response_due_at' => 'immutable_datetime',
            'first_responded_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'csat_score' => 'integer',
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
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_landlord_user_id');
    }

    /**
     * @return HasMany<SupportTicketMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class)->orderBy('created_at')->orderBy('id');
    }

    /**
     * @return HasMany<SupportTicketMessage, $this>
     */
    public function publicMessages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class)
            ->where('is_internal_note', false)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * @return HasMany<SupportTicketAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(SupportTicketAttachment::class)->orderBy('id');
    }

    /**
     * @return HasMany<SupportSensitiveVerification, $this>
     */
    public function sensitiveVerifications(): HasMany
    {
        return $this->hasMany(SupportSensitiveVerification::class)->latest('id');
    }

    public function isSlaBreached(): bool
    {
        if ($this->first_responded_at !== null || $this->status->isTerminal()) {
            return false;
        }

        return $this->first_response_due_at->isPast();
    }

    public function slaRemainingMinutes(): int
    {
        return (int) now()->utc()->diffInMinutes($this->first_response_due_at, false);
    }
}
