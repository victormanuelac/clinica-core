# Contexto del Proyecto: App Clínica (Colombia)

Esta aplicación es un SaaS multi-tenant en **PHP / Laravel + MySQL 8.4 + Livewire (con `livewire/blaze`) + Tailwind CSS** para:
1. Historias Clínicas Electrónicas (HCE) conforme a normativa colombiana y estándares OMS.
2. Agendamiento de citas con sincronización **Google Calendar (Gmail OAuth2)** por profesional y gestión de **especialistas de visitas recurrentes**.
3. Gestión ambulatoria preparada arquitectónicamente para habilitar un módulo futuro de **urgencias** sin refactorizar el modelo central.
4. Cumplimiento de **FEV-RIPS (Resolución 948 de 2026)** con envío al MUV y persistencia de **CUV** y **CUCON**.
5. Integración vía API con **Fluvia ERP** (aplicación externa separada) exclusivamente para la operación administrativa.

## Fuente de Verdad Documental (`docs/`)

Antes de implementar una funcionalidad nueva, consulta el documento correspondiente en `docs/`:
- Normativa colombiana y glosario: `docs/01_marco_normativo_y_mercado.md`
- MER, tablas, escalabilidad a urgencias y flujos: `docs/02_arquitectura_y_modelo_datos.md`
- UX de curva de aprendizaje corta y seguridad: `docs/03_ux_seguridad_y_roadmap.md`
- JSON RIPS Res. 948/2026, MUV Docker, CUV y Notas de Ajuste: `docs/04_especificacion_fev_rips.md`
- Referencia visual de pantallas estándar: `docs/05_guia_vistas_funcionales.html`
- Frontera y contrato de integración con Fluvia ERP: `docs/06_integracion_clinicas_fluvia.md`
- Alcance del MVP, historias de usuario y sprints: `docs/07_planificacion_mvp_y_backlog.md`
- Stack definitivo y convenciones de entorno: `docs/08_stack_laravel_boost_y_entorno.md`

## Idioma y Convenciones de Nomenclatura
- Código (clases, métodos, variables, migraciones, tablas, columnas): **inglés técnico claro y consistente** (salvo siglas legales colombianas oficiales como `cups`, `cie10`, `cie11`, `rips`, `cuv`, `cucon`, `reps`, `fev`, `muv`, `rda`).
- Interfaz de usuario (UI), mensajes de validación, comentarios de dominio normativo y documentación: **español (Colombia)**.