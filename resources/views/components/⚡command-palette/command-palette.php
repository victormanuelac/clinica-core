<?php

declare(strict_types=1);

use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\Patient;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

return new class extends Component
{
    public string $query = '';

    /**
     * @return Collection<int, Patient>
     */
    #[Computed]
    public function matchedPatients(): Collection
    {
        $tenantId = app(TenantContext::class)->id();
        $user = Auth::user();

        if ($tenantId === null || $user === null || ! $user->can('patients.view')) {
            return new Collection;
        }

        $normalized = Patient::normalizeDocumentNumber($this->query);

        if (strlen($normalized) < 4) {
            return new Collection;
        }

        return Patient::query()
            ->findByDocument($tenantId, $normalized)
            ->limit(5)
            ->get();
    }

    /**
     * @return Collection<int, DiagnosisCode>
     */
    #[Computed]
    public function matchedDiagnoses(): Collection
    {
        $clean = trim($this->query);

        if (mb_strlen($clean) < 2) {
            return new Collection;
        }

        return DiagnosisCode::query()
            ->active()
            ->search($clean)
            ->limit(5)
            ->get();
    }

    /**
     * @return Collection<int, CupsProcedure>
     */
    #[Computed]
    public function matchedProcedures(): Collection
    {
        $clean = trim($this->query);

        if (mb_strlen($clean) < 2) {
            return new Collection;
        }

        return CupsProcedure::query()
            ->active()
            ->search($clean)
            ->limit(5)
            ->get();
    }
};
