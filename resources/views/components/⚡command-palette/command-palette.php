<?php

declare(strict_types=1);

use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\Patient;
use App\Models\Professional;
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

        $clean = trim($this->query);

        if (mb_strlen($clean) < 2) {
            return new Collection;
        }

        $normalized = Patient::normalizeDocumentNumber($clean);

        if (strlen($normalized) >= 4) {
            $exact = Patient::query()
                ->findByDocument($tenantId, $normalized)
                ->limit(5)
                ->get();

            if ($exact->isNotEmpty()) {
                return $exact;
            }
        }

        $needle = mb_strtolower($clean);

        return Patient::query()
            ->latest('id')
            ->limit(200)
            ->get()
            ->filter(static fn (Patient $patient): bool => str_contains(mb_strtolower($patient->full_name_encrypted), $needle))
            ->take(5)
            ->values();
    }

    /**
     * @return Collection<int, Professional>
     */
    #[Computed]
    public function matchedProfessionals(): Collection
    {
        $tenantId = app(TenantContext::class)->id();
        $user = Auth::user();

        if ($tenantId === null || $user === null || ! $user->can('appointments.view')) {
            return new Collection;
        }

        $clean = trim($this->query);

        if (mb_strlen($clean) < 2) {
            return new Collection;
        }

        $needle = mb_strtolower($clean);

        return Professional::query()
            ->with('user')
            ->active()
            ->get()
            ->filter(static function (Professional $professional) use ($needle): bool {
                $user = $professional->user;
                $name = mb_strtolower($user !== null ? $user->name : '');
                $specialty = mb_strtolower($professional->specialty);

                return str_contains($name, $needle) || str_contains($specialty, $needle);
            })
            ->take(5)
            ->values();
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
