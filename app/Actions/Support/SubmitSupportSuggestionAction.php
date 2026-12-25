<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Enums\SupportSuggestionStatus;
use App\Enums\SupportTicketCategory;
use App\Models\SupportSuggestion;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Support\PhiRedactionService;
use Illuminate\Support\Str;

readonly class SubmitSupportSuggestionAction
{
    public function __construct(
        private PhiRedactionService $redactionService,
    ) {}

    public function handle(
        Tenant $tenant,
        User $author,
        SupportTicketCategory $category,
        string $title,
        string $description,
    ): SupportSuggestion {
        $sanitizedTitle = Str::limit((string) $this->redactionService->redact($title), 180, '');
        $sanitizedDescription = (string) $this->redactionService->redact($description);

        return SupportSuggestion::query()->create([
            'tenant_id' => $tenant->id,
            'author_user_id' => $author->id,
            'category' => $category,
            'title' => $sanitizedTitle,
            'description' => $sanitizedDescription,
            'status' => SupportSuggestionStatus::PendingReview,
            'votes_count' => 0,
        ]);
    }
}
