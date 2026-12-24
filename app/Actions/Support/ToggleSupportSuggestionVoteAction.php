<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Models\SupportSuggestion;
use App\Models\SupportSuggestionVote;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

readonly class ToggleSupportSuggestionVoteAction
{
    public function handle(SupportSuggestion $suggestion, User $user): bool
    {
        if (! $suggestion->status->isPubliclyVisible()) {
            throw ValidationException::withMessages([
                'suggestion' => 'Solo se pueden votar sugerencias aprobadas por moderación.',
            ]);
        }

        return DB::transaction(function () use ($suggestion, $user): bool {
            /** @var SupportSuggestion $locked */
            $locked = SupportSuggestion::query()->whereKey($suggestion->id)->lockForUpdate()->firstOrFail();

            $existing = SupportSuggestionVote::query()
                ->where('support_suggestion_id', $locked->id)
                ->where('user_id', $user->id)
                ->first();

            if ($existing instanceof SupportSuggestionVote) {
                $existing->delete();
                $voted = false;
            } else {
                SupportSuggestionVote::query()->create([
                    'support_suggestion_id' => $locked->id,
                    'user_id' => $user->id,
                ]);
                $voted = true;
            }

            $locked->forceFill([
                'votes_count' => SupportSuggestionVote::query()->where('support_suggestion_id', $locked->id)->count(),
            ])->save();

            return $voted;
        });
    }
}
