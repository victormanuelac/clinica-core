<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Enums\ClinicRole;
use App\Models\SupportNpsResponse;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Support\PhiRedactionService;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

readonly class SubmitSupportNpsAction
{
    public function __construct(
        private PhiRedactionService $redactionService,
    ) {}

    public function handle(Tenant $tenant, User $user, int $score, ?string $comment = null): SupportNpsResponse
    {
        if (! $user->hasRole(ClinicRole::AdminIps->value)) {
            throw ValidationException::withMessages([
                'npsScore' => 'Solo el Administrador IPS puede registrar la encuesta NPS trimestral.',
            ]);
        }

        if ($score < 0 || $score > 10) {
            throw ValidationException::withMessages([
                'npsScore' => 'Selecciona una puntuación entre 0 y 10.',
            ]);
        }

        $quarter = self::currentQuarter();
        $sanitized = $comment !== null
            ? Str::limit((string) $this->redactionService->redact($comment), 500, '')
            : null;

        return SupportNpsResponse::query()->updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'user_id' => $user->id,
                'quarter' => $quarter,
            ],
            [
                'score' => $score,
                'comment' => $sanitized !== '' ? $sanitized : null,
            ],
        );
    }

    public static function currentQuarter(): string
    {
        $now = now()->utc();
        $q = (int) ceil($now->month / 3);

        return sprintf('%d-Q%d', $now->year, $q);
    }
}
