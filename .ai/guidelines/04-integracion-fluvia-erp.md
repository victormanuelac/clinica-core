# Reglas de Integración con Fluvia ERP (Arquitectura Dual)

Este proyecto (`App Clínica`) y **Fluvia ERP** son **dos aplicaciones independientes con bases de datos separadas** (MySQL 8.4 aquí; MariaDB 12.3 en Fluvia). Consulta el diseño completo en `docs/06_integracion_clinicas_fluvia.md`.

## 1. Frontera Estricta de Responsabilidades
- **Dueña de lo clínico y regulatorio en salud (`App Clínica`):** Pacientes, HCE, agenda, especialistas visitantes, Google Calendar, FEV-Salud (Anexo Sector Salud DIAN), generación y envío RIPS al MUV, CUV, Notas de Ajuste RIPS y RDA/IHCE.
- **Dueño de lo administrativo (`Fluvia ERP` — vertical `personalizado`):** Terceros fiscales, cajas y cuentas (efectivo, bancos, Nequi, Daviplata, Dale), turnos y cierre de caja con arqueo ciego, cuentas por cobrar (cartera EPS/particulares), cuentas por pagar (proveedores y honorarios), compras, gastos e inventario/Kardex general.
- **PROHIBIDO** usar los módulos de citas o notas clínicas de Fluvia (permanecen apagados / 404).
- **PROHIBIDO** delegar la emisión DIAN actual a Fluvia mientras su módulo DIAN siga en estado simulado (`MockDianDriver`).

## 2. Privacidad: Cero Datos Clínicos hacia Fluvia
- Jamás enviar a Fluvia: diagnósticos (CIE-10/CIE-11), notas clínicas, evoluciones, motivos de consulta, fórmulas, resultados de laboratorio ni anexos médicos.
- Al sincronizar un paciente como tercero en Fluvia, enviar exclusivamente datos fiscales/administrativos: `document_type`, `document_number`, `full_name`, `email`, `phone`, `address` y referencia externa (`external_id`).

## 3. Reglas Técnicas de Comunicación (Patrón BFF)
- **Prohibido** llamar a Fluvia directamente desde el navegador (Alpine/JS). Toda comunicación es servidor-a-servidor a través de `App\Services\Integrations\FluviaClient`.
- Autenticación: Token de API dedicado por tenant almacenado cifrado en BD (`encrypted`) + cabecera explícita del host/tenant de Fluvia (nunca usar `/api/login`, está retirado con 410).
- **Idempotencia obligatoria:** Todo `POST` financiero hacia Fluvia (recaudos, sincronización de documentos de venta, consumos de inventario, causación de honorarios) DEBE incluir cabecera `Idempotency-Key` determinística (ej. UUID del evento en la App Clínica).
- **Resiliencia:** Ejecutar las sincronizaciones mediante Jobs en cola Redis con *backoff* exponencial, timeouts estrictos y tabla local de bitácora de sincronización (`erp_sync_logs`) para reintento manual si Fluvia no responde. La atención médica nunca puede bloquearse por una caída del ERP.
- **Webhooks entrantes (`Fluvia → App Clínica`):** Validar obligatoriamente firma HMAC-SHA256 + ventana de timestamp (anti-replay) + idempotencia por `event_id` antes de actualizar cartera o estado de caja local.