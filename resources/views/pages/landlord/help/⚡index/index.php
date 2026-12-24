<?php

declare(strict_types=1);

use App\Actions\Support\SaveHelpArticleAction;
use App\Enums\ClinicRole;
use App\Enums\HelpArticleKind;
use App\Models\HelpArticle;
use App\Models\Tenant;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

return new #[Layout('layouts::landlord')] #[Title('Centro de ayuda y guías · Landlord')] class extends Component
{
    public ?int $editingId = null;

    public string $slug = '';

    public string $title = '';

    public string $summary = '';

    public string $contentMarkdown = '';

    public string $kind = 'guide';

    public string $videoUrl = '';

    public int $estimatedMinutes = 2;

    public string $targetRoutesText = '';

    /** @var array<int, string> */
    public array $targetRoles = [];

    public string $requiredFeature = '';

    public bool $noPhiVerified = false;

    public bool $isPublished = false;

    public int $sortOrder = 100;

    public function mount(): void
    {
        $this->authorize('viewAny', Tenant::class);
    }

    public function startNew(): void
    {
        $this->authorize('create', Tenant::class);
        $this->reset([
            'editingId',
            'slug',
            'title',
            'summary',
            'contentMarkdown',
            'videoUrl',
            'targetRoutesText',
            'targetRoles',
            'requiredFeature',
            'noPhiVerified',
            'isPublished',
        ]);
        $this->kind = HelpArticleKind::Guide->value;
        $this->estimatedMinutes = 2;
        $this->sortOrder = 100;
    }

    public function editArticle(int $articleId): void
    {
        $this->authorize('create', Tenant::class);
        $article = HelpArticle::query()->findOrFail($articleId);

        $this->editingId = $article->id;
        $this->slug = $article->slug;
        $this->title = $article->title;
        $this->summary = (string) ($article->summary ?? '');
        $this->contentMarkdown = $article->content_markdown;
        $this->kind = $article->kind->value;
        $this->videoUrl = (string) ($article->video_url ?? '');
        $this->estimatedMinutes = $article->estimated_minutes;
        $this->targetRoutesText = implode(', ', $article->target_routes ?? []);
        $this->targetRoles = $article->target_roles ?? [];
        $this->requiredFeature = (string) ($article->required_feature ?? '');
        $this->noPhiVerified = $article->no_phi_verified;
        $this->isPublished = $article->is_published;
        $this->sortOrder = $article->sort_order;
    }

    public function saveArticle(SaveHelpArticleAction $action): void
    {
        $this->authorize('create', Tenant::class);

        $this->validate([
            'title' => ['required', 'string', 'min:5', 'max:180'],
            'contentMarkdown' => ['required', 'string', 'min:15', 'max:10000'],
            'kind' => ['required', 'string'],
            'estimatedMinutes' => ['required', 'integer', 'min:1', 'max:60'],
            'videoUrl' => ['nullable', 'url', 'max:255'],
        ]);

        /** @var User $actor */
        $actor = auth()->user();
        $existing = $this->editingId !== null ? HelpArticle::query()->find($this->editingId) : null;

        $routes = array_values(array_filter(
            array_map('trim', explode(',', $this->targetRoutesText)),
            static fn (string $r): bool => $r !== '',
        ));

        $action->handle([
            'slug' => $this->slug,
            'title' => $this->title,
            'summary' => $this->summary,
            'content_markdown' => $this->contentMarkdown,
            'kind' => $this->kind,
            'video_url' => $this->videoUrl,
            'estimated_minutes' => $this->estimatedMinutes,
            'target_routes' => $routes,
            'target_roles' => $this->targetRoles,
            'required_feature' => $this->requiredFeature,
            'no_phi_verified' => $this->noPhiVerified,
            'is_published' => $this->isPublished,
            'sort_order' => $this->sortOrder,
        ], $actor, $existing);

        $this->startNew();
        unset($this->articles);
        Flux::toast(heading: 'Guía guardada', text: 'El catálogo de ayuda contextual quedó actualizado.', variant: 'success');
    }

    /**
     * @return Collection<int, HelpArticle>
     */
    #[Computed]
    public function articles(): Collection
    {
        return HelpArticle::query()
            ->with('sourceTicket:id,ticket_number')
            ->orderBy('is_published')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function featureOptions(): array
    {
        return [
            '' => 'Disponible en todos los planes',
            'rips_muv' => 'Solo planes con FEV-RIPS / MUV',
            'fluvia_clinic_erp' => 'Solo planes con Fluvia ERP clínico',
            'google_calendar' => 'Solo planes con Google Calendar',
            'visiting_specialists' => 'Solo planes con Especialistas visitantes',
        ];
    }

    /**
     * @return array<int, ClinicRole>
     */
    #[Computed]
    public function roleOptions(): array
    {
        return ClinicRole::cases();
    }
};
