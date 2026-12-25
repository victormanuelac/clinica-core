<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\ClinicalEncounter;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class ClinicalEncounterPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(ClinicPermission::ClinicalRecordsView->value);
    }

    public function view(User $user, ClinicalEncounter $encounter): bool
    {
        if (! $this->matchesActiveTenant($encounter)) {
            return false;
        }

        return $user->can(ClinicPermission::ClinicalRecordsView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(ClinicPermission::ClinicalRecordsWrite->value);
    }

    public function update(User $user, ClinicalEncounter $encounter): bool
    {
        if (! $this->matchesActiveTenant($encounter) || $encounter->isClosed()) {
            return false;
        }

        return $encounter->isResponsibility($user)
            && $user->can(ClinicPermission::ClinicalRecordsWrite->value);
    }

    public function sign(User $user, ClinicalEncounter $encounter): bool
    {
        if (! $this->matchesActiveTenant($encounter) || $encounter->isClosed()) {
            return false;
        }

        return $encounter->isResponsibility($user)
            && $user->can(ClinicPermission::ClinicalRecordsSign->value);
    }

    public function addAddendum(User $user, ClinicalEncounter $encounter): bool
    {
        if (! $this->matchesActiveTenant($encounter) || ! $encounter->isClosed()) {
            return false;
        }

        return $user->can(ClinicPermission::ClinicalAddendaCreate->value);
    }

    public function signConsent(User $user, ClinicalEncounter $encounter): bool
    {
        if (! $this->matchesActiveTenant($encounter)) {
            return false;
        }

        return $user->can(ClinicPermission::ClinicalRecordsWrite->value);
    }

    public function issueOutput(User $user, ClinicalEncounter $encounter): bool
    {
        if (! $this->matchesActiveTenant($encounter)) {
            return false;
        }

        return $user->can(ClinicPermission::ClinicalRecordsView->value);
    }

    private function matchesActiveTenant(ClinicalEncounter $encounter): bool
    {
        $tenantId = app(TenantContext::class)->id();

        return $tenantId !== null && $encounter->tenant_id === $tenantId;
    }
}
