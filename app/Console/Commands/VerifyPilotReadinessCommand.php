<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\DemoDataSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;
use Throwable;
use ZipArchive;

class VerifyPilotReadinessCommand extends Command
{
    protected $signature = 'clinica:pilot-readiness {--strict-prod : Exige parámetros estrictos de producción (APP_DEBUG=false, Redis, HTTPS)}';

    protected $description = 'Verifica controles de seguridad, cifrado, rutas clínicas/Fluvia y preparación para salida a piloto.';

    public function handle(): int
    {
        $strictProd = (bool) $this->option('strict-prod');
        $failures = [];

        $horizonQueues = config('horizon.defaults.supervisor-1.queue', []);

        $checks = [
            'APP_KEY configurada' => is_string(config('app.key')) && config('app.key') !== '',
            'Extensión ZipArchive disponible (paquete FEV-RIPS)' => class_exists(ZipArchive::class),
            'Timeout de inactividad clínica <= 30 min' => (int) config('clinica.session.idle_timeout_minutes', 30) <= 30,
            'Tolerancia anti-replay webhook Fluvia <= 300 s' => (int) config('services.fluvia.webhook_tolerance_seconds', 300) <= 300,
            'Supervisor Horizon incluye colas default, rips e integrations' => is_array($horizonQueues)
                && in_array('default', $horizonQueues, true)
                && in_array('rips', $horizonQueues, true)
                && in_array('integrations', $horizonQueues, true),
            'Ruta pública verificación QR registrada' => Route::has('clinical-documents.verify'),
            'Ruta descarga paquete ZIP RIPS registrada' => Route::has('rips.package.download'),
            'Ruta bitácora de auditoría clínica registrada' => Route::has('audit.index'),
            'Ruta webhook HMAC Fluvia registrada' => Route::has('api.webhooks.fluvia'),
        ];

        if ($strictProd) {
            $checks['APP_ENV=production sin APP_DEBUG'] = app()->isProduction() && ! config('app.debug');
            $checks['Sesiones cifradas y cookies Secure'] = (bool) config('session.encrypt') && (bool) config('session.secure');
            $checks['Cola asíncrona configurada en Redis'] = config('queue.default') === 'redis';
            $checks['Laravel Boost deshabilitado en producción'] = ! (bool) config('boost.enabled', false);
        }

        // Verifica que DemoDataSeeder no pueda correr jamás si se fuerza entorno productivo
        $demoBlocked = false;
        $originalEnv = app()->environment();

        try {
            app()->detectEnvironment(static fn (): string => 'production');
            (new DemoDataSeeder)->run();
        } catch (Throwable) {
            $demoBlocked = true;
        } finally {
            app()->detectEnvironment(static fn (): string => $originalEnv);
        }

        $checks['DemoDataSeeder bloqueado por código en producción'] = $demoBlocked;

        foreach ($checks as $label => $passed) {
            if ($passed) {
                $this->info('[OK]   '.$label);
            } else {
                $this->error('[FAIL] '.$label);
                $failures[] = $label;
            }
        }

        if ($failures !== []) {
            $this->warn(sprintf('Verificación de piloto incompleta (%d fallo(s)).', count($failures)));

            return self::FAILURE;
        }

        $this->info('Lista de preparación a piloto verificada correctamente.');

        return self::SUCCESS;
    }
}
