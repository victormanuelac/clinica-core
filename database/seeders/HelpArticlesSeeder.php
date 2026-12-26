<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\HelpArticleKind;
use App\Models\HelpArticle;
use Illuminate\Database\Seeder;

class HelpArticlesSeeder extends Seeder
{
    public function run(): void
    {
        $articles = [
            [
                'slug' => 'hce-firma-inmutable-soap',
                'title' => 'Cómo documentar y firmar una HCE inmutable en 3 columnas',
                'summary' => 'Registra SOAP, signos vitales, diagnósticos CIE-10/11 y cierra con sello SHA-256 conforme a Res. 1995/1999.',
                'content_markdown' => "1. Selecciona el paciente desde la agenda o el buscador rápido (Ctrl+K).\n2. Completa motivo de consulta, signos vitales (IMC automático) y evolución SOAP en la columna central.\n3. Agrega al menos un diagnóstico principal CIE-10/CIE-11 y los procedimientos CUPS.\n4. Haz clic en **Firmar y cerrar atención**: la evolución queda protegida con hash SHA-256.\n5. Si necesitas corregir o complementar después del cierre, usa una **Nota aclaratoria** (addendum).",
                'kind' => HelpArticleKind::Guide,
                'estimated_minutes' => 2,
                'target_routes' => ['hce.index', 'hce.overview', 'hce.show'],
                'target_roles' => ['medico', 'especialista_visitante', 'admin_ips'],
                'required_feature' => null,
                'sort_order' => 10,
            ],
            [
                'slug' => 'rips-corregir-rechazo-muv-nota-rs',
                'title' => 'Cómo corregir un rechazo MUV y radicar Nota de Ajuste (NA)',
                'summary' => 'Traduce códigos de rechazo SISPRO/MUV y controla el semáforo legal de 22 días hábiles (Res. 948/2026).',
                'content_markdown' => "1. Abre **FEV-RIPS y Fluvia** y ubica las transmisiones en estado *Rechazado por reglas*.\n2. Revisa la explicación humana de cada regla MUV (ej. RVC095 si falta el registro SIRAS, o LOC002 si el contrato no tiene CUCON vigente).\n3. Si la factura aún no se radicó con CUV, corrige el dato faltante y pulsa **Reenviar al MUV**.\n4. Si requieres ajustar una factura emitida, genera la **Nota de Ajuste (NA)** y descarga el paquete ZIP con CUV para radicación.",
                'kind' => HelpArticleKind::Guide,
                'estimated_minutes' => 3,
                'target_routes' => ['rips.index', 'contracts.index'],
                'target_roles' => ['facturador', 'admin_ips', 'auditor'],
                'required_feature' => 'rips_muv',
                'sort_order' => 20,
            ],
            [
                'slug' => 'agenda-google-calendar-cero-phi',
                'title' => 'Sincronizar Google Calendar por médico sin exponer PHI',
                'summary' => 'Conecta Gmail OAuth2 para bloquear espacios ocupados cumpliendo Ley 1581.',
                'content_markdown' => "1. Ingresa a **Médicos y especialistas** y selecciona el profesional.\n2. Pulsa **Conectar Google Calendar** y autoriza el acceso OAuth2.\n3. Por privacidad (Ley 1581), los eventos enviados a Google solo contienen horario, sede y código de cita — jamás cédulas ni diagnósticos.",
                'kind' => HelpArticleKind::Guide,
                'estimated_minutes' => 2,
                'target_routes' => ['agenda.index', 'agenda.general', 'agenda.settings', 'professionals.index'],
                'target_roles' => ['admin_ips', 'medico', 'especialista_visitante', 'recepcion'],
                'required_feature' => 'google_calendar',
                'sort_order' => 30,
            ],
            [
                'slug' => 'especialistas-visitantes-jornadas-honorarios',
                'title' => 'Programar jornadas de especialistas visitantes y liquidar honorarios',
                'summary' => 'Define recurrencias, cupos por jornada y causación CxP hacia Fluvia ERP.',
                'content_markdown' => "1. En **Médicos y especialistas** crea el perfil con tipo de contrato *Especialista visitante*.\n2. En **Jornadas visitantes** define el patrón de recurrencia (ej. primer y tercer viernes), cupo máximo y regla de honorarios.\n3. Con la jornada en estado *Confirmada*, pulsa **Liquidar honorarios** después de cada visita y elige la fecha. Una jornada recurrente sigue activa para las siguientes.\n4. Revisa el cálculo o escribe un valor manual. El porcentaje no incluye los medicamentos, salvo que el administrador lo active en **Configuración > Clínica**. Cada visita crea su propia cuenta por pagar en Fluvia ERP.",
                'kind' => HelpArticleKind::Training,
                'estimated_minutes' => 2,
                'target_routes' => ['specialists.index', 'professionals.index', 'agenda.index'],
                'target_roles' => ['admin_ips', 'especialista_visitante', 'facturador'],
                'required_feature' => 'visiting_specialists',
                'sort_order' => 40,
            ],
            [
                'slug' => 'fluvia-erp-recaudos-y-caja',
                'title' => 'Operación diaria de recaudos y cartera con Fluvia ERP',
                'summary' => 'Verifica turno de caja abierto en Fluvia antes de cobrar copagos o consultas particulares.',
                'content_markdown' => "1. Asegúrate de tener el token BFF configurado en **FEV-RIPS y Fluvia**.\n2. Antes de cobrar en recepción, valida que exista un turno de caja abierto en Fluvia.\n3. Las escrituras usan `Idempotency-Key` automático; si hay intermitencia de red puedes reintentar desde la bitácora ERP sin duplicar cobros.",
                'kind' => HelpArticleKind::Guide,
                'estimated_minutes' => 2,
                'target_routes' => ['rips.index', 'contracts.index', 'agenda.index'],
                'target_roles' => ['admin_ips', 'facturador', 'recepcion'],
                'required_feature' => 'fluvia_clinic_erp',
                'sort_order' => 50,
            ],
            [
                'slug' => 'pacientes-admision-pdf417-ley-1581',
                'title' => 'Registro rápido de pacientes con escáner de cédula PDF417/QR',
                'summary' => 'Evita errores tipográficos que generan rechazos MUV y protege los datos con cifrado AES-256.',
                'content_markdown' => "1. Abre **Pacientes** y haz clic en **Nuevo paciente**.\n2. Escanea el código PDF417 o QR de la Cédula Digital en el campo de lectura rápida.\n3. Verifica régimen de afiliación y correo antes de guardar. Todos los datos sensibles se cifran en reposo con índice ciego.",
                'kind' => HelpArticleKind::Training,
                'estimated_minutes' => 1,
                'target_routes' => ['patients.index', 'agenda.index'],
                'target_roles' => ['recepcion', 'admin_ips', 'medico'],
                'required_feature' => null,
                'sort_order' => 60,
            ],
            [
                'slug' => 'contratos-cucon-y-tarifarios',
                'title' => 'Configurar contratos pagadores (CUCON) y tarifarios CUPS',
                'summary' => 'Registra el Código Único de Contrato para que RIPS y facturación liquiden tarifas automáticamente.',
                'content_markdown' => "1. Ve a **Contratos CUCON** y crea el convenio con EPS, medicina prepagada o particular.\n2. Registra el código CUCON oficial, vigencia y modalidad de pago.\n3. Carga los valores tarifarios por código CUPS para agilizar la liquidación en consultas y procedimientos.",
                'kind' => HelpArticleKind::Guide,
                'estimated_minutes' => 2,
                'target_routes' => ['contracts.index', 'catalogs.index'],
                'target_roles' => ['admin_ips', 'facturador'],
                'required_feature' => null,
                'sort_order' => 70,
            ],
            [
                'slug' => 'soporte-politica-cero-phi',
                'title' => 'Buenas prácticas de soporte técnico y política Cero PHI',
                'summary' => 'Cómo reportar incidencias con X-Request-Id sin exponer datos de pacientes.',
                'content_markdown' => "1. Usa siempre el botón **Reportar este problema** en pantallas de error para adjuntar automáticamente tu código `X-Request-Id`.\n2. Si adjuntas una captura de pantalla, recorta o cubre cualquier cédula, nombre o diagnóstico de paciente.\n3. Clinica Core jamás solicita contraseñas, códigos 2FA ni historias clínicas por correo o WhatsApp.",
                'kind' => HelpArticleKind::Training,
                'estimated_minutes' => 1,
                'target_routes' => ['support.index', 'dashboard'],
                'target_roles' => null,
                'required_feature' => null,
                'sort_order' => 80,
            ],
        ];

        foreach ($articles as $item) {
            HelpArticle::query()->updateOrCreate(
                ['slug' => $item['slug']],
                [
                    ...$item,
                    'no_phi_verified' => true,
                    'is_published' => true,
                ],
            );
        }
    }
}
