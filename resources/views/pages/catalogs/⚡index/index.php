<?php

declare(strict_types=1);

use App\Enums\DiagnosisSystem;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\MedicationCode;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Catálogos CIE, CUPS y CUM')] class extends Component
{
    public string $search = '';

    public string $diagnosisSystem = 'all';

    public function mount(): void
    {
        $this->authorize('viewAny', Patient::class);
    }

    public function saveCatalogEntry(): void
    {
        abort(403, 'Los catálogos normativos globales (CIE-10, CIE-11, CUPS y CUM) se administran exclusivamente desde el Panel Landlord.');
    }

    public function toggleActive(string $catalog, int $id): void
    {
        abort(403, 'Los catálogos normativos globales (CIE-10, CIE-11, CUPS y CUM) son de solo consulta en las sedes clínicas.');
    }

    /**
     * @return Collection<int, DiagnosisCode>
     */
    #[Computed]
    public function diagnoses(): Collection
    {
        $query = DiagnosisCode::query()->active()->orderBy('code');

        if ($this->diagnosisSystem !== 'all') {
            $system = DiagnosisSystem::tryFrom($this->diagnosisSystem);

            if ($system !== null) {
                $query->forSystem($system);
            }
        }

        return $query->search($this->search)->limit(30)->get();
    }

    /**
     * @return Collection<int, CupsProcedure>
     */
    #[Computed]
    public function procedures(): Collection
    {
        return CupsProcedure::query()
            ->active()
            ->orderBy('code')
            ->search($this->search)
            ->limit(30)
            ->get();
    }

    /**
     * @return Collection<int, MedicationCode>
     */
    #[Computed]
    public function medications(): Collection
    {
        return MedicationCode::query()
            ->active()
            ->orderBy('dci_name')
            ->search($this->search)
            ->limit(30)
            ->get();
    }
};
