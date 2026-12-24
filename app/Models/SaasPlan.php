<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BillingCycle;
use Database\Factories\SaasPlanFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Catálogo de planes SaaS administrados desde el Landlord.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property string $price_monthly_cop
 * @property string|null $price_quarterly_cop
 * @property string|null $price_yearly_cop
 * @property string $currency
 * @property string|null $fluvia_item_code_monthly
 * @property string|null $fluvia_item_code_yearly
 * @property int $trial_days
 * @property int $grace_days
 * @property int|null $max_users
 * @property int|null $max_professionals
 * @property int|null $max_consulting_rooms
 * @property int|null $max_monthly_encounters
 * @property array<string, bool>|null $feature_flags
 * @property bool $is_active
 * @property bool $is_featured
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'code',
    'name',
    'description',
    'price_monthly_cop',
    'price_quarterly_cop',
    'price_yearly_cop',
    'currency',
    'fluvia_item_code_monthly',
    'fluvia_item_code_yearly',
    'trial_days',
    'grace_days',
    'max_users',
    'max_professionals',
    'max_consulting_rooms',
    'max_monthly_encounters',
    'feature_flags',
    'is_active',
    'is_featured',
    'sort_order',
])]
class SaasPlan extends Model
{
    /** @use HasFactory<SaasPlanFactory> */
    use HasFactory;

    /**
     * Catálogo canónico de feature flags modulares soportados por planes SaaS.
     *
     * @return array<string, string>
     */
    public static function availableFeatures(): array
    {
        return [
            'agenda_hce' => 'Agenda clínica y HCE 3 columnas',
            'patients_pdf_qr' => 'Pacientes, escáner cédula y PDF/QR',
            'rips_muv' => 'Motor FEV-RIPS 2026, DIAN y MUV/CUV',
            'visiting_specialists' => 'Especialistas visitantes y liquidación',
            'google_calendar' => 'Sincronización Google Calendar OAuth2',
            'fluvia_clinic_erp' => 'Integración Fluvia ERP clínico',
            'telemedicine' => 'Teleconsulta y Teleorientación (Res. 1644/2026)',
            'audit_export' => 'Exportación avanzada de auditoría',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_monthly_cop' => 'decimal:2',
            'price_quarterly_cop' => 'decimal:2',
            'price_yearly_cop' => 'decimal:2',
            'trial_days' => 'integer',
            'grace_days' => 'integer',
            'max_users' => 'integer',
            'max_professionals' => 'integer',
            'max_consulting_rooms' => 'integer',
            'max_monthly_encounters' => 'integer',
            'feature_flags' => 'array',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return HasMany<TenantSubscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(TenantSubscription::class);
    }

    public function priceForCycle(BillingCycle $cycle): string
    {
        return match ($cycle) {
            BillingCycle::Quarterly => $this->price_quarterly_cop ?? number_format(((float) $this->price_monthly_cop) * 3, 2, '.', ''),
            BillingCycle::Yearly => $this->price_yearly_cop ?? number_format(((float) $this->price_monthly_cop) * 12, 2, '.', ''),
            BillingCycle::Monthly, BillingCycle::Custom => $this->price_monthly_cop,
        };
    }

    public function hasFeature(string $feature): bool
    {
        return (bool) (($this->feature_flags ?? [])[$feature] ?? false);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
