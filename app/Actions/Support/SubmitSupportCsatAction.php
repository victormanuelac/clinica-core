<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Models\SupportTicket;
use App\Services\Support\PhiRedactionService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

readonly class SubmitSupportCsatAction
{
    public function __construct(
        private PhiRedactionService $redactionService,
    ) {}

    public function handle(SupportTicket $ticket, int $score, ?string $comment = null): SupportTicket
    {
        if (! $ticket->status->isTerminal()) {
            throw ValidationException::withMessages([
                'csatScore' => 'La encuesta de satisfacción se habilita cuando el ticket está resuelto o cerrado.',
            ]);
        }

        if ($score < 1 || $score > 5) {
            throw ValidationException::withMessages([
                'csatScore' => 'Selecciona una calificación entre 1 y 5.',
            ]);
        }

        $sanitizedComment = $comment !== null
            ? Str::limit((string) $this->redactionService->redact($comment), 500, '')
            : null;

        $ticket->forceFill([
            'csat_score' => $score,
            'csat_comment' => $sanitizedComment !== '' ? $sanitizedComment : null,
        ])->save();

        return $ticket->refresh();
    }
}
