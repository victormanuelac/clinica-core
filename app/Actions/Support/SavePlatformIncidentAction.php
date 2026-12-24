<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Actions\Landlord\RecordLandlordAuditLogAction;
use App\Enums\LandlordAuditAction;
use App\Enums\PlatformIncidentKind;
use App\Enums\PlatformIncidentSeverity;
use App\Enums\PlatformIncidentStatus;
use App\Models\PlatformIncident;
use App\Models\User;
use App\Services\Support\SupportChannelAlertDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

readonly class SavePlatformIncidentAction
{
    public function __construct(
        private RecordLandlordAuditLogAction $landlordAuditLog,
        private SupportChannelAlertDispatcher $channelDispatcher,
    ) {}

    /**
     * @param  array{
     *     kind: PlatformIncidentKind|string,
     *     severity: PlatformIncidentSeverity|string,
     *     status: PlatformIncidentStatus|string,
     *     title: string,
     *     public_message: string,
     *     affected_modules?: array<int, string>|null,
     *     starts_at?: CarbonImmutable|string|null,
     *     ends_at?: CarbonImmutable|string|null,
     * }  $data
     */
    public function handle(array $data, User $actor, ?PlatformIncident $incident = null): PlatformIncident
    {
        $kind = $data['kind'] instanceof PlatformIncidentKind
            ? $data['kind']
            : PlatformIncidentKind::from($data['kind']);

        $severity = $data['severity'] instanceof PlatformIncidentSeverity
            ? $data['severity']
            : PlatformIncidentSeverity::from($data['severity']);

        $status = $data['status'] instanceof PlatformIncidentStatus
            ? $data['status']
            : PlatformIncidentStatus::from($data['status']);

        $startsAtRaw = $data['starts_at'] ?? null;
        $startsAt = $startsAtRaw instanceof CarbonImmutable
            ? $startsAtRaw->utc()
            : (is_string($startsAtRaw) && trim($startsAtRaw) !== '' ? CarbonImmutable::parse($startsAtRaw)->utc() : now()->utc());

        $endsAtRaw = $data['ends_at'] ?? null;
        $endsAt = $endsAtRaw instanceof CarbonImmutable
            ? $endsAtRaw->utc()
            : (is_string($endsAtRaw) && trim($endsAtRaw) !== '' ? CarbonImmutable::parse($endsAtRaw)->utc() : null);

        $modules = array_values(array_filter(
            array_map(static fn (string $m): string => trim($m), $data['affected_modules'] ?? []),
            static fn (string $m): bool => $m !== '',
        ));

        $isCreate = ! $incident instanceof PlatformIncident;

        $attributes = [
            'kind' => $kind,
            'severity' => $severity,
            'status' => $status,
            'title' => Str::limit(trim($data['title']), 180, ''),
            'public_message' => trim($data['public_message']),
            'affected_modules' => $modules === [] ? null : $modules,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'resolved_at' => $status === PlatformIncidentStatus::Resolved
                ? ($incident instanceof PlatformIncident ? ($incident->resolved_at ?? now()->utc()) : now()->utc())
                : null,
        ];

        if ($isCreate) {
            $attributes['created_by_user_id'] = $actor->id;
            $incident = PlatformIncident::query()->create($attributes);
        } else {
            $incident->forceFill($attributes)->save();
            $incident = $incident->refresh();
        }

        $this->landlordAuditLog->handle(
            action: $isCreate ? LandlordAuditAction::IncidentCreate : LandlordAuditAction::IncidentUpdate,
            auditable: $incident,
            actor: $actor,
            metadata: [
                'incident_id' => $incident->id,
                'kind' => $incident->kind->value,
                'severity' => $incident->severity->value,
                'status' => $incident->status->value,
                'affected_modules' => $incident->affected_modules ?? [],
            ],
        );

        if ($isCreate && $incident->status->isActive()) {
            $this->channelDispatcher->notifyIncident($incident);
        }

        return $incident;
    }
}
