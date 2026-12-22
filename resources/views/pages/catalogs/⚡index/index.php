<?php

declare(strict_types=1);

use App\Enums\DiagnosisSystem;
use App\Models\CupsProcedure;
use App\Models\DiagnosisCode;
use App\Models\Patient;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Catálogos CIE y CUPS')] class extends Component
{
    public string $search = '';

    public string $diagnosisSystem = 'all';

    public function mount(): void
    {
        $this->authorize('viewAny', Patient::class);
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
            ->search($this->search)
            ->orderBy('code')
            ->limit(30)
            ->get();
    }
};
