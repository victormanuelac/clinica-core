# 06. Arquitectura de Integración Dual: App Clínica ↔ Fluvia ERP

**Propósito:** Formalizar la separación de responsabilidades, configuración modular, limitaciones actuales y estándares de seguridad para interconectar la **App Clínica** con **Fluvia ERP** como dos aplicaciones independientes.  
**Base de evaluación de Fluvia:** Corte documental al 20 de diciembre de 2026 (producción `v0.40.0`, PHP 8.5, Laravel 13, MariaDB 12.3, frontend server-driven Blade + Tailwind 4 + Alpine, ADR-002/003/004/005/012/023/024/030/033).

---

## 1. Decisión Arquitectónica: Dos Aplicaciones, Dos Bases de Datos

Mantener **App Clínica** (MySQL 8.4) y **Fluvia ERP** (MariaDB 12.3) como sistemas independientes comunicados únicamente por **API REST servidor-a-servidor + Webhooks HMAC** responde a tres razones críticas:

1. **Aislamiento Legal (Ley 1581 de 2012):** Los datos sensibles de salud (HCE, diagnósticos, fórmulas, anexos médicos) jamás ingresan a la base de datos del ERP comercial.
2. **Estabilidad de Dominio:** Las reglas cambiantes del Ministerio de Salud (Res. 948/2026, SISPRO, MUV, IHCE) evolucionan dentro de la App Clínica sin introducir complejidad ni riesgo en los demás clientes comerciales de Fluvia (talleres, gastrobares, comercios).
3. **Independencia de Despliegue e Infraestructura:** Fluvia opera actualmente sobre AWS Lightsail de 2 GB (ADR-023), recurso insuficiente para convivir con la App Clínica y el contenedor Docker del MUV (que demanda al menos 4 GB de RAM libres por sí solo).

---

## 2. Matriz de Alcance y Responsabilidades

| Dominio | App Clínica (Dueño Clínico y Salud) | Fluvia ERP (Dueño Administrativo) |
| :--- | :--- | :--- |
| **Pacientes y HCE** | 100% dueño: expediente longitudinal, SOAP inmutable, CIE-10/11, CUPS, consentimientos, RDA/IHCE. | Solo almacena **terceros fiscales** (documento, nombre, correo, dirección) sin ningún dato clínico. |
| **Agenda y Visitantes** | 100% dueño: agenda, Google Calendar OAuth2, jornadas de especialistas visitantes recurrentes. | **Apagado (404).** No se usa el módulo de citas ni las notas clínicas parciales de Fluvia. |
| **Facturación Salud (DIAN + MUV)** | **100% dueño:** construye XML con Anexo Sector Salud, transmite vía proveedor tecnológico DIAN, valida JSON RIPS en MUV, gestiona **CUV**, **CUCON** y **Notas de Ajuste RIPS**. | Recibe la factura ya validada (`numero`, `CUFE`, `CUV`, `subtotal`, `copago`, `total`, `vencimiento`) como documento administrativo para alimentar ingresos y cartera. |
| **Caja, Recaudo y Arqueo** | Muestra valor a cobrar en recepción (consulta particular o copago) y dispara cobro vía API BFF. | **100% dueño:** registra el recaudo en efectivo, bancos o billeteras (Nequi, Daviplata, Dale, QR), valida turno abierto y ejecuta el cierre con arqueo ciego. |
| **Cartera (CxC / CxP) y Gastos** | Controla vencimiento legal de 22 días hábiles del MUV y trazabilidad clínica de glosas. | **100% dueño financiero:** gestiona cuentas por cobrar EPS/particulares, abonos parciales, intereses, cuentas por pagar a proveedores, gastos operativos y flujo de caja. |
| **Inventario y Compras** | Registra consumo clínico por procedimiento y, si hay farmacia, controla **lotes, vencimientos (FEFO) y registro sanitario INVIMA**. | **100% dueño de abastecimiento general:** compras a proveedores, bodegas, traslados, auditorías físicas y Kardex valorizado (FIFO transaccional, ADR-003). |
| **Honorarios Visitantes** | Calcula liquidación por citas atendidas y acuerdo de porcentaje/valor fijo de cada especialista visitante. | Registra la cuenta por pagar / gasto operativo y controla su desembolso desde banco o caja. |

---

## 3. Configuración Modular en Fluvia Manager

Para cada clínica cliente se aprovisiona un tenant en **Fluvia Manager** usando la vertical **`personalizado`** (no `servicios_general`, para evitar duplicar agenda y notas clínicas):

* **Módulos ENCENDIDOS:** Clientes y terceros, Proveedores, Compras y gastos operativos, Artículos, Bodegas, Kardex, Facturas de venta (registro administrativo), Notas crédito/débito, Cajas y cuentas, Cierre de caja, Flujo de caja, Cuentas por cobrar y pagar, Usuarios/roles e Informes.
* **Módulos APAGADOS (rutas responden 404):** Citas y agenda, Notas clínicas, Órdenes de servicio, Micrositio/vitrina pública, Taller, Gastrobar/KDS y BOM/manufactura.

---

## 4. Limitaciones Identificadas en Fluvia (Corte Dic 2026) y Mitigaciones

| Limitación en Fluvia | Impacto | Mitigación Definida |
| :--- | :--- | :--- |
| **Facturación Electrónica DIAN no construida** (`MockDianDriver`, sin proveedor real). | Bloqueante si se delegara la emisión fiscal a Fluvia. | La App Clínica emite directamente la FEV-Salud ante un proveedor tecnológico DIAN con Anexo Sector Salud y sincroniza a Fluvia el documento validado. |
| **Sin catálogo de API de negocio ni Webhooks** (`/api/login` retirado con `410 Gone`; tokens en "Mi perfil" parciales). | Impide integración inmediata sin desarrollo previo en Fluvia. | Construir en Fluvia una capa delgada **`API v1`** autenticada por token de tenant con *scopes* + despachador de Webhooks HMAC (incluido en el plan del MVP). |
| **Sin lotes, vencimientos (FEFO) ni registro INVIMA** en inventario. | No apto por sí solo para dispensación farmacéutica regulada. | Usar inventario de Fluvia para insumos generales y compras; mantener control de lote/vencimiento/INVIMA en la App Clínica si se activa módulo de farmacia. |
| **Escala de precios y Notas Crédito/Débito parciales (ADR-012).** | Salud exige múltiples tarifarios (SOAT, ISS, convenios EPS) y ajustes frecuentes. | Gestionar tarifarios por contrato (`CONTRATO_PAGADOR`) en la App Clínica y enviar a Fluvia montos ya liquidados. |
| **Comisiones sin reglas de liquidación definidas.** | Necesario para pagos a especialistas visitantes. | Calcular el valor a pagar en la App Clínica y enviarlo a Fluvia como causación de Cuenta por Pagar (CxP). |
| **Infraestructura actual Lightsail 2 GB (ADR-023).** | Riesgo de saturación si comparte recursos con servicios clínicos/MUV. | Mantener instancias separadas y comunicación asíncrona con timeouts y reintentos. |

---

## 5. Estándares de Seguridad para la Integración

1. **Comunicación exclusiva Servidor-a-Servidor (Patrón BFF):** El navegador del usuario clínico nunca recibe el token de Fluvia ni realiza peticiones directas a Fluvia.
2. **Autenticación y Aislamiento de Tenant:** Token API dedicado por clínica (almacenado con cast `encrypted` en la App Clínica) con *scopes* granulares (`erp:terceros`, `erp:caja`, `erp:cartera`, `erp:inventario`, `erp:cxp`) + cabecera/host explícito del tenant (respetando ADR-024 sin fallback).
3. **Política Cero PHI en Tránsito hacia ERP:** Los DTOs salientes hacia Fluvia filtran estrictamente solo campos fiscales/contables. Un test automatizado en Pest verifica que ningún payload contenga diagnósticos ni notas clínicas.
4. **Idempotencia Obligatoria (`Idempotency-Key`):** Todo `POST` financiero incluye una llave UUID determinística por operación en la App Clínica, evitando cobros, facturas o descuentos de stock duplicados ante reintentos de red (compatible con los bloqueos transaccionales de ADR-002 y ADR-003 en Fluvia).
5. **Webhooks Firmados (`Fluvia → App Clínica`):**
   * Cabecera `X-Fluvia-Signature`: `HMAC-SHA256(timestamp + "." + raw_body, webhook_secret)`.
   * Cabecera `X-Fluvia-Timestamp`: rechazo automático de mensajes con diferencia `> 300 segundos` (protección *anti-replay*).
   * Deduplicación local por `event_id` antes de aplicar cambios.
6. **Resiliencia y Bitácora (`erp_sync_logs`):** Todas las escrituras se ejecutan en colas Redis con *backoff* exponencial y panel de reintento manual si Fluvia se encuentra en mantenimiento.

---

## 6. Contrato Mínimo de API v1 y Webhooks a Exponer en Fluvia

### 6.1 Endpoints de Entrada (`App Clínica → Fluvia ERP`)

| Método y Ruta | Scope Requerido | Propósito |
| :--- | :--- | :--- |
| `POST /api/v1/terceros/upsert` | `erp:terceros` | Crear o actualizar paciente o EPS como tercero fiscal (devuelve `fluvia_third_party_id`). |
| `GET /api/v1/cajas/turno-activo` | `erp:caja` | Verificar si existe turno de caja abierto antes de registrar un cobro en recepción. |
| `POST /api/v1/recaudos` | `erp:caja` | Registrar pago particular o copago/cuota moderadora en efectivo, banco o billetera digital. |
| `POST /api/v1/documentos-venta/sincronizar` | `erp:cartera` | Registrar factura de salud validada (`numero`, `CUFE`, `CUV`, totales, vencimiento) para alimentar ingresos y CxC. |
| `POST /api/v1/inventario/consumos` | `erp:inventario` | Descontar insumos médicos consumidos en una bodega específica. |
| `POST /api/v1/cuentas-por-pagar/honorarios` | `erp:cxp` | Causar cuenta por pagar por jornada liquidada de un especialista visitante recurrente. |

#### Ejemplo de Payload Seguro (`POST /api/v1/documentos-venta/sincronizar`)
```json
{
  "external_reference": "ENC-2026-1042",
  "invoice_number": "CLIN10452",
  "issue_date": "2026-12-21",
  "due_date": "2027-01-22",
  "payer_third_party_id": "fluvia_tp_9901",
  "patient_third_party_id": "fluvia_tp_4420",
  "currency": "COP",
  "subtotal": 85000.00,
  "copay_collected": 4500.00,
  "receivable_total": 80500.00,
  "tax_excluded": true,
  "metadata": {
    "cufe": "a1b2c3d4e5f6...",
    "cuv": "CUV-948-A8F12C90E4",
    "cucon": "CUCON-SIIFA-2026-00491"
  }
}
```

#### Comportamiento acordado

Implementado en Fluvia en la rama `feature/api-v1-clinica-operacion`; las clínicas lo necesitan desplegado para sincronizar.

- **Módulos:** la factura exige el módulo de ventas y los honorarios el de compras. Si está apagado, Fluvia responde 404.
- **Idempotencia:** repetir la misma llave devuelve la respuesta original. La misma llave con datos distintos responde 409.
- **Recaudo:** exige turno abierto. Queda como saldo a favor del paciente y se aplica cuando llega su factura. Si llega después de la factura, se concilia a mano.
- **Factura:** conserva el número y el CUFE de la clínica. Un copago que nunca entró a Fluvia queda pendiente de cobro.
- **Honorarios:** crean una factura de compra en borrador. En Fluvia se revisa la retención y se confirma.
- **Consumos:** la bodega se busca por id o nombre. Se permite stock negativo y se informa.
- **Documentos:** Fluvia no acepta adulto sin identificar, menor sin identificar ni salvoconducto (AS, MS, SI); responde 422.

#### Conectar una clínica

1. En Fluvia, crea el token del usuario de integración con permisos de clientes, ventas, caja, compras e inventario.
2. En Fluvia, ejecuta `php artisan clinica:webhook <negocio> https://<dominio>/api/webhooks/fluvia/<subdominio>` y copia el secreto, que se muestra una sola vez.
3. En la clínica, guarda el token y el secreto en la conexión ERP.

### 6.2 Webhooks de Salida (`Fluvia ERP → App Clínica`)

| Evento | Uso en App Clínica |
| :--- | :--- |
| `cartera.abono_registrado` | (`paid_amount` es el acumulado) Actualiza el saldo pendiente de la factura/glosa en el tablero de facturación clínica. |
| `cartera.factura_pagada` | Marca la factura como recaudada al 100% y cierra su seguimiento financiero. |
| `caja.turno_cerrado` | Muestra alerta en recepción indicando que debe abrirse un nuevo turno en Fluvia para registrar cobros en efectivo. |
| `inventario.stock_bajo` | Dispara alerta preventiva de insumos para coordinación de consultorios. |

---

## 7. Contrato SaaS del Operador: Panel Landlord `clinica-core` ↔ Fluvia ERP

Para la facturación de planes SaaS de `clinica-core`, el **Panel Landlord** utiliza una conexión dedicada e independiente (`landlord_billing_connections`, configurada en `/landlord/facturacion?tab=config`) hacia la cuenta Fluvia ERP del **Operador SaaS** — 100% separada de las conexiones clínicas (`erp_connections`) de cada IPS.

### 7.1 Endpoints API v1 a exponer en el repositorio de Fluvia (`routes/api.php`, `auth:sanctum`)
Tokens generados desde **Mi perfil** (`POST /profile/api-tokens`) y enviados con `Authorization: Bearer <token>`, `X-Tenant-Host` e `Idempotency-Key`:

| Método y Ruta en Fluvia | Payload mínimo | Respuesta esperada |
| :--- | :--- | :--- |
| `POST /api/v1/terceros/upsert` | `external_id`, `document_type: "NIT"`, `document_number`, `full_name`, `email`, `phone`, `city` | `{"fluvia_third_party_id": "..."}` |
| `POST /api/v1/documentos-venta/sincronizar` | `external_reference`, `idempotency_key`, `customer_third_party_id`, `item_code` (SKU del plan), `period_start`, `period_end`, `due_date`, `subtotal`, `tax`, `total` | `{"fluvia_document_id": "...", "invoice_number": "FV-SAAS-...", "pdf_url": "..."}` |
| `GET /api/v1/documentos-venta/{id}/estado` | — | `{"status": "issued\|paid\|voided", "paid_amount": 490000, "payment_reference": "...", "pdf_url": "..."}` |

### 7.2 Webhook Saliente desde Fluvia hacia el Landlord de `clinica-core`
* **Endpoint receptor en `clinica-core`:** `POST https://clinica.cloud/api/webhooks/fluvia-saas`
* **Seguridad:** `X-Fluvia-Timestamp` (tolerancia `<= 300 s`) + `X-Fluvia-Webhook-Signature` (o `X-Fluvia-Signature`) con `HMAC-SHA256(timestamp + "." + rawBody, webhook_secret)` + deduplicación por `event_id`.
* **Eventos soportados:** `cartera.factura_pagada` / `saas.factura_pagada` (activa o reactiva automáticamente el tenant), `cartera.abono_registrado` / `saas.abono_registrado`, `cartera.factura_vencida` / `saas.factura_vencida` (abre días de gracia `past_due`), `cartera.factura_anulada` / `saas.factura_anulada`.
* **Respaldo anti-webhook perdido:** el comando programado `clinica:saas-reconcile-fluvia` (`02:30 COT`) y `clinica:saas-billing-cycle` (`06:00 COT`) garantizan consistencia diaria.
