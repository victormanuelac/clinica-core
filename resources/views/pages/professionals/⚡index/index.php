<?php

declare(strict_types=1);

use App\Livewire\Concerns\HasUnifiedProfessionalsModule;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Title('Médicos y especialistas')] class extends Component
{
    use HasUnifiedProfessionalsModule;

    public function mount(): void
    {
        $this->initUnifiedModule('directorio');
    }
};
