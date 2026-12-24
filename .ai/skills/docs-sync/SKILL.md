---
name: docs-sync
description: >-
  Guardián de la veracidad documental de clinica-core. Usar al finalizar un
  módulo, fase o cambio estructural para contrastar docs/ y README contra el
  código real, corregir derivas de cifras o arquitectura, verificar que no haya
  PHI ni secretos en documentos y actualizar docs/HANDOFF_SESION.md.
---

# Docs Sync — Documentación Verificada y Sincronizada

## Regla de Oro

**La documentación siempre se contrasta contra el código real, nunca contra otra
documentación.** Nunca escribas que algo funciona, pasa pruebas o está completo
sin haberlo verificado con un comando en la sesión actual.

Idioma: español (Colombia), técnico, conciso y sin marketing.

---

## Mapa Documental de `clinica-core`

| Tipo de cambio | Documento a actualizar |
|---|---|
| Reglas legales/normativas de salud Colombia | `docs/01_marco_normativo_y_mercado.md` |
| Entidades, migraciones, MER, multitenancy, Landlord o flujos | `docs/02_arquitectura_y_modelo_datos.md` |
| Seguridad, roles, controles, UX clínica o roadmap | `docs/03_ux_seguridad_y_roadmap.md` |
| FEV-RIPS (Res. 948/2026), MUV, CUV, CUCON o catálogos | `docs/04_especificacion_fev_rips.md` |
| Contrato API v1, webhooks HMAC, Fluvia ERP o Fluvia SaaS | `docs/06_integracion_clinicas_fluvia.md` |
| Alcance MVP, historias de usuario o estado de fases | `docs/07_planificacion_mvp_y_backlog.md` |
| Stack técnico, Laravel Boost, PHPStan, Pest, comandos CLI o skills | `docs/08_stack_laravel_boost_y_entorno.md` |
| Tokens, componentes `<x-stark-*>`, Stark Sand o `unslop` | `docs/09_sistema_diseno_stark_sand.md` |
| Docker, `.env*.example`, seguridad de contenedores o despliegue | `docs/10_ambientes_docker_y_seguridad.md` |
| Índice general de documentación | `docs/README.md` |
| Cierre de cualquier sesión relevante | `docs/HANDOFF_SESION.md` |

---

## Procedimiento Paso a Paso

### 1. Inspeccionar el diff real y métricas verificables
Ejecuta comandos reales para obtener cifras actuales antes de afirmar nada:
```bash
git status --short
git diff --stat
git log --oneline -15
ls database/migrations | wc -l
find app/Models -name '*.php' | wc -l
find tests -name '*.php' | wc -l
```

### 2. Auditar deriva documental y veracidad
Para cada archivo tocado por el cambio, verifica en el documento correspondiente:
- **Cifras consistentes:** versiones de PHP/Laravel/MySQL/Livewire (`composer.json`, `package.json`), conteo de migraciones, modelos, comandos Artisan, rutas y pruebas. Si una cifra aparece en varios documentos, actualiza todas sus copias en el mismo cambio.
- **Rutas, clases y comandos reales:** comprueba con `grep`/`read_file` que toda clase, archivo, ruta o comando citado en `docs/` existe de verdad en el código.
- **Vocabulario único de estado:**
  - `✅ construida` (alcanzable, con pruebas pasando y verificada en sesión)
  - `🟡 parcial (falta …)`
  - `❌ no construida`
  - `📝 desfasada`
  - `🔭 plan futuro`
- **Nunca** escribir «✅ con pendientes» ni «100 %» cuando falte una pieza.

### 3. Higiene y Seguridad Documental (Cero PHI / Cero Secretos)
- Verifica que ningún archivo en `docs/` contenga datos reales de pacientes/PHI, tokens, secretos HMAC, contraseñas, IPs privadas o credenciales reales (usar siempre marcadores `<TOKEN>`, `base64:...`).
- Verifica que no haya archivos temporales ni volcados de errores versionados en la raíz del repositorio.
- Verifica enlaces internos rotos entre archivos de `docs/`.

### 4. Diagramas Vivos (Mermaid Inline)
Cuando un cambio introduzca nuevas tablas clave o un flujo transaccional/integración nueva (por ejemplo Landlord SaaS, webhooks HMAC, RIPS/MUV o HCE), actualiza o agrega diagramas Mermaid (`flowchart`, `sequenceDiagram`, `erDiagram`) en el documento correspondiente sin inventar entidades ni pasos inexistentes.

### 5. Actualizar `docs/HANDOFF_SESION.md`
Registra al cierre de la sesión:
- Fecha y alcance cerrado.
- Resumen de archivos creados/modificados y migraciones aplicadas.
- Resultados reales ejecutados de Pint, PHPStan, Pest, `unslop`, Docker audit y MySQL 8.4.
- Decisiones tomadas y pendientes abiertos claros para la siguiente sesión.

---

## Formato de Salida Obligatorio

1. **Mapa cambio → documento:** qué cambió en código y qué documentos se revisaron/actualizaron.
2. **Tabla de hallazgos de deriva documental:**

| # | Severidad | Documento | Afirmación / Omisión | Realidad verificada | Comando de verificación | Acción |
|---|---|---|---|---|---|---|

Severidades: `🔴 ALTA` (induce error técnico/operativo), `🟡 MEDIA` (desactualizada), `⚪ BAJA` (formato/enlaces).

3. **Resumen de cambios aplicados en `docs/`** (ediciones mínimas y revisables, sin reescribir documentos completos innecesariamente).
4. **Confirmación de actualización de `docs/HANDOFF_SESION.md`.**
