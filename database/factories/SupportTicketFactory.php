<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SupportTicketCategory;
use App\Enums\SupportTicketPriority;
use App\Enums\SupportTicketSource;
use App\Enums\SupportTicketStatus;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SupportTicket>
 */
class SupportTicketFactory extends Factory
{
    protected $model = SupportTicket::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'requester_user_id' => User::factory(),
            'assigned_landlord_user_id' => null,
            'ticket_number' => sprintf('SUP-%s-%05d', now()->format('Y'), fake()->unique()->numberBetween(1, 99999)),
            'category' => SupportTicketCategory::RipsMuv,
            'priority' => SupportTicketPriority::Medium,
            'status' => SupportTicketStatus::Open,
            'source' => SupportTicketSource::InApp,
            'subject' => 'Consulta operativa de prueba',
            'context_route' => 'rips.index',
            'context_role' => 'AdminIps',
            'context_request_id' => 'req_'.fake()->uuid(),
            'context_browser' => 'Chrome / Linux',
            'first_response_due_at' => now()->utc()->addHours(8),
        ];
    }
}
