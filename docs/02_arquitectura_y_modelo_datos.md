# 02. Arquitectura del Sistema, Flujos Operativos y Modelo Entidad-Relación (MER)

**Proyecto:** App Clínica Multi-Tenant (Colombia)  
**Stack Base:** PHP 8.3+ en `composer.json` (Docker/CI en PHP 8.5) / Laravel 13, MySQL 8.4 LTS, Redis 7 + Laravel Horizon, Livewire 4 + `livewire/blaze` + Tailwind CSS 4  
**Integración Administrativa:** Fluvia ERP (aplicación externa vía API v1 + Webhooks HMAC)

---

## 1. Principios Arquitectónicos

1. **Multi-Tenancy Estricto:** Aislamiento lógico mediante `tenant_id` indexado en toda tabla clínica y administrativa, `TenantScope` global en Eloquent, resolución explícita por dominio/subdominio (sin fallback por defecto) y `spatie/laravel-permission` con `teams => true` apuntando a `tenant_id`.
2. **Patrón BFF (Backend for Frontend):** El navegador jamás se comunica directamente con la API de Fluvia, Google Calendar, DIAN o el MUV. Toda integración se orquesta servidor-a-servidor con tokens cifrados y colas asíncronas.
3. **Resiliencia Clínica:** Ninguna caída de servicios externos (MUV, DIAN, Google Calendar o Fluvia) puede bloquear la atención de un paciente ni el cierre de una historia clínica.
4. **Inmutabilidad Auditada:** Las evoluciones clínicas firmadas no admiten `UPDATE` ni `DELETE`; toda corrección crea una nota aclaratoria vinculada.
5. **Escalabilidad a Urgencias sin Refactorización:** El modelo central `CLINICAL_ENCOUNTER` contempla tipo de atención extensible (`outpatient`, `telemedicine`, `teleorientation`, `emergency_future`) y campos opcionales de triage/ubicación.

---

## 2. Diagrama de Arquitectura General

```mermaid
flowchart TB
    subgraph Clients["Capa de Presentación (Curva de Aprendizaje Corta)"]
        UI["Frontend Clínico\n(Livewire + Blaze + Alpine + Tailwind)"]
        SCAN["Escáner Cédula PDF417 / QR\n& Paleta Ctrl+K"]
    end

    subgraph Core["App Clínica Core (Laravel Multi-Tenant)"]
        AUTH["Auth + RBAC Spatie Teams\n(tenant_id) + Audit Log"]
        AGENDA["Módulo Agenda\n(Fijos + Visitantes Recurrentes)"]
        HCE["Módulo HCE Inmutable\n(SOAP + Hash SHA-256 + Notas Aclaratorias)"]
        RIPS["Motor FEV-RIPS\n(Res. 948/2026 + Semáforo 22 días)"]
        BFF["Orquestador BFF / Adapters\n(Idempotency-Key + HMAC)"]
        QUEUE["Colas Asíncronas\n(Redis + Laravel Horizon)"]
    end

    subgraph Data["Persistencia Aislada (App Clínica)"]
        DB[("MySQL 8.4 LTS\nInnoDB + Encrypted PHI")]
        S3[("Almacenamiento Cifrado\nConsentimientos, XML, JSON, PDF")]
    end

    subgraph External["Integraciones Externas"]
        GCAL["Google Calendar API\n(OAuth2 — Cero PHI)"]
        DIAN["Proveedor Tecnológico DIAN\n(FEV Anexo Sector Salud)"]
        MUV["MUV Ministerio de Salud\n(API Docker Aislada / Pasarela)"]
        FLUVIA["Fluvia ERP Externo\n(Caja, Cartera, Terceros, Inventario)"]
        IHCE["IHCE / RDA\n(HL7 FHIR R4 — Fase Posterior)"]
    end

    UI --> AUTH
    SCAN --> UI
    AUTH --> AGENDA
    AUTH --> HCE
    AUTH --> RIPS

    AGENDA --> DB
    HCE --> DB
    HCE --> S3
    RIPS --> DB
    RIPS --> S3

    AGENDA --> QUEUE
    HCE --> QUEUE
    RIPS --> QUEUE
    QUEUE --> BFF

    BFF <-->|"OAuth2 (sin diagnóstico/cédula)"| GCAL
    BFF <-->|"XML UBL Anexo Salud"| DIAN
    BFF <-->|"XML + JSON RIPS -> CUV"| MUV
    BFF <-->|"API v1 + Webhooks HMAC\n(Cero PHI)"| FLUVIA
    BFF -.->|"FHIR R4 / VIDA"| IHCE
```

---

## 3. Módulo de Sincronización con Google Calendar (Gmail) y Especialistas Visitantes

### 3.1 Sincronización con Google Calendar por Profesional
* Cada médico o especialista conecta su cuenta personal o corporativa de Gmail mediante **OAuth2** (`offline` access con `refresh_token` cifrado en `SINCRONIZACION_CALENDARIO`).
* **Regla estricta de privacidad (Ley 1581 de 2012):** El evento sincronizado hacia Google Calendar únicamente contiene horario, consultorio/sede y un título no sensible (ej. `"Consulta Médica - Cita #A1042"`). **Nunca** se envían cédula, diagnósticos, teléfono ni motivos de consulta.
* **Bloqueo bidireccional opcional:** Los eventos marcados como *Ocupado* en el Google Calendar del médico pueden reflejarse como bloques no disponibles en la agenda de la clínica para evitar cruces de horario.

### 3.2 Especialistas de Visitas Recurrentes
* Un especialista visitante puede pertenecer a una o varias clínicas (`tenants`), con roles aislados mediante `spatie/laravel-permission` (`teams => true`).
* Desde su vista o con apoyo de coordinación médica, define jornadas recurrentes en `DISPONIBILIDAD_VISITA_ESPECIALISTA`:
  * **Patrón de recurrencia:** Expresión estructurada (`RRULE` / JSON), por ejemplo: *primer y tercer viernes de cada mes*, *último sábado del mes* o fechas específicas.
  * **Capacidad y duración:** Cupo máximo de pacientes por jornada, duración por consulta y hora de inicio/fin.
  * **Estado de la jornada:** `borrador`, `publicada`, `confirmada`, `completada`, `cancelada`.
  * **Regla de honorarios:** cada fecha de visita se liquida por separado y una sola vez (`LIQUIDACION_VISITA`): tarifa fija por visita, porcentaje de los servicios atendidos ese día o valor manual. Cada clínica puede sumar los medicamentos dispensados a la base del porcentaje (`TENANT.visit_fee_includes_medications`, desactivado por defecto). Cada liquidación causa su propia cuenta por pagar en Fluvia ERP.

---

## 4. Escalabilidad Arquitectónica hacia Urgencias (Futuro)

El MVP no habilita pantallas de urgencias, pero el MER evita costosas reescrituras posteriores mediante cuatro decisiones estructurales:
1. **`CLINICAL_ENCOUNTER.encounter_type`:** Enum preparado (`outpatient`, `telemedicine`, `teleorientation`, `emergency_future`), diferenciando `telemedicine` (teleconsulta con prescripción habilitada) de `teleorientation` (sin prescripción médica según Res. 1644 de 2026).
2. **Campos opcionales en atención:** `triage_level` (nullable, niveles I a V), `arrival_mode` (nullable) y `location_unit` (consultorio hoy; box/camilla de observación en el futuro).
3. **Desacoplamiento de admisión vs. cita:** `appointment_id` es `nullable` en `CLINICAL_ENCOUNTER`, permitiendo crear atenciones de urgencias que no provienen de una cita previa.
4. **Motor JSON RIPS extensible:** La estructura de serialización soporta activar los nodos `urgencias` y `hospitalizacion` sin cambiar la tabla de transmisiones ni el flujo de obtención del `CUV`.

---

## 5. Modelo Entidad-Relación (MER)

> **Nota de implementación vigente:** Además del núcleo clínico del MER siguiente, la plataforma incluye:
> - **Tablas operativas clínicas:** `consulting_rooms` + `consulting_room_professional` (`/consultorios`), `clinic_schedule_settings` (`/agenda/ajustes`), `payer_contract_tariffs` (tarifarios SOAT/ISS/convenio/particular por CUPS vinculados a `payer_contracts`), `medication_codes` (catálogo normativo CUM/IUM/DCI, con nombre comercial en `product_name`), `erp_connections` (credenciales cifradas BFF por tenant hacia Fluvia ERP, desacopladas de `tenants`), `clinical_document_tokens` (verificación pública QR sin PHI) y `passkeys` (autenticación WebAuthn).
> - **Capa Landlord SaaS y Facturación Automatizada (dominio central `tenant:central`, Cero PHI):** `saas_plans`, `tenant_subscriptions`, `saas_invoices`, `landlord_billing_connections` (cuenta Fluvia del Operador SaaS, separada de `erp_connections`), `landlord_billing_sync_logs` y `landlord_audit_logs`. Incluye bloqueo HTTP `423 Locked` para clínicas en estado `suspended`, enforcement de cuotas (`TenantQuotaService`) y feature flags (`EnsureTenantFeatureEnabled`), webhook `POST /api/webhooks/fluvia-saas` (HMAC-SHA256 + anti-replay + idempotencia) y ciclo automático diario (`clinica:saas-billing-cycle` y `clinica:saas-reconcile-fluvia`).
> - **Centro de Soporte Clínico S1, S2, S3 y S5 (Cero PHI; S4 Asistente IA `🔭 diferido`):** `support_tickets`, `support_ticket_messages`, `support_ticket_attachments` (disco privado `local`, anti-PHI, EXIF strip, URL firmada y purga `clinica:support-purge-attachments`), `support_sensitive_verifications` (confirmación correo `AdminIps`), `support_nps_responses`, `platform_incidents` + `platform_incident_tenants` (banner *«Me afecta»* + `/estado` + `/api/status` sin PHI), `help_articles` (drawer contextual por ruta/rol/plan + onboarding IPS 6 pasos), `tenant_support_channels` (Telegram y WhatsApp Business cifrados a decisión del `AdminIps`, avisos sin cuerpo ni PHI en cola `integrations`) y `support_suggestions` + `support_suggestion_votes` (tablero comunitario moderado y anónimo). Incluye `AssignRequestCorrelationId` (`X-Request-Id`), diagnóstico técnico sin PHI en `/landlord/soporte` y monitoreo proactivo `clinica:support-proactive-check`.
> - **Inmutabilidad y búsqueda:** `audit_logs`, `landlord_audit_logs`, `clinical_addenda`, `informed_consents`, `clinical_evolutions` firmadas, `clinical_encounters` cerradas, `clinical_diagnoses` y `clinical_procedures` de atenciones cerradas se protegen con **triggers SQL** (`BEFORE UPDATE` / `BEFORE DELETE`) en MySQL 8.4 y SQLite, e índices `FULLTEXT` en `diagnosis_codes` y `cups_procedures` explotados por `MATCH ... AGAINST` en MySQL. Los catálogos globales (`diagnosis_codes`, `cups_procedures`, `medication_codes`) son de **solo consulta** en las clínicas (`/catalogos`) y se administran exclusivamente desde `/landlord/catalogos`, `clinica:import-catalogs` o `clinica:sync-official-catalogs`. Los módulos administrativos `/usuarios`, `/medicos`, `/consultorios` y `/agenda/general` operan bajo `BelongsToTenant` + Spatie `teams`.

```mermaid
erDiagram
    TENANT ||--o{ TENANT_USER : tiene
    USER ||--o{ TENANT_USER : pertenece
    TENANT ||--o{ PROFESSIONAL : registra
    USER ||--o| PROFESSIONAL : perfil_medico
    PROFESSIONAL ||--o| SINCRONIZACION_CALENDARIO : vincula_gmail
    PROFESSIONAL ||--o{ DISPONIBILIDAD_VISITA_ESPECIALISTA : programa_visitas
    TENANT ||--o{ DISPONIBILIDAD_VISITA_ESPECIALISTA : aloja

    TENANT ||--o{ PATIENT : administra
    PATIENT ||--o{ APPOINTMENT : agenda
    PROFESSIONAL ||--o{ APPOINTMENT : atiende
    DISPONIBILIDAD_VISITA_ESPECIALISTA ||--o{ APPOINTMENT : asigna_cupo
    DISPONIBILIDAD_VISITA_ESPECIALISTA ||--o{ LIQUIDACION_VISITA : liquida

    APPOINTMENT ||--o| CLINICAL_ENCOUNTER : origina
    PATIENT ||--o{ CLINICAL_ENCOUNTER : historial
    PROFESSIONAL ||--o{ CLINICAL_ENCOUNTER : responsable
    CLINICAL_ENCOUNTER ||--o{ CLINICAL_EVOLUTION : contiene
    CLINICAL_EVOLUTION ||--o{ CLINICAL_ADDENDUM : aclara
    CLINICAL_ENCOUNTER ||--o{ CLINICAL_DIAGNOSIS : diagnostica
    CLINICAL_ENCOUNTER ||--o{ CLINICAL_PROCEDURE : ejecuta
    CLINICAL_ENCOUNTER ||--o{ INFORMED_CONSENT : soporta

    TENANT ||--o{ CONTRATO_PAGADOR : suscribe
    CONTRATO_PAGADOR ||--o{ FACTURA_SALUD : rige
    CLINICAL_ENCOUNTER ||--o{ FACTURA_SALUD : liquida
    FACTURA_SALUD ||--o{ RIPS_TRANSMISION : valida_muv
    RIPS_TRANSMISION ||--o{ RIPS_ERROR_VALIDACION : registra_rechazos

    TENANT ||--o{ ERP_SYNC_LOG : sincroniza_fluvia
    TENANT ||--o{ AUDIT_LOG : audita

    TENANT {
        bigint id PK
        string name
        string nit
        string reps_code
        string subdomain UK
        boolean visit_fee_includes_medications "false por defecto"
        string fluvia_tenant_host
        text fluvia_api_token_encrypted
        boolean is_active
    }

    PROFESSIONAL {
        bigint id PK
        bigint tenant_id FK
        bigint user_id FK
        string document_type
        string document_number
        string rethus_number
        string specialty
        string service_code "nullable, REPS"
        enum contract_type "staff | visiting_specialist"
        decimal fee_percentage
        decimal fixed_visit_fee
    }

    SINCRONIZACION_CALENDARIO {
        bigint id PK
        bigint tenant_id FK
        bigint professional_id FK
        string provider "google_calendar"
        string google_account_email
        string calendar_id
        text access_token_encrypted
        text refresh_token_encrypted
        timestamp token_expires_at
        boolean sync_enabled
        boolean hide_patient_pii "default true"
        timestamp last_synced_at
    }

    DISPONIBILIDAD_VISITA_ESPECIALISTA {
        bigint id PK
        bigint tenant_id FK
        bigint professional_id FK
        date start_date
        date end_date
        time start_time
        time end_time
        json recurrence_rule
        int max_slots
        int slot_duration_minutes
        enum status "draft | published | confirmed | completed | cancelled"
    }

    LIQUIDACION_VISITA {
        bigint id PK
        bigint tenant_id FK
        bigint specialist_visit_schedule_id FK
        date visit_date "única por jornada"
        enum basis "fixed | percentage | manual"
        int attended_appointments_count
        decimal base_amount "nullable"
        decimal fee_percentage "nullable"
        boolean includes_medications "nullable"
        decimal amount
        string fluvia_payable_id "nullable"
    }

    PATIENT {
        bigint id PK
        bigint tenant_id FK
        string document_type
        string document_number_hash
        text document_number_encrypted
        text full_name_encrypted
        date birth_date
        string biological_sex
        string eps_code
        string affiliation_regime
        string vida_code
        text allergies_encrypted
        string fluvia_third_party_id
        string residence_country_code
        string origin_country_code "nullable"
    }

    APPOINTMENT {
        bigint id PK
        bigint tenant_id FK
        bigint patient_id FK
        bigint professional_id FK
        bigint visit_schedule_id FK "nullable"
        datetime starts_at
        datetime ends_at
        enum status "scheduled | confirmed | arrived | in_progress | completed | cancelled | no_show"
        string google_event_id "nullable"
        decimal copay_amount
    }

    CLINICAL_ENCOUNTER {
        bigint id PK
        bigint tenant_id FK
        uuid uuid UK
        bigint patient_id FK
        bigint professional_id FK
        bigint appointment_id FK "nullable para urgencias futuras"
        enum encounter_type "outpatient | telemedicine | teleorientation | emergency_future"
        tinyint triage_level "nullable 1-5"
        string location_unit "nullable"
        string attention_purpose_code
        string external_cause_code
        string user_type_code "nullable"
        boolean disability_issued
        string modality_code
        enum status "open | closed_signed"
        timestamp closed_at
        string integrity_hash_sha256
    }

    CLINICAL_EVOLUTION {
        bigint id PK
        bigint tenant_id FK
        bigint encounter_id FK
        text subjective_encrypted
        text objective_encrypted
        text analysis_encrypted
        text plan_encrypted
        text prescriptions_encrypted
        text orders_encrypted
        json vital_signs
        boolean is_locked
        timestamp signed_at
    }

    CLINICAL_ADDENDUM {
        bigint id PK
        bigint tenant_id FK
        bigint evolution_id FK
        bigint author_user_id FK
        text reason
        text addendum_text_encrypted
        timestamp created_at
    }

    CONTRATO_PAGADOR {
        bigint id PK
        bigint tenant_id FK
        string payer_nit
        string payer_name
        string payer_code_eps
        string cucon_code "Codigo Unico Contrato SIIFA"
        enum payment_modality "evento | capita | paquete | particular"
        date valid_from
        date valid_until
        boolean is_active
    }

    FACTURA_SALUD {
        bigint id PK
        bigint tenant_id FK
        bigint contract_id FK
        bigint encounter_id FK "nullable en factura agrupada"
        string invoice_number
        string cufe "nullable en RIPS sin factura"
        enum dian_status "draft | sent | accepted | rejected | not_applicable"
        decimal subtotal_amount
        decimal copay_amount
        decimal total_amount
        string xml_storage_path
        date due_radication_date "22 dias habiles"
        string fluvia_document_id "nullable"
    }

    RIPS_TRANSMISION {
        bigint id PK
        bigint tenant_id FK
        bigint health_invoice_id FK "nullable"
        enum operation_type "fev_rips | rips_sin_factura | nota_ajuste | nota_credito | nota_debito"
        string rips_version "res_948_2026"
        string json_storage_path
        enum muv_status "pending | prevalidated | queued | validated | rejected | superseded"
        string cuv_code "Codigo Unico de Validacion"
        timestamp validated_at
        int attempt_count
    }

    RIPS_ERROR_VALIDACION {
        bigint id PK
        bigint tenant_id FK
        bigint rips_transmission_id FK
        string rule_code
        string severity "error | warning"
        string field_path
        text muv_message
        text friendly_hint
        boolean is_resolved
    }

    ERP_SYNC_LOG {
        bigint id PK
        bigint tenant_id FK
        string idempotency_key UK
        string entity_type
        bigint entity_id
        string endpoint
        enum status "queued | synced | failed"
        int http_status
        string fluvia_external_id
        timestamp synced_at
    }
```

---

## 6. Flujos Operativos Principales (Diagramas de Secuencia)

### 6.1 Agendamiento con Especialista Visitante y Sincronización Google Calendar

```mermaid
sequenceDiagram
    actor Esp as Especialista Visitante
    actor Rec as Recepción Clínica
    participant App as App Clínica (Laravel)
    participant Queue as Cola Redis / Horizon
    participant GCal as Google Calendar API

    Esp->>App: Configura visita recurrente (ej. 1er y 3er viernes, 12 cupos)
    App->>App: Guarda DISPONIBILIDAD_VISITA_ESPECIALISTA (published)
    Rec->>App: Agenda paciente en cupo disponible (lockForUpdate)
    App->>App: Crea APPOINTMENT y reserva cupo en transacción MySQL
    App-->>Queue: Despacha SyncAppointmentToGoogleCalendarJob
    Queue->>GCal: POST /calendars/{id}/events (título genérico SIN PHI)
    GCal-->>Queue: 200 OK (google_event_id)
    Queue->>App: Persiste google_event_id en APPOINTMENT
```

### 6.2 Atención Clínica, Liquidación Fluvia y Validación FEV-RIPS hasta CUV

```mermaid
sequenceDiagram
    actor Med as Médico
    actor Fact as Facturador / Recepción
    participant App as App Clínica (Core + BFF)
    participant Fluvia as Fluvia ERP (API v1)
    participant DIAN as Proveedor DIAN Salud
    participant MUV as MUV (API Docker)

    Med->>App: Registra SOAP + CIE-10/11 + CUPS + Finalidad y Firma HCE
    App->>App: Bloquea HCE (is_locked=true) + genera Hash SHA-256 + Audit Log
    Fact->>App: Registra recaudo (copago o particular) y liquida atención
    App->>Fluvia: POST /api/v1/recaudos (Idempotency-Key, CERO PHI)
    Fluvia-->>App: 201 Created (recaudo_id en turno activo)
    App->>DIAN: Transmite XML UBL con Anexo Sector Salud (REPS, CUCON)
    DIAN-->>App: 200 OK (CUFE + XML validado)
    App->>App: Genera JSON RIPS (Res. 948/2026) y pre-valida catálogos SISPRO
    App->>MUV: Envía XML FEV + JSON RIPS (Job asíncrono)
    alt Validación Exitosa
        MUV-->>App: 200 OK + CUV (Código Único de Validación)
        App->>App: Guarda CUV en RIPS_TRANSMISION
        App->>Fluvia: POST /api/v1/documentos-venta/sincronizar (CUFE + CUV en metadata)
    else Rechazo por Regla MUV
        MUV-->>App: Lista de errores por código de regla
        App->>App: Registra RIPS_ERROR_VALIDACION y notifica en tablero para corrección guiada
    end
```
