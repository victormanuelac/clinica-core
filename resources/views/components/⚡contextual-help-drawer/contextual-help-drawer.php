<?php

declare(strict_types=1);

use App\Models\HelpArticle;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Support\ContextualHelpService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

return new class extends Component
{
    public bool $open = false;

    public string $currentRoute = '';

    public ?int $activeArticleId = null;

    public function mount(): void
    {
        $this->currentRoute = (string) (request()->route()?->getName() ?? '');
    }

    public function openDrawer(): void
    {
        $this->open = true;
    }

    public function closeDrawer(): void
    {
        $this->open = false;
        $this->activeArticleId = null;
    }

    public function selectArticle(int $articleId): void
    {
        $this->activeArticleId = $articleId;
    }

    /**
     * @return Collection<int, HelpArticle>
     */
    #[Computed]
    public function articles(): Collection
    {
        $tenant = app(TenantContext::class)->get();
        $user = auth()->user();

        if (! $tenant instanceof Tenant || ! $user instanceof User) {
            return collect();
        }

        return app(ContextualHelpService::class)->forContext(
            tenant: $tenant,
            user: $user,
            routeName: $this->currentRoute,
            onlyRouteMatches: true,
        );
    }

    #[Computed]
    public function activeArticle(): ?HelpArticle
    {
        if ($this->activeArticleId === null) {
            return null;
        }

        return $this->articles()->firstWhere('id', $this->activeArticleId);
    }
};
