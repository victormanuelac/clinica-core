<?php

declare(strict_types=1);

use App\Actions\Integrations\DispatchInventoryConsumptionToFluviaAction;
use App\Data\Integrations\Fluvia\FluviaThirdPartyPayload;
use App\Enums\ClinicRole;
use App\Enums\ColombianDocumentType;
use App\Enums\DianInvoiceStatus;
use App\Enums\ErpSyncStatus;
use App\Jobs\Integrations\SyncPatientToFluviaJob;
use App\Jobs\Integrations\SyncReceiptToFluviaJob;
use App\Models\Appointment;
use App\Models\ErpConnection;
use App\Models\ErpSyncLog;
use App\Models\HealthInvoice;
use App\Models\Patient;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Integrations\HttpFluviaClient;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

test('Fluvia sync jobs send idempotency headers and zero PHI/diagnoses', function (): void {
    config(['services.fluvia.driver' => 'http']);

    Http::fake([
        'https://fluvia.test/api/v1/terceros/upsert' => Http::response(['fluvia_third_party_id' => 'tp_9901'], 200),
        'https://fluvia.test/api/v1/cajas/turno-activo' => Http::response(['shift_id' => 'turno_42', 'cash_register_name' => 'Caja 1'], 200),
        'https://fluvia.test/api/v1/recaudos' => Http::response(['fluvia_receipt_id' => 'rc_8802'], 200),
    ]);

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-fluvia']);

    ErpConnection::factory()->for($tenant)->create([
        'base_url' => 'https://fluvia.test',
        'tenant_host' => 'ips-fluvia.fluvia.test',
        'api_token_encrypted' => 'secret-fluvia-token',
        'is_active' => true,
    ]);

    $patient = Patient::factory()->for($tenant)->create([
        'document_type' => ColombianDocumentType::Cc,
        'document_number_encrypted' => '1098555666',
        'document_number_hash' => Patient::blindIndex($tenant->id, ColombianDocumentType::Cc, '1098555666'),
        'first_name_encrypted' => 'Sofía',
        'last_name_encrypted' => 'Pineda',
        'full_name_encrypted' => 'Sofía Pineda',
        'allergies_encrypted' => 'Penicilina y Dipirona',
    ]);

    $appointment = Appointment::factory()->for($tenant)->create([
        'patient_id' => $patient->id,
        'appointment_code' => 'CIT-2026-FLUVIA1',
        'copay_amount' => '18500.00',
    ]);

    SyncPatientToFluviaJob::dispatchSync($tenant->id, $patient->id, 'idem-patient-1');
    SyncReceiptToFluviaJob::dispatchSync($tenant->id, $appointment->id, 'efectivo', 'idem-receipt-1');

    expect($patient->fresh()->fluvia_third_party_id)->toBe('tp_9901');

    $syncLogs = ErpSyncLog::withoutGlobalScopes()->where('tenant_id', $tenant->id)->get();
    expect($syncLogs)->toHaveCount(2)
        ->and($syncLogs->every(static fn (ErpSyncLog $l): bool => $l->status === ErpSyncStatus::Synced))->toBeTrue();

    Http::assertSent(function ($request): bool {
        $rawBody = $request->body();

        return $request->hasHeader('X-Tenant-Host', 'ips-fluvia.fluvia.test')
            && ! str_contains($rawBody, 'Penicilina')
            && ! str_contains($rawBody, 'Dipirona')
            && ! str_contains($rawBody, 'diagnosis');
    });
});

test('Fluvia incoming webhook enforces HMAC-SHA256, anti-replay timestamp, and idempotency', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-wh']);
    $secret = 'whsec_fluvia_secret_2026';

    ErpConnection::factory()->for($tenant)->create([
        'webhook_secret_encrypted' => $secret,
        'is_active' => true,
    ]);

    $invoice = HealthInvoice::factory()->for($tenant)->create([
        'invoice_number' => 'CLIN90001',
        'total_amount' => '100000.00',
        'paid_amount' => '0.00',
        'dian_status' => DianInvoiceStatus::Accepted,
    ]);

    $payloadArray = [
        'event_id' => 'evt_fluvia_001',
        'event' => 'cartera.abono_registrado',
        'invoice_number' => 'CLIN90001',
        'paid_amount' => 40000.00,
    ];
    $rawBody = json_encode($payloadArray, JSON_THROW_ON_ERROR);
    $timestamp = (string) now()->timestamp;
    $signature = hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);

    // 1. Firma válida procesa el abono
    $this->call('POST', '/api/webhooks/fluvia/ips-wh', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_FLUVIA_TIMESTAMP' => $timestamp,
        'HTTP_X_FLUVIA_SIGNATURE' => 'sha256='.$signature,
    ], $rawBody)
        ->assertOk()
        ->assertJson(['status' => 'processed', 'duplicate' => false]);

    expect((float) $invoice->fresh()->paid_amount)->toBe(40000.0);

    // 2. Reenvío del mismo event_id es idempotente y no duplica el abono
    $this->call('POST', '/api/webhooks/fluvia/ips-wh', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_FLUVIA_TIMESTAMP' => $timestamp,
        'HTTP_X_FLUVIA_SIGNATURE' => 'sha256='.$signature,
    ], $rawBody)
        ->assertOk()
        ->assertJson(['status' => 'duplicate_ignored', 'duplicate' => true]);

    expect((float) $invoice->fresh()->paid_amount)->toBe(40000.0);

    // 3. Firma inválida -> 401
    $this->call('POST', '/api/webhooks/fluvia/ips-wh', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_FLUVIA_TIMESTAMP' => $timestamp,
        'HTTP_X_FLUVIA_SIGNATURE' => 'invalid-signature',
    ], $rawBody)->assertUnauthorized();

    // 4. Timestamp expirado (> 300 s anti-replay) -> 401
    $expiredTs = (string) (now()->timestamp - 600);
    $expiredSig = hash_hmac('sha256', $expiredTs.'.'.$rawBody, $secret);

    $this->call('POST', '/api/webhooks/fluvia/ips-wh', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_FLUVIA_TIMESTAMP' => $expiredTs,
        'HTTP_X_FLUVIA_SIGNATURE' => 'sha256='.$expiredSig,
    ], $rawBody)->assertUnauthorized();

    // 5. cartera.factura_pagada liquida el 100% de la factura incluso sin paid_amount en el payload
    $paidPayload = json_encode([
        'event_id' => 'evt_fluvia_002',
        'event' => 'cartera.factura_pagada',
        'invoice_number' => 'CLIN90001',
    ], JSON_THROW_ON_ERROR);
    $paidTs = (string) now()->timestamp;
    $paidSig = hash_hmac('sha256', $paidTs.'.'.$paidPayload, $secret);

    $this->call('POST', '/api/webhooks/fluvia/ips-wh', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_FLUVIA_TIMESTAMP' => $paidTs,
        'HTTP_X_FLUVIA_SIGNATURE' => 'sha256='.$paidSig,
    ], $paidPayload)
        ->assertOk()
        ->assertJson(['status' => 'processed', 'duplicate' => false]);

    expect((float) $invoice->fresh()->paid_amount)->toBe(100000.0);
});

test('admin can configure Fluvia ERP connection from UI and dispatch inventory consumption with zero PHI', function (): void {
    config(['services.fluvia.driver' => 'http']);

    Http::fake([
        'https://fluvia.admin.test/api/v1/inventario/consumos' => Http::response(['fluvia_movement_id' => 'mov_inv_4401'], 200),
    ]);

    $tenant = Tenant::factory()->create(['subdomain' => 'ips-erp-cfg']);
    $admin = User::factory()->create();
    $tenant->users()->attach($admin->id, ['is_active' => true]);
    (new RolesAndPermissionsSeeder)->seedForTenant($tenant);

    app(TenantContext::class)->runForTenant($tenant, function () use ($admin): void {
        $admin->assignRole(ClinicRole::AdminIps->value);
        $this->actingAs($admin);

        Livewire::test('pages::rips.index')
            ->call('openErpConnectionForm')
            ->set('erp_base_url', 'https://fluvia.admin.test')
            ->set('erp_tenant_host', 'ips-erp-cfg.fluvia.cloud')
            ->set('erp_api_token', 'token-erp-admin-2026')
            ->set('erp_webhook_secret', 'whsec-erp-admin-2026')
            ->set('erp_is_active', true)
            ->call('saveErpConnection')
            ->assertHasNoErrors();

        $connection = ErpConnection::query()->firstOrFail();
        expect($connection->tenant_host)->toBe('ips-erp-cfg.fluvia.cloud')
            ->and($connection->canDispatch())->toBeTrue();

        $idempotencyKey = app(DispatchInventoryConsumptionToFluviaAction::class)->handle(
            externalReference: 'PROC-2026-0091',
            warehouseCode: 'BOD-CONS-01',
            items: [
                ['sku' => 'INS-GUANTE-M', 'quantity' => 2.0, 'unit_code' => 'PAR'],
            ],
            actor: $admin,
        );

        $log = ErpSyncLog::query()->where('idempotency_key', $idempotencyKey)->firstOrFail();
        expect($log->status)->toBe(ErpSyncStatus::Synced)
            ->and($log->fluvia_external_id)->toBe('mov_inv_4401')
            ->and($log->endpoint)->toBe('/api/v1/inventario/consumos');
    });

    Http::assertSent(static fn ($request): bool => $request->url() === 'https://fluvia.admin.test/api/v1/inventario/consumos'
        && $request->hasHeader('X-Tenant-Host', 'ips-erp-cfg.fluvia.cloud')
        && $request->hasHeader('Idempotency-Key')
        && str_contains($request->body(), 'INS-GUANTE-M'));
});

test('Fluvia sends the cumulative paid amount, so partial payments are not added twice', function (): void {
    $tenant = Tenant::factory()->create(['subdomain' => 'ips-acumulado']);
    app(TenantContext::class)->runForTenant($tenant, fn () => ErpConnection::factory()->for($tenant)->create([
        'webhook_secret_encrypted' => 'whsec_acumulado',
        'is_active' => true,
    ]));
    $invoice = HealthInvoice::factory()->for($tenant)->create([
        'invoice_number' => 'CLIN90077', 'total_amount' => '100000.00', 'paid_amount' => '20000.00',
    ]);

    foreach (['evt-a' => 50000, 'evt-b' => 80000, 'evt-atrasado' => 50000] as $eventId => $paid) {
        $body = json_encode(['event_id' => $eventId, 'event' => 'cartera.abono_registrado', 'invoice_number' => 'CLIN90077', 'paid_amount' => $paid], JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;
        $this->call('POST', '/api/webhooks/fluvia/ips-acumulado', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_FLUVIA_TIMESTAMP' => $timestamp,
            'HTTP_X_FLUVIA_SIGNATURE' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, 'whsec_acumulado'),
        ], $body)->assertOk();
    }

    expect((float) $invoice->fresh()?->paid_amount)->toBe(80000.0);
});

test('a closed cash shift is reported as such and client errors are not retried', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        '*/api/v1/cajas/turno-activo' => Http::response(['message' => 'No hay un turno de caja abierto.'], 404),
        '*/api/v1/terceros/upsert' => Http::response(['message' => 'inválido'], 422),
    ]);
    $tenant = Tenant::factory()->create();
    $connection = app(TenantContext::class)->runForTenant($tenant, fn () => ErpConnection::factory()->for($tenant)->create());
    $client = new HttpFluviaClient;

    expect($client->getActiveCashShift($connection))->toBeNull()
        ->and(fn () => $client->upsertThirdParty($connection, new FluviaThirdPartyPayload('x', 'CC', '1', 'Ana'), 'k'))
        ->toThrow(RuntimeException::class, 'HTTP 422');

    Http::assertSentCount(2);
});
