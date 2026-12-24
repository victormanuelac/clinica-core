<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Models\HelpArticle;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Tenancy\TenantFeatureService;
use Illuminate\Support\Collection;

readonly class ContextualHelpService
{
    public function __construct(
        private TenantFeatureService $featureService,
    ) {}

    /**
     * Guías y micro-capacitaciones publicadas filtradas por rol Spatie y plan SaaS del tenant.
     * Si se pasa $routeName, prioriza las que aplican a la pantalla actual.
     *
     * @return Collection<int, HelpArticle>
     */
    public function forContext(
        Tenant $tenant,
        User $user,
        ?string $routeName = null,
        string $search = '',
        bool $onlyRouteMatches = false,
    ): Collection {
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($tenant->id);
        $user->unsetRelation('roles');

        try {
            $userRoles = $user->getRoleNames()->all();
        } finally {
            setPermissionsTeamId($previousTeamId);
        }

        $query = HelpArticle::query()
            ->where('is_published', true)
            ->where('no_phi_verified', true)
            ->orderBy('sort_order')
            ->orderBy('id');

        if (trim($search) !== '') {
            $term = '%'.trim($search).'%';
            $query->where(static function ($builder) use ($term): void {
                $builder->where('title', 'like', $term)
                    ->orWhere('summary', 'like', $term)
                    ->orWhere('content_markdown', 'like', $term);
            });
        }

        $articles = $query->get()->filter(function (HelpArticle $article) use ($tenant, $userRoles): bool {
            if ($article->required_feature !== null && $article->required_feature !== '') {
                if (! $this->featureService->hasFeature($tenant, $article->required_feature)) {
                    return false;
                }
            }

            $targetRoles = $article->target_roles ?? [];

            if ($targetRoles !== [] && array_intersect($targetRoles, $userRoles) === []) {
                return false;
            }

            return true;
        });

        if ($routeName === null || trim($routeName) === '') {
            return $articles->values();
        }

        $normalizedRoute = trim($routeName);

        $matches = $articles->filter(static function (HelpArticle $article) use ($normalizedRoute): bool {
            $routes = $article->target_routes ?? [];

            return $routes !== [] && in_array($normalizedRoute, $routes, true);
        });

        if ($onlyRouteMatches) {
            return $matches->isNotEmpty() ? $matches->values() : $articles->take(3)->values();
        }

        $others = $articles->reject(static fn (HelpArticle $article): bool => $matches->contains('id', $article->id));

        return $matches->concat($others)->values();
    }
}
