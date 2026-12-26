<?php

declare(strict_types=1);

use App\Actions\Clinic\UpdateVisitFeeBaseAction;
use App\Enums\ClinicPermission;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Configuración de la clínica')] class extends Component
{
    public bool $visit_fee_includes_medications = false;

    public function mount(): void
    {
        $this->authorize(ClinicPermission::TenantSettingsManage->value);

        $this->visit_fee_includes_medications = (bool) app(TenantContext::class)->get()?->visit_fee_includes_medications;
    }

    public function save(UpdateVisitFeeBaseAction $action): void
    {
        $this->authorize(ClinicPermission::TenantSettingsManage->value);

        $validated = $this->validate(['visit_fee_includes_medications' => ['required', 'boolean']]);
        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $action->handle((bool) $validated['visit_fee_includes_medications'], $user);

        Flux::toast(variant: 'success', text: 'Configuración de la clínica guardada.');
    }
};
