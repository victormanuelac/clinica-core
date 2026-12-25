---
name: branch-flow-governance
description: >-
  Gobierna el flujo oficial de ramas Git e integración continua de clinica-core:
  rama por cambio desde develop (feature/, fix/, refactor/, docs/, chore/),
  compuerta local completa simulando CI + code-evaluator antes del PR a develop
  (sin gastar minutos de pruebas CI en GitHub para develop), y promoción
  develop → main con CI completo en GitHub (timeout-minutes: 8) y confirmación
  explícita del usuario. Usar antes de iniciar cualquier cambio, antes de hacer
  commit/PR o al promover cambios a develop o main.
---

# Branch Flow Governance — Flujo de Ramas, CI Local en `develop` y CI en `main`

## Principio Rector

1. **Prohibidos los commits directos en `develop` y `main`.** Todo cambio —incluyendo
   documentación y mantenimiento— se trabaja en su propia rama creada desde `develop`.
2. **Regla estricta de cuota GitHub Actions:**
   - **Ramas de trabajo y `develop`:** las pruebas de CI **NO se ejecutan en GitHub**.
     Toda la compuerta se corre y verifica **al 100 % en local** simulando idénticamente
     lo que correría en GitHub (`bash bin/ci-local.sh` + migraciones MySQL 8.4 + `code-evaluator`).
   - **Promoción `develop` → `main`:** aquí **SÍ corre el CI completo en GitHub Actions**
     (`.github/workflows/tests.yml`, `timeout-minutes: 8`, caché de Composer y npm,
     `concurrency: cancel-in-progress: true`), verificado con `gh pr checks <n> --watch`,
     y el merge final a `main` requiere **siempre confirmación explícita del usuario**.

---

## 1. Convención Obligatoria de Ramas

Toda rama debe crearse desde `develop` actualizado con prefijo por tipo + `kebab-case`:

| Prefijo | Cuándo usarlo | Ejemplo |
| :--- | :--- | :--- |
| `feature/` | Nueva funcionalidad o módulo | `feature/soporte-s1-cero-phi` |
| `fix/` | Corrección de bug o incidente | `fix/rips-nota-rs-cucon` |
| `refactor/` | Refactorización interna sin cambio funcional | `refactor/agenda-slot-builder` |
| `docs/` | Documentación, handoff o gobernanza | `docs/sync-landlord-contrato` |
| `chore/` | Dependencias, CI, Docker, mantenimiento | `chore/ci-only-on-main` |

```bash
git fetch origin
git show-ref --verify --quiet refs/heads/develop || git branch develop main
git checkout develop
git pull --ff-only origin develop 2>/dev/null || true
git checkout -b <tipo>/<descripcion-kebab-case>
```

---

## 2. Compuerta Local Obligatoria Pre-PR hacia `develop` (Simulación Exacta de CI)

**NUNCA** subir una rama ni fusionar un PR a `develop` sin pasar al 100 % en local
todas las verificaciones equivalentes al CI:

1. **Runner local unificado (`bash bin/ci-local.sh`):**
   - `./vendor/bin/pint --parallel --test` → `PASS`
   - `./vendor/bin/phpstan analyse --memory-limit=1G` (nivel 7) → `[OK] No errors`
   - `php artisan test` (suite completa, incluye `tests/Feature/ArchTest.php`) → `100% passed`
   - `node .ai/skills/unslop/scripts/detect.js --platform web resources/views resources/css` → `0 findings`
   - `bash bin/audit-docker-security.sh` → `0 FAIL`
2. **Build Vite** (cuando se modifiquen vistas, CSS o JS): `npm run build` sin errores.
3. **Migraciones reales en MySQL 8.4** (si hubo cambios de esquema): `migrate` + `migrate:rollback` + `migrate` + `clinica:pilot-readiness`.
4. **Gatekeeper de código:** ejecutar **`code-evaluator`** → `[VEREDICTO: APROBADO]`.
5. **Veracidad documental:** ejecutar **`docs-sync`** (`docs/` sincronizados + `docs/HANDOFF_SESION.md`).

---

## 3. Integración a `develop` mediante Pull Request (0 minutos CI en GitHub)

Una vez aprobada la compuerta local:

```bash
git push -u origin <rama>
gh pr create --base develop --head <rama> --title "<tipo>: <resumen conciso>" --body "<resumen + evidencia completa de compuerta local>"
gh pr merge <numero_pr> --merge --delete-branch
git checkout develop
git pull --ff-only origin develop
git branch -d <rama> 2>/dev/null || true
```

*(En `develop` no se dispara CI de pruebas en GitHub para conservar la cuota mensual).*

---

## 4. Promoción `develop` → `main` (CI Completo en GitHub + Confirmación Explícita)

**NUNCA** fusionar a `main` sin CI en verde en GitHub y **confirmación explícita del usuario**.

1. Ejecutar **`release-governance`** (SemVer 2.0.0, `CHANGELOG.md` y comando `git tag -a`).
2. Abrir PR `develop` → `main` (esto dispara `.github/workflows/tests.yml` en GitHub con `timeout-minutes: 8`):
   ```bash
   gh pr create --base main --head develop --title "Release vX.Y.Z: <resumen>" --body "<resumen + CHANGELOG>"
   gh pr checks <numero_pr> --watch
   ```
3. Con los checks de GitHub en **verde**, presentar el resultado al usuario y pedir confirmación explícita.
4. Solo tras la confirmación del usuario:
   ```bash
   gh pr merge <numero_pr> --merge
   git checkout main
   git pull --ff-only origin main
   git tag -a vX.Y.Z -m "Release vX.Y.Z: <resumen conciso>"
   git push origin main --tags
   ```

Ante cualquier duda o conflicto, **detenerse y consultar al usuario**.

---

## 5. Reporte Obligatorio de Cierre

```markdown
### Reporte de Integración por Ramas

| Etapa | Estado | Evidencia |
|---|---|---|
| Rama de trabajo | ✅ / 🟡 | `<tipo>/<slug>` |
| Compuerta CI local (`bin/ci-local.sh`) + `code-evaluator` | ✅ / ❌ | Pint, PHPStan L7, Pest, `unslop`, Docker, `[VEREDICTO: APROBADO]` |
| PR hacia `develop` (0 min CI GitHub) | ✅ / 🟡 | `#<num>` fusionado y rama borrada |
| Promoción `develop → main` (CI en GitHub) | ⏸️ Esperando confirmación / ✅ | PR `#<num>` · `gh pr checks --watch` · confirmación explícita |
```
