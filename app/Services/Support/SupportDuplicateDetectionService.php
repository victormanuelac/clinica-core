<?php

declare(strict_types=1);

namespace App\Services\Support;

use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketStatus;
use App\Models\SupportTicket;

readonly class SupportDuplicateDetectionService
{
    /**
     * Detecta picos de tickets en las últimas 2 horas (>= 2 clínicas distintas con la misma categoría)
     * para sugerir declarar un incidente global en lugar de responder tickets repetidos.
     *
     * @return array<int, array{category: string, category_label: string, ticket_count: int, tenant_count: int}>
     */
    public function detectClusters(int $windowHours = 2, int $minTenants = 2): array
    {
        $recent = SupportTicket::withoutGlobalScopes()
            ->where('created_at', '>=', now()->utc()->subHours($windowHours))
            ->whereNotIn('status', [SupportTicketStatus::Resolved->value, SupportTicketStatus::Closed->value])
            ->get(['category', 'tenant_id']);

        $grouped = [];

        foreach ($recent as $ticket) {
            $key = $ticket->category->value;

            if (! isset($grouped[$key])) {
                $grouped[$key] = ['tickets' => 0, 'tenants' => []];
            }

            $grouped[$key]['tickets']++;
            $grouped[$key]['tenants'][$ticket->tenant_id] = true;
        }

        $clusters = [];

        foreach ($grouped as $categoryKey => $counts) {
            $tenantCount = count($counts['tenants']);

            if ($tenantCount >= $minTenants) {
                $enum = SupportTicketCategory::from($categoryKey);
                $clusters[] = [
                    'category' => $categoryKey,
                    'category_label' => $enum->label(),
                    'ticket_count' => $counts['tickets'],
                    'tenant_count' => $tenantCount,
                ];
            }
        }

        return $clusters;
    }
}
