<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Audit\RecordAuditLogAction;
use App\Contracts\Clinical\ClinicalDocumentPdfRendererInterface;
use App\Contracts\Integrations\FluviaClientInterface;
use App\Contracts\Integrations\GoogleCalendarClientInterface;
use App\Contracts\Landlord\FluviaSaasBillingClientInterface;
use App\Contracts\Rips\DianHealthInvoiceClientInterface;
use App\Contracts\Rips\MuvClientInterface;
use App\Contracts\Support\SupportChannelClientInterface;
use App\Enums\AuditAction;
use App\Models\User;
use App\Services\Clinical\DompdfClinicalPdfRenderer;
use App\Services\Integrations\HttpFluviaClient;
use App\Services\Integrations\HttpGoogleCalendarClient;
use App\Services\Integrations\NullFluviaClient;
use App\Services\Integrations\NullGoogleCalendarClient;
use App\Services\Landlord\HttpFluviaSaasBillingClient;
use App\Services\Landlord\NullFluviaSaasBillingClient;
use App\Services\Rips\HttpDianHealthInvoiceClient;
use App\Services\Rips\HttpMuvClient;
use App\Services\Rips\NullDianHealthInvoiceClient;
use App\Services\Rips\NullMuvClient;
use App\Services\Support\HttpSupportChannelClient;
use App\Services\Support\NullSupportChannelClient;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->bind(ClinicalDocumentPdfRendererInterface::class, DompdfClinicalPdfRenderer::class);
        $this->app->bind(GoogleCalendarClientInterface::class, function ($app): GoogleCalendarClientInterface {
            return config('services.google_calendar.driver') === 'http'
                ? $app->make(HttpGoogleCalendarClient::class)
                : $app->make(NullGoogleCalendarClient::class);
        });
        $this->app->bind(FluviaClientInterface::class, function ($app): FluviaClientInterface {
            return config('services.fluvia.driver') === 'http'
                ? $app->make(HttpFluviaClient::class)
                : $app->make(NullFluviaClient::class);
        });
        $this->app->bind(FluviaSaasBillingClientInterface::class, function ($app): FluviaSaasBillingClientInterface {
            return config('services.fluvia_saas.driver') === 'http'
                ? $app->make(HttpFluviaSaasBillingClient::class)
                : $app->make(NullFluviaSaasBillingClient::class);
        });
        $this->app->bind(DianHealthInvoiceClientInterface::class, function ($app): DianHealthInvoiceClientInterface {
            return config('services.dian.driver') === 'http'
                ? $app->make(HttpDianHealthInvoiceClient::class)
                : $app->make(NullDianHealthInvoiceClient::class);
        });
        $this->app->bind(MuvClientInterface::class, function ($app): MuvClientInterface {
            return config('services.muv.driver') === 'http'
                ? $app->make(HttpMuvClient::class)
                : $app->make(NullMuvClient::class);
        });
        $this->app->bind(SupportChannelClientInterface::class, function ($app): SupportChannelClientInterface {
            return config('services.support_channels.driver') === 'http'
                ? $app->make(HttpSupportChannelClient::class)
                : $app->make(NullSupportChannelClient::class);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        $trustedProxies = config('clinica.trusted_proxies');
        if (is_string($trustedProxies) && $trustedProxies !== '') {
            TrustProxies::at($trustedProxies === '*' ? '*' : array_map(trim(...), explode(',', $trustedProxies)));
        }

        Event::listen(Login::class, function (Login $event): void {
            $tenantId = $this->app->make(TenantContext::class)->id();

            if ($tenantId === null || ! $event->user instanceof User) {
                return;
            }

            $this->app->make(RecordAuditLogAction::class)->handle(
                action: AuditAction::Login,
                auditable: $event->user,
                actor: $event->user,
                metadata: [
                    'guard' => $event->guard,
                    'remember' => $event->remember,
                ],
                tenantId: $tenantId,
            );
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
