# Documentación Técnica y Funcional — App Clínica (Colombia)

Sistema SaaS multi-tenant de **Historias Clínicas Electrónicas (HCE)**, **agendamiento de citas** (con sincronización Google Calendar y especialistas visitantes recurrentes) y **gestión clínica ambulatoria** preparada para escalar a urgencias, integrado vía API con **Fluvia ERP** para la gestión administrativa.

## Mapa de Artefactos

| Archivo | Propósito | Cuándo consultarlo |
| :--- | :--- | :--- |
| `01_marco_normativo_y_mercado.md` | Normativa colombiana vigente (Res. 1995/1999, Ley 1581/2012, Ley 2015/2020, Res. 1888/2025, Res. 948/2026, Res. 1644/2026), estándares OMS, glosario y comparativa de mercado. | Antes de diseñar reglas de negocio clínicas o legales. |
| `02_arquitectura_y_modelo_datos.md` | Arquitectura cloud, MER completo (incluye escalabilidad a urgencias, Google Calendar OAuth2, especialistas visitantes y tablas FEV-RIPS) y diagramas de secuencia. | Antes de crear migraciones, modelos Eloquent o relaciones. |
| `03_ux_seguridad_y_roadmap.md` | Principios UX de curva de aprendizaje corta, controles de ciberseguridad en salud y roadmap por fases. | Al diseñar pantallas Livewire/Blade o controles de seguridad. |
| `04_especificacion_fev_rips.md` | Estructura JSON RIPS (Res. 948/2026), integración con API Docker MUV, manejo de CUV, CUCON, semáforo de 22 días hábiles y Notas de Ajuste. | Al implementar facturación en salud y validación MUV. |
| `05_guia_vistas_funcionales.html` | Prototipo visual interactivo de las 4 vistas estándar (Agenda + Gmail Sync + Visitantes, HCE en 3 columnas, Tablero FEV-RIPS/MUV y Contratos CUCON). | Como referencia visual antes de maquetar vistas. |
| `06_integracion_clinicas_fluvia.md` | Frontera de responsabilidades con Fluvia ERP, módulos encendidos/apagados, contrato API v1, idempotencia y webhooks HMAC. | Antes de integrar terceros, caja, cartera, inventario u honorarios. |
| `07_planificacion_mvp_y_backlog.md` | Alcance del MVP, 13 historias de usuario con criterios de aceptación y cronograma de 8 sprints (16 semanas). | Al planificar y ejecutar cada sprint de desarrollo. |
| `08_stack_laravel_boost_y_entorno.md` | Stack confirmado (PHP/Laravel, MySQL 8.4, Livewire + Blaze, Spatie Permission, Laravel Boost), arquitectura de carpetas y flujo de calidad. | Al configurar el entorno local, CI/CD o nuevos módulos. |
| `09_sistema_diseno_stark_sand.md` | Sistema de diseño **Stark Sand** adaptado a `clinica-core` (tokens, tipografía Space Grotesk + Figtree, sombras brutales, componentes `<x-stark-*>` y reglas de accesibilidad). | Antes de crear o modificar cualquier vista Blade/Livewire o token CSS. |
| `10_ambientes_docker_y_seguridad.md` | Ambientes Docker (`dev`, `test`, `prod`), modo de recursos compartidos (`./bin/dev-up` / `./bin/dev-down`), comandos de migración, límites de recursos y hardening de seguridad. | Al levantar Docker en local, operar recursos compartidos o preparar staging/producción. |
| `HANDOFF_SESION.md` | Bitácora técnica viva de cierres de fase, métricas verificadas, decisiones tomadas y pendientes abiertos entre sesiones. | Al iniciar o cerrar una sesión de trabajo relevante. |

## Reglas y Skills para Agentes de IA

- Las guías normativas y arquitectónicas obligatorias del repositorio viven en `.ai/guidelines/*.md` y se sincronizan con `php artisan boost:update`.
- Los skills de gobernanza y calidad viven en `.ai/skills/` (`branch-flow-governance`, `code-evaluator`, `docs-sync`, `release-governance`, `stark-sand-ui`, `unslop`, `docker-security-audit`) y se descubren automáticamente en Antigravity vía `.agents/skills.json`.
- Ningún desarrollo debe contradecir dichas reglas ni mezclar datos sensibles de historia clínica (PHI) con el Landlord ni con el ERP externo.