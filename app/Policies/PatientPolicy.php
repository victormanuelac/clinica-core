<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicPermission;
use App\Models\Patient;
use App\Models\User;

class PatientPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(ClinicPermission::PatientsView->value);
    }

    public function view(User $user, Patient $patient): bool
    {
        return $user->can(ClinicPermission::PatientsView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(ClinicPermission::PatientsManage->value);
    }

    public function update(User $user, Patient $patient): bool
    {
        return $user->can(ClinicPermission::PatientsManage->value);
    }
}
