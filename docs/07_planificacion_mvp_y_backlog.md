# 07. Planificación del Desarrollo y Backlog del MVP

**Duración estimada del MVP:** 16 semanas (Sprint 0 de fundación + 8 Sprints de 2 semanas)  
**Stack de implementación:** PHP 8.3+ en `composer.json` (Docker/CI en PHP 8.5) / Laravel 13, MySQL 8.4 LTS, Redis 7 + Horizon, Livewire 4 + `livewire/blaze` + Tailwind CSS 4, `spatie/laravel-permission` (`teams => true`), Pest + Larastan (nivel 7) + Pint, asistido localmente por Laravel Boost.

---

## 1. Definición de Alcance del MVP

### Qué ENTRA en el MVP (Piloto Clínico Ambulatorio)
* Núcleo multi-tenant con roles por clínica (`admin_ips`, `medico`, `especialista_visitante`, `recepcion`, `facturador`, `auditor`) y bitácora inmutable de auditoría.
* Gestión de pacientes con lectura rápida de cédula (PDF417/QR) y campos cifrados (Ley 1581).
* Agenda visual de consultorios, **sincronización con Google Calendar (Gmail OAuth2 sin PHI)** y módulo de **especialistas de visitas recurrentes**.
* Historia Clínica Electrónica ambulatoria en 3 columnas (SOAP, CIE-10/CIE-11, CUPS, alergias, firma inmutable con hash SHA-256, notas aclaratorias y generación de PDFs).
* Gestión de contratos pagadores con **CUCON**, generación y pre-validación local de **JSON RIPS (Res. 948/2026)**, integración con proveedor DIAN Anexo Sector Salud y envío asíncrono al **MUV** con persistencia de **CUV** y semáforo de **22 días hábiles**.
* Integración BFF servidor-a-servidor con **Fluvia ERP** (API v1 mínima: terceros fiscales, verificación de turno de caja, registro de recaudos y sincronización de factura validada con CUFE/CUV hacia cartera).

### Qué QUEDA FUERA del MVP (Fases Posteriores)
* Módulo de Urgencias y hospitalización (solo queda preparado en el esquema de base de datos).
* Envío masivo por lotes mensuales e interoperabilidad IHCE/RDA (HL7 FHIR R4).
* Escriba Clínico Ambiental IA, autocodificador IA y telemedicina WebRTC nativa.
* Modo offline PWA completo y control avanzado de farmacia por lotes FEFO/INVIMA.

---

## 2. Épicas e Historias de Usuario (Backlog Priorizado)

### Épica 1: Fundación Multi-Tenant, Seguridad y Catálogos
* **HU-01 — Aprovisionamiento Multi-Tenant y RBAC por Clínica:**  
  *Como* administrador de plataforma, *quiero* registrar clínicas (IPS) con su subdominio, código REPS y roles aislados por `tenant_id`, *para* operar múltiples clínicas en una sola infraestructura sin riesgo de mezcla de datos.  
  *Criterios de aceptación:* Subdominio no registrado devuelve `404`; `spatie/laravel-permission` opera con `teams => true`; test Pest verifica que un usuario del Tenant A recibe `403/404` al consultar cualquier recurso del Tenant B.
* **HU-02 — Catálogos Normativos y Contratos Pagadores (CUCON):**  
  *Como* coordinador administrativo, *quiero* gestionar catálogos buscables de CIE-10/CIE-11 y CUPS, así como convenios con EPS incluyendo su código **CUCON**, *para* garantizar consistencia desde el agendamiento hasta la radicación RIPS.  
  *Criterios de aceptación:* Búsqueda de códigos en `< 200 ms`; validación de vigencia de contrato por fecha; soporte a modalidades evento, cápita y particular.

### Épica 2: Agenda Inteligente, Google Calendar y Especialistas Visitantes
* **HU-03 — Registro Rápido de Pacientes y Escaneo de Cédula:**  
  *Como* recepcionista, *quiero* registrar o buscar un paciente escaneando el código PDF417/QR de la cédula colombiana o con `Ctrl+K`, *para* evitar errores tipográficos y reducir la espera en recepción.  
  *Criterios de aceptación:* Autocompletado de documento, nombres, fecha de nacimiento y sexo; campos sensibles almacenados cifrados; registro de aceptación de tratamiento de datos Ley 1581.
* **HU-04 — Agendamiento y Sincronización Privada con Google Calendar:**  
  *Como* médico, *quiero* conectar mi correo Gmail mediante OAuth2 para ver mis citas en Google Calendar y evitar cruces con mis bloqueos personales, *para* controlar mi tiempo sin exponer datos de pacientes.  
  *Criterios de aceptación:* Tokens OAuth2 cifrados; eventos enviados a Google contienen solo horario y código de cita (test automatizado garantiza ausencia de cédula y diagnóstico); sincronización vía cola Redis sin bloquear la agenda.
* **HU-05 — Autogestión de Especialistas de Visitas Recurrentes:**  
  *Como* especialista visitante, *quiero* programar mis jornadas periódicas (ej. primer y tercer viernes del mes), definir cupos máximos y confirmar mi visita, *para* que la clínica agende pacientes únicamente en mi disponibilidad real.  
  *Criterios de aceptación:* Soporte a reglas de recurrencia, control de concurrencia (`lockForUpdate`) al asignar el último cupo y cambio de estado (`borrador` → `publicada` → `confirmada` → `completada`).

### Épica 3: Historia Clínica Electrónica Inmutable (Estándares OMS)
* **HU-06 — Atención Clínica en 3 Columnas (SOAP y Alertas OMS):**  
  *Como* médico, *quiero* documentar la consulta en una sola pantalla de 3 columnas viendo alergias y antecedentes a la izquierda, evolución SOAP al centro y órdenes a la derecha, *para* terminar el registro en menos de 3 minutos.  
  *Criterios de aceptación:* Autoguardado periódico en borrador; banner rojo persistente de alergias; cálculo automático de IMC; selección de CIE-10/CIE-11, CUPS, finalidad y causa externa sin doble digitación.
* **HU-07 — Firma Inmutable y Notas Aclaratorias (Res. 1995/1999):**  
  *Como* médico, *quiero* firmar y cerrar la atención generando un sello de integridad criptográfica y poder anexar notas aclaratorias posteriores, *para* cumplir la normativa colombiana de inmutabilidad.  
  *Criterios de aceptación:* Solo el profesional responsable edita y firma la atención; una evolución cerrada bloquea `UPDATE`/`DELETE`; calcula `integrity_hash_sha256`; toda aclaración posterior se guarda en `clinical_addenda` con autor y timestamp; auditoría inmutable en `audit_logs`.
* **HU-08 — Salidas Clínicas en PDF (Fórmula, Órdenes y Resumen):**  
  *Como* médico, *quiero* emitir en un clic la fórmula médica y órdenes en PDF con código QR de verificación de autenticidad, *para* entregar indicaciones claras al paciente.  
  *Criterios de aceptación:* PDF con datos REPS de la clínica, ReTHUS del médico y QR público que verifica autenticidad sin exponer diagnósticos.

### Épica 4: Generación y Validación FEV-RIPS (Resolución 948 de 2026)
* **HU-09 — Generación y Pre-validación Local de JSON RIPS 2026:**  
  *Como* facturador, *quiero* que al cerrar una atención se genere automáticamente el JSON RIPS conforme a la Resolución 948 de 2026 y se pre-valide contra reglas locales, *para* detectar errores antes de transmitir al Ministerio.  
  *Criterios de aceptación:* Incluye CIE-10/CIE-11, CUPS, CUCON, Código VIDA, SIRAS (si aplica) y valor de dispensación; soporta RIPS sin factura; alerta de inconsistencias antes de facturar.
* **HU-10 — Emisión FEV-Salud (DIAN) y Envío Automatizado al MUV con CUV:**  
  *Como* facturador, *quiero* emitir la factura electrónica con Anexo Sector Salud y validarla automáticamente junto al JSON RIPS en el MUV, *para* obtener el **CUV** y el paquete listo para radicación.  
  *Criterios de aceptación:* Ejecución asíncrona en Redis/Horizon; almacenamiento seguro de XML, JSON y CUV; descarga en ZIP del paquete completo de radicación.
* **HU-11 — Tablero de Semáforo 22 Días Hábiles y Notas de Ajuste RIPS:**  
  *Como* coordinador de facturación, *quiero* ver un semáforo con los días hábiles restantes por factura, leer rechazos MUV en lenguaje sencillo y emitir Notas de Ajuste de RIPS (`RS`), *para* evitar glosas por vencimiento o errores clínicos.  
  *Criterios de aceptación:* Cálculo exacto de días hábiles excluyendo festivos colombianos; registro por regla en `rips_validation_errors`; reproceso individual sin rehacer lotes.

### Épica 5: Integración Dual Segura con Fluvia ERP
* **HU-12 — Capa API v1 y Webhooks en Fluvia + Sincronización de Terceros y Recaudos:**  
  *Como* recepcionista, *quiero* que al cobrar un copago o consulta particular en la App Clínica se registre automáticamente en el turno de caja activo de Fluvia ERP, *para* no digitar dos veces el dinero recibido.  
  *Criterios de aceptación:* Endpoints `/api/v1/terceros/upsert`, `/api/v1/cajas/turno-activo` y `/api/v1/recaudos` con token por tenant e `Idempotency-Key`; cero datos clínicos enviados a Fluvia; reintento automático vía `erp_sync_logs`.
* **HU-13 — Sincronización de Facturas Validadas (CUFE/CUV) y Liquidación de Visitantes hacia Fluvia:**  
  *Como* administrador de la clínica, *quiero* que las facturas con CUV pasen a Cuentas por Cobrar en Fluvia y poder enviar la liquidación de honorarios de especialistas visitantes a Cuentas por Pagar, *para* llevar cartera y flujo de caja centralizados.  
  *Criterios de aceptación:* Sincronización de `CUFE` y `CUV` en metadata de Fluvia; recepción de webhooks HMAC (`cartera.abono_registrado`, `cartera.factura_pagada`) actualizando el estado financiero en la App Clínica.

---

## 3. Cronograma de Ejecución por Sprints (16 Semanas)

| Sprint | Semanas | Foco Principal | Entregables Verificables |
| :--- | :---: | :--- | :--- |
| **Sprint 0** | Sem 1–2 | Fundación Técnica y CI/CD | Repo `clinica-core`, Laravel Boost + `.ai/guidelines/`, GitHub Actions (Pint, Larastan nivel 7, Pest), `tests/Feature/ArchTest.php`, migraciones `tenants`, `spatie/laravel-permission` (`teams => true`) y `audit_logs`. |
| **Sprint 1** | Sem 3–4 | Núcleo Multi-Tenant y Pacientes | HU-01, HU-02, HU-03: login por subdominio, catálogos CIE-10/11 y CUPS, contratos CUCON, registro de pacientes con cifrado PHI y lector PDF417/QR. |
| **Sprint 2** | Sem 5–6 | Agenda y Especialistas Visitantes | HU-04 (base), HU-05: agenda visual Livewire, jornadas recurrentes de especialistas visitantes con bloqueo transaccional de cupos y paleta `Ctrl+K`. |
| **Sprint 3** | Sem 7–8 | Google Calendar Sync y HCE Parte 1 | HU-04 (OAuth2 completo sin PHI), HU-06: pantalla HCE en 3 columnas (contexto, alergias, SOAP, signos vitales, autoguardado). |
| **Sprint 4** | Sem 9–10 | HCE Inmutable y Salidas PDF | HU-07, HU-08: cierre con hash SHA-256, bloqueo de edición, notas aclaratorias, fórmulas/órdenes PDF con QR verificable y consentimientos cifrados. |
| **Sprint 5** | Sem 11–12 | Motor JSON RIPS 2026 y API v1 Fluvia | HU-09 y HU-12 (parte Fluvia): serializador y pre-validador JSON RIPS Res. 948/2026; construcción de endpoints API v1 y webhooks HMAC en Fluvia ERP. |
| **Sprint 6** | Sem 13–14 | FEV-Salud DIAN + MUV (CUV) | HU-10, HU-11: adaptador proveedor DIAN Anexo Sector Salud, cola asíncrona hacia MUV (sandbox/pruebas), persistencia de CUV, traductor de errores, Notas de Ajuste `RS` y semáforo 22 días. |
| **Sprint 7** | Sem 15–16 | Integración Fluvia Completa + Piloto | HU-12, HU-13: sincronización end-to-end de recaudos, cartera (CUFE+CUV) y honorarios visitantes; pruebas de seguridad OWASP, carga, respaldo cifrado y paso a clínica piloto. |

---

## 4. Equipo Mínimo, Definition of Done (DoD) y Criterios de Salida a Piloto

### Equipo Mínimo Recomendado
* **1 Arquitecto / Full-Stack Senior Laravel:** Lidera arquitectura multi-tenant, seguridad, HCE, motor RIPS y capa API v1 de Fluvia.
* **1 Desarrollador Full-Stack (Laravel + Livewire/Tailwind) *(opcional para acelerar a 16 semanas)*:** Agenda, pantallas UI, PDFs y pruebas automatizadas.
* **Asesoría puntual externa (por horas):** Especialista normativo/facturación en salud (validación de casos reales FEV-RIPS Res. 948/2026 antes de piloto) y un médico aliado para pruebas de usabilidad.

### Definition of Done (DoD) Obligatorio por Historia de Usuario
1. Código PHP con `declare(strict_types=1)`, type hints completos y Patrón de 5 Pasos (`Action` readonly + validación en componente Livewire MFC / controlador + `Policy`).
2. Tests Pest en verde (Feature + Unit + caso negativo de aislamiento entre tenants) con cobertura `>= 80%`.
3. `./vendor/bin/pint --test` y `./vendor/bin/phpstan analyse` sin errores.
4. Verificación de cero PHI/PII en logs, Google Calendar y payloads hacia Fluvia.
5. Migraciones reversibles (`down()` probado) y documentación sincronizada.

### Criterios de Salida a Piloto Clínico (Go-Live)
* **100%** de las pruebas de ciclo completo en ambiente de habilitación (Cita → HCE firmada → Recaudo Fluvia → FEV DIAN pruebas → Validación MUV pruebas → CUV guardado → CxC Fluvia) aprobadas sin intervención manual en base de datos.
* Tiempo medido de inducción a recepcionista y médico piloto `< 4 horas`.
* Backups automáticos cifrados verificados mediante prueba real de restauración.
