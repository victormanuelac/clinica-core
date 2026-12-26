<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TenantStatus;
use Carbon\CarbonImmutable;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $name
 * @property string $nit
 * @property string|null $reps_code
 * @property string $subdomain
 * @property string $timezone
 * @property bool $visit_fee_includes_medications
 * @property TenantStatus $status
 * @property string|null $fluvia_tenant_host
 * @property string|null $fluvia_api_token_encrypted
 * @property string|null $fluvia_webhook_secret_encrypted
 * @property bool $is_active
 * @property bool $suspended_by_billing
 * @property string|null $contact_name
 * @property string|null $contact_email
 * @property string|null $billing_email
 * @property string|null $contact_phone
 * @property string|null $city
 * @property CarbonImmutable|null $suspended_at
 * @property string|null $suspension_reason
 * @property CarbonImmutable|null $archived_at
 * @property string|null $internal_notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'name',
    'nit',
    'reps_code',
    'subdomain',
    'timezone',
    'visit_fee_includes_medications',
    'status',
    'fluvia_tenant_host',
    'fluvia_api_token_encrypted',
    'fluvia_webhook_secret_encrypted',
    'is_active',
    'suspended_by_billing',
    'contact_name',
    'contact_email',
    'billing_email',
    'contact_phone',
    'city',
    'suspended_at',
    'suspension_reason',
    'archived_at',
    'internal_notes',
])]
#[Hidden([
    'fluvia_api_token_encrypted',
    'fluvia_webhook_secret_encrypted',
])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'visit_fee_includes_medications' => 'boolean',
            'is_active' => 'boolean',
            'suspended_by_billing' => 'boolean',
            'suspended_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
            'fluvia_api_token_encrypted' => 'encrypted',
            'fluvia_webhook_secret_encrypted' => 'encrypted',
        ];
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'tenant_user')
            ->withPivot('is_active')
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function activeUsers(): BelongsToMany
    {
        return $this->users()->wherePivot('is_active', true);
    }

    /**
     * @return HasMany<TenantSubscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(TenantSubscription::class)->latest('id');
    }

    /**
     * @return HasOne<TenantSubscription, $this>
     */
    public function currentSubscription(): HasOne
    {
        return $this->hasOne(TenantSubscription::class)->latestOfMany('id');
    }

    /**
     * @return HasOne<ErpConnection, $this>
     */
    public function erpConnection(): HasOne
    {
        return $this->hasOne(ErpConnection::class)->withoutGlobalScopes();
    }

    /**
     * @return HasMany<SaasInvoice, $this>
     */
    public function saasInvoices(): HasMany
    {
        return $this->hasMany(SaasInvoice::class)->latest('id');
    }

    /**
     * @return HasMany<LandlordAuditLog, $this>
     */
    public function landlordAuditLogs(): HasMany
    {
        return $this->hasMany(LandlordAuditLog::class, 'target_tenant_id')->latest('occurred_at');
    }

    /**
     * Verifica si el tenant está 100% libre de registros clínicos o fiscales (Res. 1995/1999).
     */
    public function canBeHardDeleted(): bool
    {
        $hasPatients = DB::table('patients')->where('tenant_id', $this->id)->exists();
        $hasEncounters = DB::table('clinical_encounters')->where('tenant_id', $this->id)->exists();
        $hasInvoices = DB::table('health_invoices')->where('tenant_id', $this->id)->exists();
        $hasRips = DB::table('rips_transmissions')->where('tenant_id', $this->id)->exists();
        $hasAuditLogs = DB::table('audit_logs')->where('tenant_id', $this->id)->exists();
        $hasSaasInvoices = DB::table('saas_invoices')->where('tenant_id', $this->id)->exists();

        return ! $hasPatients && ! $hasEncounters && ! $hasInvoices && ! $hasRips && ! $hasAuditLogs && ! $hasSaasInvoices;
    }

    public function portalUrl(): string
    {
        $baseDomain = (string) config('tenancy.base_domain', 'localhost');
        $appUrl = (string) config('app.url', 'http://localhost');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME) ?: 'https';
        $port = parse_url($appUrl, PHP_URL_PORT);

        return sprintf(
            '%s://%s.%s%s',
            $scheme,
            $this->subdomain,
            $baseDomain,
            $port !== null ? ':'.$port : '',
        );
    }

    /**
     * @param  Builder<Tenant>  $query
     * @return Builder<Tenant>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
