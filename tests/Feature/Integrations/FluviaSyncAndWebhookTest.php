<?php

declare(strict_types=1);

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
use Illuminate\Support\Facades\Http;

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
        'HTTP_X_FLUVIA_SIGNATURE' => $expiredSig,
    ], $rawBody)->assertUnauthorized();
});
