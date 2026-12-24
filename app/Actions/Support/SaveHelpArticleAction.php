<?php

declare(strict_types=1);

namespace App\Actions\Support;

use App\Actions\Landlord\RecordLandlordAuditLogAction;
use App\Enums\HelpArticleKind;
use App\Enums\LandlordAuditAction;
use App\Models\HelpArticle;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

readonly class SaveHelpArticleAction
{
    public function __construct(
        private RecordLandlordAuditLogAction $landlordAuditLog,
    ) {}

    /**
     * @param  array{
     *     slug?: string|null,
     *     title: string,
     *     summary?: string|null,
     *     content_markdown: string,
     *     kind: HelpArticleKind|string,
     *     video_url?: string|null,
     *     estimated_minutes?: int,
     *     target_routes?: array<int, string>|null,
     *     target_roles?: array<int, string>|null,
     *     required_feature?: string|null,
     *     no_phi_verified: bool,
     *     is_published: bool,
     *     sort_order?: int,
     * }  $data
     */
    public function handle(array $data, User $actor, ?HelpArticle $article = null): HelpArticle
    {
        if ($data['is_published'] && ! $data['no_phi_verified']) {
            throw ValidationException::withMessages([
                'noPhiVerified' => 'Debes confirmar la revisión Cero PHI (sin datos de clínicas ni pacientes) antes de publicar una guía.',
            ]);
        }

        $kind = $data['kind'] instanceof HelpArticleKind
            ? $data['kind']
            : HelpArticleKind::from($data['kind']);

        $rawSlug = trim((string) ($data['slug'] ?? ''));
        $slug = $rawSlug !== '' ? Str::slug($rawSlug) : Str::slug($data['title']);

        if ($slug === '') {
            $slug = 'guia-'.Str::lower(Str::random(6));
        }

        $routes = array_values(array_filter(
            array_map(static fn (string $r): string => trim($r), $data['target_routes'] ?? []),
            static fn (string $r): bool => $r !== '',
        ));

        $roles = array_values(array_filter(
            array_map(static fn (string $r): string => trim($r), $data['target_roles'] ?? []),
            static fn (string $r): bool => $r !== '',
        ));

        $requiredFeature = trim((string) ($data['required_feature'] ?? ''));
        $videoUrl = trim((string) ($data['video_url'] ?? ''));

        $attributes = [
            'slug' => Str::limit($slug, 120, ''),
            'title' => Str::limit(trim($data['title']), 180, ''),
            'summary' => isset($data['summary']) && trim((string) $data['summary']) !== ''
                ? Str::limit(trim((string) $data['summary']), 280, '')
                : null,
            'content_markdown' => trim($data['content_markdown']),
            'kind' => $kind,
            'video_url' => $videoUrl !== '' ? Str::limit($videoUrl, 255, '') : null,
            'estimated_minutes' => max(1, min(60, (int) ($data['estimated_minutes'] ?? 2))),
            'target_routes' => $routes === [] ? null : $routes,
            'target_roles' => $roles === [] ? null : $roles,
            'required_feature' => $requiredFeature !== '' ? $requiredFeature : null,
            'no_phi_verified' => $data['no_phi_verified'],
            'is_published' => $data['is_published'],
            'sort_order' => max(0, (int) ($data['sort_order'] ?? 100)),
        ];

        if ($article instanceof HelpArticle) {
            $article->forceFill($attributes)->save();
            $article = $article->refresh();
        } else {
            $attributes['created_by_user_id'] = $actor->id;
            $article = HelpArticle::query()->create($attributes);
        }

        $this->landlordAuditLog->handle(
            action: LandlordAuditAction::HelpArticleSave,
            auditable: $article,
            actor: $actor,
            metadata: [
                'slug' => $article->slug,
                'kind' => $article->kind->value,
                'is_published' => $article->is_published,
            ],
        );

        return $article;
    }
}
