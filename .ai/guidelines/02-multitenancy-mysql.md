# Reglas de Multi-Tenancy y MySQL 8.4 LTS

## 1. Aislamiento Multi-Tenant Estricto
- Toda tabla perteneciente a una clínica (IPS) DEBE incluir `tenant_id` (`foreignId()->constrained()->restrictOnDelete()`) como parte de sus índices compuestos principales: ej. `index(['tenant_id', 'created_at'])` o `unique(['tenant_id', 'document_type', 'document_number'])`.
- Todo modelo de dominio clínico o administrativo DEBE usar un trait `BelongsToTenant` que aplique un Global Scope (`TenantScope`) y asigne automáticamente `tenant_id` en `creating`.
- **Prohibido** hacer fallback a un tenant por defecto cuando el dominio/subdominio no está registrado (responder `404`).
- En Jobs en cola (`ShouldQueue`), serializar explícitamente el `tenantId` y restaurar el contexto del tenant y `setPermissionsTeamId($tenantId)` al inicio de `handle()`.

## 2. Estándares MySQL 8.4 LTS
- Motor obligatorio: `InnoDB`, charset `utf8mb4`, collation `utf8mb4_unicode_ci`.
- Toda migración DEBE ser completamente reversible (implementar `down()` correctamente) y segura para despliegues sin downtime (no renombrar ni eliminar columnas en uso en un solo paso en producción).
- Usa tipos exactos:
  - Valores monetarios: `decimal(14, 2)` (nunca `float` ni `double`).
  - Fechas clínicas con hora: `timestamp` o `dateTime` en UTC (presentar en `America/Bogota` en UI y en los JSON/XML normativos colombianos).
  - Payloads extensibles (respuestas MUV, metadata FHIR, reglas de recurrencia): tipo `json`.
- Prohibido interpolar variables en `DB::raw()`, `whereRaw()` o `orderByRaw()`; usar siempre *bindings* parametrizados.

## 3. Concurrencia y Consistencia
- La generación de consecutivos de folios de HCE, facturas de salud, notas de ajuste RIPS y reserva de cupos en agenda (especialmente para especialistas visitantes recurrentes) DEBE ejecutarse dentro de `DB::transaction()` utilizando bloqueo pesimista (`->lockForUpdate()`).
- Diseñar la tabla de atenciones clínicas (`clinical_encounters`) preparada para escalar a urgencias mediante `encounter_type` (enum: `outpatient`, `telemedicine`, `emergency_future`) y soporte extensible para `triage_level` nullable.