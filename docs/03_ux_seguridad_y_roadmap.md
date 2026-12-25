# 03. Estrategia de UX, Ciberseguridad en Salud y Hoja de Ruta (Roadmap)

**Objetivo central:** Lograr un software que un médico o recepcionista aprenda a operar en menos de **1 día**, cumpliendo de forma estricta la normativa colombiana (Ley 1581, Res. 1995/1999, Res. 948/2026 y Res. 1644/2026) y escalando ordenadamente desde el MVP ambulatorio hasta un futuro módulo de urgencias.

---

## 1. Estrategia de UX: Curva de Aprendizaje Corta (< 1 Día)

Los sistemas hospitalarios tradicionales fracasan en clínicas pequeñas y medianas porque exigen 15 clics y formularios crípticos para una consulta de 20 minutos. Esta plataforma aplica seis principios obligatorios de diseño:

1. **Regla de los 3 Clics:** Agendar una cita, abrir una historia clínica, repetir una fórmula crónica o descargar un soporte FEV-RIPS con CUV nunca debe superar 3 interacciones principales.
2. **Historia Clínica en 3 Columnas (Cero pestañas escondidas):**
   * **Columna izquierda (Contexto en 15 segundos):** Datos demográficos verificados, **alergias en alerta roja permanente**, antecedentes relevantes, medicamentos activos y resumen de la última atención.
   * **Columna central (Acción clínica SOAP):** Motivo de consulta, signos vitales con cálculo automático de IMC, evolución estructurada con autoguardado cada 15 segundos y buscador rápido de **CIE-10/CIE-11 y CUPS** por texto libre.
   * **Columna derecha (Cierre y salidas):** Fórmulas médicas, órdenes, consentimiento informado, captura transparente de finalidad/causa externa (RIPS) y botón de **Firmar y Cerrar Atención**.
3. **Cero Doble Digitación para RIPS:** El médico nunca ve pantallas técnicas de facturación ni códigos tributarios. Selecciona diagnóstico y procedimiento en lenguaje natural; el backend traduce automáticamente los catálogos SISPRO y construye el JSON de la Resolución 948 de 2026.
4. **Operación por Teclado (`Ctrl + K`):** Paleta de comandos global para buscar pacientes por cédula/nombre, saltar a la agenda de un especialista visitante o consultar códigos CUPS sin soltar el teclado.
5. **Lectura Rápida de Cédula Colombiana:** Soporte para lectura de código de barras **PDF417** y **QR de Cédula Digital** en recepción para registrar pacientes en 1 segundo sin errores tipográficos que después generen rechazos en el MUV.
6. **Traductor de Errores MUV a Lenguaje Humano:** Cuando el Ministerio devuelve un rechazo (ej. regla `RVC034`), la interfaz no muestra un JSON crudo; señala exactamente qué campo falta, en qué sección está y ofrece un botón directo **"Corregir y reenviar"**.
7. **Identidad Visual Unificada (Stark Sand):** La interfaz adopta el sistema de diseño **Stark Sand** (`docs/09_sistema_diseno_stark_sand.md`, compartido con Fluvia ERP): paleta cálida arena/crema en modo claro único de alto contraste (sin modo oscuro), bordes definidos (`#1C1008`), tipografía `Space Grotesk` + `Figtree` y componentes `<x-stark-*>` para reducir fatiga visual en jornadas clínicas prolongadas.

---

## 2. Controles de Ciberseguridad y Cumplimiento Legal

| Dominio | Control Técnico Obligatorio | Norma / Estándar |
| :--- | :--- | :--- |
| **Autenticación y Sesiones** | Contraseñas Argon2id, rate limiting en login/2FA/passkeys/webhooks, cierre de sesión por inactividad configurable (15–30 min en consultorios compartidos), MFA obligatorio en Panel Landlord (`LANDLORD_REQUIRE_MFA=true`) y 2FA TOTP / WebAuthn Passkeys (con soporte a subdominios por clínica) opcionales para usuarios clínicos. | OWASP ASVS / Ley 1581 |
| **Autorización Multi-Tenant** | `spatie/laravel-permission` con `teams => true` ligado a `tenant_id` + `Policies` obligatorias en cada endpoint y componente Livewire. Validación automática en tests Pest contra acceso cruzado entre clínicas. | Aislamiento SaaS |
| **Cifrado de Datos Sensibles** | TLS 1.3 en tránsito; AES-256 en reposo (Laravel `encrypted` casts en PII de pacientes, notas clínicas SOAP, fórmulas, órdenes, addenda, consentimientos, tokens OAuth2, credenciales Fluvia y canales de soporte; códigos CIE/CUPS indexados para serialización RIPS) + almacenamiento cifrado para consentimientos `.enc`, XML FEV y JSON RIPS (PDFs clínicos generados al vuelo con `Cache-Control: no-store`). | Ley 1581 de 2012 |
| **Inmutabilidad y No Repudio** | Al cerrar una evolución se bloquea edición/borrado en capa de dominio y base de datos, se calcula `hash_sha256` canónico y toda corrección posterior se guarda como **Nota Aclaratoria** fechada. | Res. 1995/1999 y Ley 527/1999 |
| **Auditoría Inmutable** | Registro de eventos `view`, `create`, `sign`, `addendum`, `export`, `rips_submit` en `audit_logs` con `user_id`, `tenant_id`, IP y timestamp. Prohibido incluir PHI/PII en logs de aplicación (`storage/logs`). | Res. 1995/1999 y Res. 839/2017 |
| **Privacidad hacia Terceros** | **Google Calendar:** solo horario y código genérico de cita (cero cédula/diagnóstico). **Fluvia ERP:** solo tercero fiscal, recaudo y referencia de factura (cero datos clínicos). | Ley 1581 de 2012 |
| **IA Clínica Segura (Fases Futuras)** | Capa previa de desidentificación (*PII Scrubbing*), contratos *Zero Data Retention*, aviso documentado al paciente, validación final del médico (*human-in-the-loop*) y exclusión de diagnóstico autónomo (evitar clasificación SaMD ante INVIMA). | Art. 23 Res. 1644 de 2026 |
| **Respaldo y Retención** | Prohibición de borrado físico de HCE/auditoría y respaldos diarios locales cifrados AES-256 de base y archivos clínicos (`docker/scripts/backup-db.sh`, ventana local 35 días) con prueba semanal de restauración; replicación 3-2-1 a AWS S3 con *Object Lock* y archivo central de **15 años** (`🔭` infraestructura cloud productiva). | Res. 839 de 2017 |

---

## 3. Hoja de Ruta del Producto (Roadmap por Fases)

La evolución está escalonada para salir a piloto rápido con consultorios e IPS ambulatorias sin bloquear el valor por integraciones pesadas desde el día uno, pero sin acumular deuda normativa.

| Fase | Horizonte Estimado | Alcance Principal | Valor Entregado a la Clínica |
| :--- | :---: | :--- | :--- |
| **Fase 1: Fundación Clínica y Agenda (MVP Core)** | Meses 1 – 2 | Multi-tenancy + RBAC (`teams`), registro de pacientes (con escaneo de cédula), Agenda Visual, **Especialistas Visitantes Recurrentes**, **Sincronización Google Calendar (sin PHI)** y **HCE Ambulatoria en 3 columnas** (SOAP, CIE-10/11, CUPS, firma inmutable, notas aclaratorias, PDFs). | Operación asistencial completa y sin papel en consultorios e IPS ambulatorias. |
| **Fase 2: RIPS Local (Res. 948/2026) y Conexión Base Fluvia ERP** | Meses 3 – 4 | Captura transparente de campos RIPS 2026, generador y pre-validador local de **JSON RIPS** (consultas, procedimientos, medicamentos, otros servicios), gestión de contratos con **CUCON** e integración BFF con **Fluvia ERP** (terceros fiscales, consulta de turno de caja y registro de recaudos/copagos). | Descarga de JSON RIPS listo para MUV manual y caja/recaudos unificados en Fluvia sin doble captura. |
| **Fase 3: FEV-Salud DIAN + Envío Automatizado MUV (CUV) y WhatsApp** | Meses 5 – 6 | Emisión de **FEV con Anexo Técnico Sector Salud** (vía proveedor tecnológico), cola asíncrona contra **API Docker MUV**, obtención y guardado automático del **CUV**, semáforo de **22 días hábiles**, **Notas de Ajuste de RIPS**, **RIPS sin factura**, sincronización de cartera/honorarios visitantes hacia Fluvia y confirmaciones por **WhatsApp Business**. | Radicación en un clic, reducción drástica de glosas y caída del ausentismo en agenda. |
| **Fase 4: Escala, IHCE/RDA e IA Asistida (Res. 1644/2026)** | Meses 7 – 9 | Validación masiva por lotes mensuales RIPS, envío nativo de **RDA (HL7 FHIR R4 / Código VIDA)** a la IHCE, **Autocodificador CIE/CUPS + Pre-auditor IA**, **Escriba Clínico Ambiental** (con salvaguardas Art. 23 Res. 1644), Telemedicina embebida WebRTC y modo PWA resiliente ante cortes de internet. | Diferenciación comercial total frente a software legado y cumplimiento integral 2026+. |
| **Fase 5: Expansión a Módulo de Urgencias** | Mes 10+ | Activación de `encounter_type = emergency`, Triage estructurado (niveles I–V), tablero de camillas/observación, notas de enfermería/evolución horaria y activación de los nodos JSON RIPS `urgencias` y `hospitalizacion`. | Crecimiento hacia IPS de mediana complejidad sin migrar de plataforma ni rehacer la base de datos. |

### Estado del Centro de Soporte Clínico (Cero PHI)
- **S1 (`✅ construida`):** Correlación `X-Request-Id`, páginas de error `403`/`419`/`500`, tickets `SUP-YYYY-00001` con SLA, adjuntos privados con confirmación Cero PHI + purga automática, notas internas Landlord, diagnóstico técnico sin PHI (sin impersonación HCE), correos sin cuerpo, verificación de solicitudes sensibles a `AdminIps` y CSAT redactado.
- **S2 (`✅ construida`):** Incidentes y mantenimientos globales (`/landlord/incidentes`), banner clínico con *«Me afecta también»*, página pública `/estado` y `/api/status` sin PHI, tickets proactivos automáticos (`clinica:support-proactive-check`), detector de duplicados (ventana 2 h) y encuesta trimestral NPS.
- **S3 (`✅ construida`):** Guías contextuales y micro-capacitaciones filtradas por ruta, rol y plan (`/landlord/ayuda` + drawer *«Ayuda de esta pantalla»*), botón *«Promover respuesta a guía»* con revisión Cero PHI obligatoria y checklist de puesta en marcha IPS de 6 pasos.
- **S4 (`🔭 diferido para fase posterior`):** Asistente IA RAG sobre `help_articles` (con `PhiRedactionService`, ZDR, cuota mensual por plan SaaS y cero acceso a BD clínica) — se activará tras acumular preguntas y tickets reales de clientes piloto.
- **S5 (`✅ construida`):** Canales externos **Telegram y WhatsApp Business** configurables a decisión del `AdminIps` de cada clínica (credenciales cifradas, avisos sin cuerpo ni PHI vía cola `integrations`, sin autorización de acciones sensibles por chat) y tablero comunitario de sugerencias moderado y anónimo (`/landlord/sugerencias`).

---

## 4. Indicadores de Éxito (KPIs de Producto)

* **Usabilidad:** Tiempo promedio de documentación de una consulta estándar `< 3 minutos`; adopción autónoma de un médico nuevo `< 2 horas` de inducción.
* **Calidad RIPS:** Tasa de aprobación en primer intento ante el MUV `>= 95%`; `0` facturas vencidas fuera del plazo legal de 22 días hábiles.
* **Operación de Agenda:** Reducción de inasistencias (*no-show*) `>= 30%` tras activar recordatorios; `0` solapamientos de citas en jornadas de especialistas visitantes.
* **Disponibilidad y Seguridad:** Disponibilidad objetivo `>= 99.9%`; `0` incidentes de fuga de datos entre tenants o exposición de PHI hacia servicios externos.
