<?php

declare(strict_types=1);

use App\Http\Controllers\Clinical\ClinicalDocumentController;
use App\Http\Controllers\Integrations\GoogleCalendarOAuthController;
use App\Http\Controllers\Rips\RipsPackageController;
use App\Http\Controllers\Support\PlatformStatusController;
use App\Http\Controllers\Support\SensitiveSupportVerificationController;
use App\Http\Controllers\Support\SupportAttachmentController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::get('verificar/{token}', [ClinicalDocumentController::class, 'verify'])
    ->middleware('throttle:60,1')
    ->name('clinical-documents.verify');

Route::get('estado', [PlatformStatusController::class, 'show'])
    ->name('status.index');

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});

Route::middleware(['auth', 'verified', 'tenant:required'])->group(function (): void {
    Route::livewire('agenda', 'pages::agenda.index')->name('agenda.index');
    Route::livewire('agenda/general', 'pages::agenda.general')->name('agenda.general');
    Route::livewire('agenda/ajustes', 'pages::agenda.settings')->name('agenda.settings');
    Route::livewire('consultorios', 'pages::consulting-rooms.index')->name('consulting-rooms.index');
    Route::livewire('medicos', 'pages::professionals.index')->name('professionals.index');
    Route::livewire('usuarios', 'pages::users.index')->name('users.index');
    Route::livewire('especialistas', 'pages::specialists.index')
        ->middleware('feature:visiting_specialists')
        ->name('specialists.index');
    Route::livewire('hce', 'pages::hce.index')->name('hce.index');
    Route::livewire('hce/paciente/{patient:uuid}', 'pages::hce.overview')->name('hce.overview');
    Route::livewire('hce/{encounter}', 'pages::hce.show')->name('hce.show');
    Route::get('hce/{encounter}/documentos/{type}/pdf', [ClinicalDocumentController::class, 'download'])
        ->name('clinical-documents.download');
    Route::get('hce/{encounter}/documentos/{type}/imprimir', [ClinicalDocumentController::class, 'printView'])
        ->name('clinical-documents.print');
    Route::livewire('pacientes', 'pages::patients.index')->name('patients.index');
    Route::livewire('contratos', 'pages::contracts.index')->name('contracts.index');
    Route::livewire('catalogos', 'pages::catalogs.index')->name('catalogs.index');
    Route::livewire('rips', 'pages::rips.index')
        ->middleware('feature:rips_muv')
        ->name('rips.index');
    Route::get('rips/{transmission}/paquete-zip', [RipsPackageController::class, 'download'])
        ->middleware('feature:rips_muv')
        ->name('rips.package.download');
    Route::livewire('auditoria', 'pages::audit.index')->name('audit.index');
    Route::livewire('soporte', 'pages::support.index')->name('support.index');
    Route::get('soporte/adjuntos/{attachment}', [SupportAttachmentController::class, 'downloadTenant'])
        ->name('support.attachments.download');
    Route::get('soporte/verificar-solicitud/{token}', SensitiveSupportVerificationController::class)
        ->name('support.sensitive.verify');

    Route::get('integraciones/google-calendar/conectar', [GoogleCalendarOAuthController::class, 'redirect'])
        ->middleware('feature:google_calendar')
        ->name('integrations.google-calendar.redirect');
    Route::get('integraciones/google-calendar/callback', [GoogleCalendarOAuthController::class, 'callback'])
        ->middleware('feature:google_calendar')
        ->name('integrations.google-calendar.callback');
});

require __DIR__.'/landlord.php';
require __DIR__.'/settings.php';
