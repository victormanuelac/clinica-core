# Reglas Normativas del Sector Salud (Colombia) y Estándares OMS

## 1. Inmutabilidad de la Historia Clínica (Res. 1995/1999 y Res. 839/2017)
- Una atención o evolución clínica con estado `closed` / `signed` es **estrictamente INMUTABLE**.
- **PROHIBIDO** permitir `UPDATE` o `DELETE` (físico o lógico) sobre evoluciones, diagnósticos u órdenes médicas firmadas.
- Cualquier corrección posterior DEBE crearse como una **Nota Aclaratoria** (`clinical_addenda`) vinculada al registro original, con sello de tiempo, autor y motivo, preservando intacto el registro previo.
- Al cerrar una atención se debe generar un hash criptográfico de integridad (`sha256` del contenido canónico + timestamp + profesional firmante).

## 2. Privacidad de Datos Sensibles PHI/PII (Ley 1581 de 2012)
- Los datos personales sensibles y de salud (identificación, dirección, teléfono, notas clínicas, diagnósticos, adjuntos) DEBEN cifrarse en reposo (casts `encrypted` de Laravel o almacenamiento cifrado en disco/S3) y transmitirse únicamente por TLS.
- **PROHIBIDO** escribir PHI/PII (nombres de pacientes, cédulas, diagnósticos, notas clínicas o payloads completos de HCE) en archivos de log (`Log::*`), trazas de OpenTelemetry, URLs (query strings) o mensajes de excepción. Loguear únicamente IDs/UUIDs internos y códigos de error.
- **Google Calendar Sync (Gmail):** Al sincronizar citas con Google Calendar del médico, enviar únicamente datos mínimos no clínicos (título genérico como `"Consulta - [Iniciales o Código Cita]"` y horario). **PROHIBIDO** enviar número de cédula, diagnósticos o motivos de consulta al calendario de Google.
- **Entorno local:** Nunca usar datos reales de pacientes en desarrollo ni pruebas (usar únicamente Factories con datos ficticios).

## 3. FEV-RIPS y Validación MUV (Resolución 948 de 2026)
- La Resolución 948 de 2026 reemplaza la derogada Resolución 2275 de 2023. Toda la implementación debe seguir `docs/04_especificacion_fev_rips.md`.
- Toda atención facturable debe capturar desde el flujo clínico (sin doble digitación): código **CUPS**, diagnóstico **CIE-10** (y preparación para **CIE-11**), finalidad, causa externa, modalidad de atención y vínculo al contrato pagador (**CUCON** generado por SIIFA).
- Soportar los flujos: **FEV + RIPS**, **RIPS sin factura** y **Notas de Ajuste de RIPS** (corrección clínica sin alterar montos de la factura).
- La validación contra el **MUV** (API Docker oficial o pasarela) DEBE ejecutarse de forma asíncrona en cola Redis, persistiendo el payload JSON versionado, los códigos de error por regla en `rips_validation_errors` y el **CUV** en `rips_transmissions`.
- Mantener control visible del plazo legal de **22 días hábiles** para radicación.

## 4. Interoperabilidad e IA Clínica (Res. 1888/2025 y Res. 1644/2026)
- Estructurar diagnósticos, medicamentos y procedimientos compatibles con mapeo futuro a **HL7 FHIR R4 / RDA (IHCE)**.
- Cualquier funcionalidad futura asistida por IA (ej. escriba clínico o autocodificador CIE/CUPS) DEBE: (a) desidentificar PII antes de salir del backend, (b) registrar aviso previo al paciente, (c) requerir validación y firma explícita del profesional humano (*human-in-the-loop*) y (d) evitar diagnóstico o prescripción autónoma (riesgo de clasificación SaMD ante INVIMA).