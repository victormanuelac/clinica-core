<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ClinicRole;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

class SupportTicketPolicy
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function viewAny(User $user): bool
    {
        if (! $this->tenantContext->check()) {
            return $user->isLandlord();
        }

        $tenant = $this->tenantContext->get();

        return $tenant instanceof Tenant && $user->belongsToTenant($tenant);
    }

    public function create(User $user): bool
    {
        $tenant = $this->tenantContext->get();

        return $tenant instanceof Tenant && $user->belongsToTenant($tenant);
    }

    public function view(User $user, SupportTicket $ticket): bool
    {
        if (! $this->tenantContext->check()) {
            return $user->isLandlord();
        }

        $tenant = $this->tenantContext->get();

        if (! $tenant instanceof Tenant || $ticket->tenant_id !== $tenant->id || ! $user->belongsToTenant($tenant)) {
            return false;
        }

        if ($ticket->requester_user_id === $user->id) {
            return true;
        }

        return $this->canViewAllTenantTickets($user);
    }

    public function reply(User $user, SupportTicket $ticket): bool
    {
        if (! $this->tenantContext->check()) {
            return $user->isLandlord();
        }

        $tenant = $this->tenantContext->get();

        if (! $tenant instanceof Tenant || $ticket->tenant_id !== $tenant->id || ! $user->belongsToTenant($tenant)) {
            return false;
        }

        return $ticket->requester_user_id === $user->id
            || $user->hasRole(ClinicRole::AdminIps->value);
    }

    public function rateCsat(User $user, SupportTicket $ticket): bool
    {
        return $this->reply($user, $ticket) && $this->tenantContext->check();
    }

    public function manageLandlord(User $user, SupportTicket $ticket): bool
    {
        return ! $this->tenantContext->check() && $user->isLandlord();
    }

    public function exportHistory(User $user): bool
    {
        $tenant = $this->tenantContext->get();

        if (! $tenant instanceof Tenant || ! $user->belongsToTenant($tenant)) {
            return false;
        }

        return $user->hasRole(ClinicRole::AdminIps->value);
    }

    public function manageChannels(User $user): bool
    {
        return $this->exportHistory($user);
    }

    public function canViewAllTenantTickets(User $user): bool
    {
        return $user->hasAnyRole([
            ClinicRole::AdminIps->value,
            ClinicRole::Auditor->value,
        ]);
    }
}
