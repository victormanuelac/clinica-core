<?php

declare(strict_types=1);

use App\Http\Controllers\Support\SupportAttachmentController;
use Illuminate\Support\Facades\Route;

Route::prefix('landlord')
    ->name('landlord.')
    ->middleware(['auth', 'verified', 'tenant:central', 'landlord', 'landlord.mfa'])
    ->group(function (): void {
        Route::livewire('/', 'pages::landlord.dashboard')->name('dashboard');
        Route::livewire('planes', 'pages::landlord.planes.index')->name('planes.index');
        Route::livewire('facturacion', 'pages::landlord.billing.index')->name('billing.index');
        Route::livewire('catalogos', 'pages::landlord.catalogs.index')->name('catalogs.index');
        Route::livewire('salud', 'pages::landlord.health.index')->name('health.index');
        Route::livewire('soporte', 'pages::landlord.support.index')->name('support.index');
        Route::livewire('incidentes', 'pages::landlord.incidents.index')->name('incidents.index');
        Route::livewire('ayuda', 'pages::landlord.help.index')->name('help.index');
        Route::livewire('sugerencias', 'pages::landlord.suggestions.index')->name('suggestions.index');
        Route::get('soporte/adjuntos/{attachment}', [SupportAttachmentController::class, 'downloadLandlord'])
            ->name('support.attachments.download');
        Route::livewire('auditoria', 'pages::landlord.audit.index')->name('audit.index');
        Route::livewire('tenants', 'pages::landlord.tenants.index')->name('tenants.index');
        Route::livewire('tenants/crear', 'pages::landlord.tenants.create')->name('tenants.create');
        Route::livewire('tenants/{tenant}', 'pages::landlord.tenants.show')->name('tenants.show');
        Route::livewire('tenants/{tenant}/editar', 'pages::landlord.tenants.edit')->name('tenants.edit');
    });
