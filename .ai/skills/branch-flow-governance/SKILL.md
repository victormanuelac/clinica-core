---
name: branch-flow-governance
description: >-
  Gobierna el flujo oficial de ramas Git e integración continua de clinica-core:
  rama por cambio desde develop (feature/, fix/, refactor/, docs/, chore/),
  compuerta local completa + code-evaluator antes del PR, Pull Request a develop
  verificado con gh pr checks --watch, validación en staging/develop y promoción
  a main (--no-ff) únicamente con confirmación explícita del usuario. Usar antes
  de iniciar cualquier cambio de código/documentación, antes de hacer commit/PR
  o al promover cambios a develop o main.
---

# Branch Flow Governance — Flujo de Ramas, PR a `develop` y Promoción a `main`

## Principio Rector

**Prohibidos los commits directos en `develop` y `main`.** Todo cambio —incluyendo
documentación y mantenimiento— se desarrolla en su propia rama creada desde
`develop`, se valida al 100 % en local antes de abrir Pull Request, se integra a
`develop` únicamente con CI en verde y solo se promueve a `main` tras validación
de `develop`/staging y **confirmación explícita del usuario**.

---

## 1. Convención Obligatoria de Ramas

Toda rama debe crearse desde `develop` actualizado con uno de estos prefijos y
descripción en `kebab-case`:

| Prefijo | Cuándo usarlo | Ejemplo |
| :--- | :--- | :--- |
| `feature/` | Nueva funcionalidad o módulo | `feature/soporte-s1-cero-phi` |
| `fix/` | Corrección de bug o incidente | `fix/rips-nota-rs-cucon` |
| `refactor/` | Refactorización interna sin cambio funcional | `refactor/agenda-slot-builder` |
| `docs/` | Documentación, handoff o gobernanza | `docs/sync-landlord-contrato` |
| `chore/` | Dependencias, CI, Docker, mantenimiento | `chore/ci-develop-branch` |

### Arranque limpio antes de editar archivos
```bash
git fetch origin
# Si aún no existe develop en el repositorio, inicializarla desde main:
git show-ref --verify --quiet refs/heads/develop || git branch develop main
git checkout develop
git pull --ff-only origin develop 2>/dev/null || true
git checkout -b <tipo>/<descripcion-kebab-case>
```

---

## 2. Compuerta Local Obligatoria Pre-PR (Cero Excepciones)

**NUNCA** subir una rama ni abrir un Pull Request sin verificar en local que el
cambio está al 100 % y que pasan todas las compuertas del CI de `clinica-core`:

1. **Formato:** `./vendor/bin/pint --parallel --test` → `PASS`.
2. **Análisis estático (Larastan nivel 7):** `./vendor/bin/phpstan analyse --memory-limit=1G` → `[OK] No errors`.
3. **Suite completa de pruebas Pest (incluye `ArchTest`):** `php artisan test` → `100% passed`.
4. **Higiene UI Stark Sand:** `node .ai/skills/unslop/scripts/detect.js --platform web resources/views resources/css` → `0 findings`.
5. **Seguridad Docker:** `bash bin/audit-docker-security.sh` → `0 FAIL`.
6. **Migraciones (si hubo cambios de esquema):** `migrate` + `migrate:rollback` + `migrate` + `clinica:pilot-readiness` en MySQL 8.4.
7. **Gatekeeper de código:** ejecutar **`code-evaluator`** y obtener `[VEREDICTO: APROBADO]`.
8. **Veracidad documental:** ejecutar **`docs-sync`** (`docs/` sincronizados + `docs/HANDOFF_SESION.md`).

---

## 3. Integración a `develop` mediante Pull Request (GitHub)

Una vez aprobada la compuerta local:

```bash
git push -u origin <rama>
gh pr create --base develop --head <rama> --title "<tipo>: <resumen conciso>" --body "<resumen + evidencia de compuertas>"
```

### Verificación obligatoria del CI y cuidado de cuota mensual (GitHub Free)
Como GitHub Free tiene cuota limitada de minutos/mes y no impone branch protection
en repos privados:
- `.github/workflows/tests.yml` aplica `timeout-minutes: 8`, `concurrency: cancel-in-progress: true`, `paths-ignore` en documentación, caché de Composer y compuerta rápida (`pint`, `phpstan`, `ArchTest`, `unslop`, `audit-docker-security.sh`) en PR/`develop`, reservando el build Vite + suite completa Pest en GitHub para `main` y `workflow_dispatch` (ya que la suite completa Pest se exige en local antes del PR).
- En todo PR que toque código, verificar siempre con `gh pr checks <numero_pr> --watch` antes de fusionar.

```bash
gh pr checks <numero_pr> --watch
```

- Si algún check de `.github/workflows/tests.yml` falla → corregir en la misma rama, re-validar en local y volver a esperar `gh pr checks <n> --watch` en verde.
- Solo con **todos los checks en verde**, fusionar y limpiar la rama (remota y local):

```bash
gh pr merge <numero_pr> --merge --delete-branch
git checkout develop
git pull --ff-only origin develop
git branch -d <rama> 2>/dev/null || true
```

---

## 4. Validación en `develop` / Staging

Tras el merge a `develop`:
1. Confirmar que el workflow automático disparado sobre `develop` (`.github/workflows/tests.yml` y despliegue staging si existe) finalice en **verde**.
2. Solo con `develop` / staging verificado en verde se puede proponer al usuario el paso a `main`.

---

## 5. Promoción `develop` → `main` (Confirmación Explícita Obligatoria)

**NUNCA** fusionar ni hacer push a `main` sin confirmación explícita del usuario.

1. Ejecutar **`release-governance`** para determinar el incremento SemVer 2.0.0, preparar `CHANGELOG.md` y el comando `git tag -a`.
2. Presentar al usuario: rama/PR integrado en `develop`, resultado del CI/staging, versión propuesta y pedir confirmación explícita.
3. Solo tras recibir el visto bueno del usuario:

```bash
git checkout main
git pull --ff-only origin main
git merge --no-ff develop -m "Merge develop → main: <resumen conciso>"
git tag -a vX.Y.Z -m "Release vX.Y.Z: <resumen conciso>"
git push origin main --tags
```

Ante cualquier duda, conflicto o vacío en el flujo, **detenerse y consultar al usuario**.

---

## 6. Reporte Obligatorio de Cierre

Todo cierre de integración debe entregar esta tabla verificada:

```markdown
### Reporte de Integración por Ramas

| Etapa | Estado | Evidencia |
|---|---|---|
| Rama de trabajo | ✅ / 🟡 | `<tipo>/<slug>` |
| Compuerta local + `code-evaluator` | ✅ / ❌ | Pint, PHPStan L7, Pest, `unslop`, Docker, `[VEREDICTO: APROBADO]` |
| PR hacia `develop` | ✅ / 🟡 | `#<num>` · checks CI en verde / pendiente |
| Limpieza de rama (local/remota) | ✅ / 🟡 | Borrada / activa |
| Estado de `develop` / staging | ✅ / 🟡 | Workflow verde / pendiente |
| Promoción `develop → main` | ⏸️ Esperando confirmación / ✅ | Confirmación explícita del usuario requerida |
```
