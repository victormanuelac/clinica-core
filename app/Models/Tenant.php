<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $nit
 * @property string|null $reps_code
 * @property string $subdomain
 * @property string $timezone
 * @property string|null $fluvia_tenant_host
 * @property string|null $fluvia_api_token_encrypted
 * @property string|null $fluvia_webhook_secret_encrypted
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'name',
    'nit',
    'reps_code',
    'subdomain',
    'timezone',
    'fluvia_tenant_host',
    'fluvia_api_token_encrypted',
    'fluvia_webhook_secret_encrypted',
    'is_active',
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
            'is_active' => 'boolean',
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
     * @param  Builder<Tenant>  $query
     * @return Builder<Tenant>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
