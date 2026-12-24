<?php

declare(strict_types=1);

use App\Actions\Landlord\CreateTenantFromLandlordAction;
use App\Actions\Landlord\EmitSaasInvoiceAction;
use App\Actions\Landlord\EvaluateSaasBillingLifecycleAction;
use App\Actions\Landlord\ReconcileFluviaSaasInvoicesAction;
use App\Actions\Landlord\SaveLandlordBillingConnectionAction;
use App\Actions\Landlord\TransitionTenantStatusAction;
use App\Enums\BillingCycle;
use App\Enums\BillingMode;
use App\Enums\LandlordRole;
use App\Enums\SaasInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Jobs\Landlord\EmitSaasInvoiceToFluviaJob;
use App\Models\SaasInvoice;
use App\Models\SaasPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\SaasPlansSeeder;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'tenancy.base_domain' => 'clinica.test',
        'tenancy.central_domains' => ['localhost', '127.0.0.1', 'clinica.test'],
        'tenancy.landlord_require_mfa' => false,
        'services.fluvia_saas.driver' => 'http',
    ]);
});

test('Fluvia SaaS invoice emission, HMAC webhook payment activation/reactivation, anti-replay, and deduplication work end-to-end', function (): void {
    (new SaasPlansSeeder)->run();
    $pro = SaasPlan::query()->where('code', 'pro')->firstOrFail();

    $superadmin = User::factory()->create();
    $superadmin->landlord_role = LandlordRole::SuperAdmin;
    $superadmin->save();

    app(SaveLandlordBillingConnectionAction::class)->handle([
        'base_url' => 'https://operador.fluvia.test',
        'tenant_host' => 'operador.fluvia.test',
        'api_token' => 'sanctum-saas-token',
        'webhook_secret' => 'whsec-saas-secret-999',
        'emit_days_before_cutoff' => 5,
        'default_payment_days' => 5,
        'is_active' => true,
    ], $superadmin);

    Http::fake([
        'https://operador.fluvia.test/api/v1/terceros/upsert' => Http::response(['fluvia_third_party_id' => 'FLV-CLI-0077'], 200),
        'https://operador.fluvia.test/api/v1/documentos-venta/sincronizar' => Http::response([
            'fluvia_document_id' => 'FLV-DOC-9001',
            'invoice_number' => 'FV-SAAS-9001',
            'pdf_url' => 'https://operador.fluvia.test/ventas/9001/pdf',
        ], 200),
    ]);

    // Alta en modo pending_payment -> tenant nace suspendido por billing hasta pago en Fluvia
    Http::fake([
        'https://operador.fluvia.test/api/v1/terceros/upsert' => Http::response(['fluvia_third_party_id' => 'FLV-MORA-CLI'], 200),
        'https://operador.fluvia.test/api/v1/documentos-venta/FLV-MORA-10/estado' => Http::response([
            'status' => 'paid',
            'paid_amount' => 189000.0,
            'payment_reference' => 'BANCOLOMBIA-5512',
        ], 200),
    ]);

    $created = app(CreateTenantFromLandlordAction::class)->handle([
        'name' => 'Clínica Pago Fluvia IPS',
        'nit' => '901222333-4',
        'subdomain' => 'pagofluvia',
        'billing_email' => 'pagos@pagofluvia.test',
        'saas_plan_id' => $pro->id,
        'billing_cycle' => BillingCycle::Monthly,
        'billing_mode' => BillingMode::FluviaAuto,
        'activation_mode' => 'pending_payment',
        'admin_name' => 'Admin Pago',
        'admin_email' => 'admin@pagofluvia.test',
    ], $superadmin);

    $tenant = $created['tenant'];
    expect($tenant->status)->toBe(TenantStatus::Suspended)
        ->and($tenant->suspended_by_billing)->toBeTrue();

    // Emitir factura SaaS y sincronizar hacia Fluvia
    $invoice = app(EmitSaasInvoiceAction::class)->handle($tenant, $superadmin);
    EmitSaasInvoiceToFluviaJob::dispatchSync($invoice->id);

    $invoice->refresh();
    expect($invoice->fluvia_invoice_id)->toBe('FLV-DOC-9001')
        ->and($invoice->invoice_number)->toBe('FV-SAAS-9001')
        ->and($invoice->sync_status)->toBe('synced');

    // Webhook con firma inválida -> 401
    $ts = (string) now()->getTimestamp();
    $payloadArr = [
        'event_id' => 'evt-saas-paid-001',
        'event' => 'cartera.factura_pagada',
        'invoice_number' => 'FV-SAAS-9001',
        'payment_reference' => 'PSE-88441',
    ];
    $rawBody = json_encode($payloadArr, JSON_THROW_ON_ERROR);

    $this->postJson('http://clinica.test/api/webhooks/fluvia-saas', $payloadArr, [
        'X-Fluvia-Timestamp' => $ts,
        'X-Fluvia-Webhook-Signature' => 'sha256=invalida',
    ])->assertUnauthorized();

    // Webhook expirado (>300s) -> 401 anti-replay
    $expiredTs = (string) now()->subSeconds(400)->getTimestamp();
    $expiredSig = hash_hmac('sha256', $expiredTs.'.'.$rawBody, 'whsec-saas-secret-999');

    $this->call('POST', 'http://clinica.test/api/webhooks/fluvia-saas', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_FLUVIA_TIMESTAMP' => $expiredTs,
        'HTTP_X_FLUVIA_WEBHOOK_SIGNATURE' => 'sha256='.$expiredSig,
    ], $rawBody)->assertUnauthorized();

    // Webhook válido con cabecera estándar de Fluvia (X-Fluvia-Webhook-Signature) -> activa tenant automáticamente
    $validSig = hash_hmac('sha256', $ts.'.'.$rawBody, 'whsec-saas-secret-999');

    $this->call('POST', 'http://clinica.test/api/webhooks/fluvia-saas', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_FLUVIA_TIMESTAMP' => $ts,
        'HTTP_X_FLUVIA_WEBHOOK_SIGNATURE' => 'sha256='.$validSig,
    ], $rawBody)
        ->assertOk()
        ->assertJson(['status' => 'processed', 'duplicate' => false]);

    $tenant->refresh();
    $invoice->refresh();

    expect($invoice->status)->toBe(SaasInvoiceStatus::Paid)
        ->and($invoice->paid_cop)->toBe('490000.00')
        ->and($tenant->status)->toBe(TenantStatus::Active)
        ->and($tenant->is_active)->toBeTrue()
        ->and($tenant->suspended_by_billing)->toBeFalse();

    // Reenvío del mismo event_id -> deduplicado limpiamente
    $this->call('POST', 'http://clinica.test/api/webhooks/fluvia-saas', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_FLUVIA_TIMESTAMP' => $ts,
        'HTTP_X_FLUVIA_WEBHOOK_SIGNATURE' => 'sha256='.$validSig,
    ], $rawBody)
        ->assertOk()
        ->assertJson(['status' => 'duplicate_ignored', 'duplicate' => true]);
});

test('billing lifecycle enters grace period, auto-suspends on expiry, respects manual suspension, and reconciles against Fluvia', function (): void {
    (new SaasPlansSeeder)->run();
    $starter = SaasPlan::query()->where('code', 'starter')->firstOrFail();

    $superadmin = User::factory()->create();
    $superadmin->landlord_role = LandlordRole::SuperAdmin;
    $superadmin->save();

    app(SaveLandlordBillingConnectionAction::class)->handle([
        'base_url' => 'https://operador.fluvia.test',
        'tenant_host' => 'operador.fluvia.test',
        'api_token' => 'sanctum-saas-token',
        'webhook_secret' => 'whsec-saas-secret-999',
        'is_active' => true,
    ], $superadmin);

    Http::fake([
        'https://operador.fluvia.test/api/v1/terceros/upsert' => Http::response(['fluvia_third_party_id' => 'FLV-MORA-CLI'], 200),
        'https://operador.fluvia.test/api/v1/documentos-venta/FLV-MORA-10/estado' => Http::response([
            'status' => 'paid',
            'paid_amount' => 189000.0,
            'payment_reference' => 'BANCOLOMBIA-5512',
        ], 200),
    ]);

    $created = app(CreateTenantFromLandlordAction::class)->handle([
        'name' => 'Clínica Mora Test',
        'nit' => '901444555-6',
        'subdomain' => 'moratest',
        'saas_plan_id' => $starter->id,
        'billing_cycle' => BillingCycle::Monthly,
        'billing_mode' => BillingMode::FluviaAuto,
        'activation_mode' => 'immediate',
        'grace_days_override' => 5,
        'admin_name' => 'Admin Mora',
        'admin_email' => 'admin@moratest.test',
    ], $superadmin);

    $tenant = $created['tenant'];
    $sub = $created['subscription'];

    $invoice = SaasInvoice::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_subscription_id' => $sub->id,
        'saas_plan_id' => $starter->id,
        'fluvia_invoice_id' => 'FLV-MORA-10',
        'invoice_number' => 'FV-SAAS-0010',
        'due_date' => '2026-12-10',
        'total_cop' => '189000.00',
        'paid_cop' => '0.00',
        'status' => SaasInvoiceStatus::Issued,
    ]);

    // Día 2026-12-12 (2 días después de vencimiento, dentro de 5 días de gracia) -> entra en past_due SIN suspender aún
    $cycleAction = app(EvaluateSaasBillingLifecycleAction::class);
    $step1 = $cycleAction->handle(CarbonImmutable::parse('2026-12-12 06:00:00', 'UTC'));

    expect($step1['entered_grace'])->toBe(1)
        ->and($step1['auto_suspended'])->toBe(0)
        ->and($sub->fresh()?->status)->toBe(SubscriptionStatus::PastDue)
        ->and($tenant->fresh()?->status)->toBe(TenantStatus::Active);

    // Día 2026-12-17 (gracia vencida el 2026-12-15) -> auto-suspensión con suspended_by_billing = true
    $step2 = $cycleAction->handle(CarbonImmutable::parse('2026-12-17 06:00:00', 'UTC'));

    expect($step2['auto_suspended'])->toBe(1)
        ->and($tenant->fresh()?->status)->toBe(TenantStatus::Suspended)
        ->and($tenant->fresh()?->suspended_by_billing)->toBeTrue();

    // Reconciliación nocturna detecta que en Fluvia ya se pagó -> reactiva automáticamente
    $reconciled = app(ReconcileFluviaSaasInvoicesAction::class)->handle();

    expect($reconciled['settled'])->toBe(1)
        ->and($invoice->fresh()?->status)->toBe(SaasInvoiceStatus::Paid)
        ->and($tenant->fresh()?->status)->toBe(TenantStatus::Active);

    // Suspensión administrativa MANUAL (suspended_by_billing = false) NO debe revertirse por pago en Fluvia
    app(TransitionTenantStatusAction::class)->handle($tenant, TenantStatus::Suspended, $superadmin, 'Orden legal', byBilling: false);

    $invoice2 = SaasInvoice::factory()->create([
        'tenant_id' => $tenant->id,
        'tenant_subscription_id' => $sub->id,
        'saas_plan_id' => $starter->id,
        'fluvia_invoice_id' => 'FLV-MORA-11',
        'invoice_number' => 'FV-SAAS-0011',
        'total_cop' => '189000.00',
        'status' => SaasInvoiceStatus::Issued,
    ]);

    $this->actingAs($superadmin);

    Livewire::test('pages::landlord.billing.index')
        ->call('confirmManualPayment', $invoice2->id);

    expect($invoice2->fresh()?->status)->toBe(SaasInvoiceStatus::Paid)
        ->and($tenant->fresh()?->status)->toBe(TenantStatus::Suspended);
});
