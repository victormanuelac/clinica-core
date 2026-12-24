---
name: release-governance
description: >-
  Gobierna el versionado semántico (SemVer 2.0.0), la bitácora CHANGELOG.md y
  las etiquetas Git de clinica-core. Usar antes de hacer commit/merge a main, al
  cerrar una fase o módulo completo, o cuando el usuario solicite auditar o
  estampar una nueva versión.
---

# Release Governance — Versionado Semántico (SemVer 2.0.0) y CHANGELOG

## Objetivo

Evaluar objetivamente el impacto real de los cambios en `clinica-core`, definir
el incremento SemVer 2.0.0 (`MAJOR`, `MINOR` o `PATCH`), preparar la entrada de
`CHANGELOG.md` (formato [Keep a Changelog 1.1.0](https://keepachangelog.com/es-ES/1.1.0/))
y emitir el comando exacto de etiqueta Git (`git tag -a`), anunciando únicamente
lo verificado.

---

## Prerrequisito Obligatorio

Antes de recomendar un tag de release:
1. Verificar que el cambio pasó **`code-evaluator`** con `[VEREDICTO: APROBADO]` (o dejar explícito si aún está pendiente).
2. Confirmar que las compuertas del proyecto estén en verde (Pint, PHPStan nivel 7, Pest, `unslop`, auditoría Docker y MySQL 8.4 cuando aplique).
3. **Nunca** ejecutar `git push` ni crear tags sin confirmación explícita del usuario.

---

## Procedimiento Paso a Paso

### 1. Detección del Estado Base y Diferencial Real
```bash
git describe --tags --abbrev=0 2>/dev/null || echo "SIN_TAGS"
git tag -l -n1
git status --short
git log --oneline -15
```
- Si no existen etiquetas todavía en el repositorio, se parte de la línea base pre-1.0 (`v0.1.0` para el núcleo clínico inicial y `v0.2.0` para el primer módulo `MINOR` posterior, o `v0.1.0` si es el primer corte oficial).
- Si existe un tag previo `<last_tag>`, inspeccionar el diferencial real:
```bash
git log <last_tag>..HEAD --oneline
git diff <last_tag>..HEAD --stat
```
- Si hay cambios aún sin commit en el árbol de trabajo, incluirlos explícitamente en el análisis (`git status --short` + `git diff --stat`).

### 2. Matriz de Decisión SemVer 2.0.0 para `clinica-core`

El cambio de mayor impacto determina el incremento:

1. **`MAJOR` (`X.0.0`, o `MINOR` documentado como breaking mientras se está en `0.y.z`):**
   - Rompimiento de contratos normativos externos: JSON FEV-RIPS (Res. 948/2026), payload MUV o contrato API/webhooks con Fluvia ERP / Fluvia SaaS (`/api/webhooks/fluvia-saas`).
   - Migraciones destructivas (`DROP TABLE`, `DROP COLUMN` incompatible) o alteración de tablas inmutables (`clinical_encounters`, `clinical_evolutions`, `audit_logs`, `landlord_audit_logs`).
   - Cambios incompatibles en cifrado o blind index (`document_hash`) de pacientes o en autenticación/tenancy que rompan despliegues previos.
   - Commits con `BREAKING CHANGE:` o `!:`.

2. **`MINOR` (`0.Y.0`):**
   - Nuevos módulos de negocio (clínicos, Landlord, planes SaaS, facturación, soporte), nuevas páginas Livewire MFC, nuevas Actions/Services, comandos CLI o endpoints web/API retrocompatibles.
   - Migraciones aditivas (nuevas tablas, columnas opcionales, índices) sin romper esquemas existentes.
   - Nuevas cuotas por plan, feature flags o integraciones opcionales.
   - Commits `feat:` / `feat(scope):`.

3. **`PATCH` (`0.0.Z`):**
   - Correcciones de errores (`fix:`), mejoras de concurrencia/bloqueos (`lockForUpdate()`), optimizaciones (`perf:`).
   - Refactorizaciones internas sin romper contratos (`refactor:`).
   - Ajustes UI Stark Sand / `unslop`, hardening Docker, pruebas Pest, Pint, PHPStan o documentación (`test:`, `style:`, `docs:`, `chore:`).

### 3. Reglas para `CHANGELOG.md`
- Seguir Keep a Changelog 1.1.0:
  - `## [Unreleased]` en la parte superior.
  - `## [X.Y.Z] - AAAA-MM-DD` por versión.
  - Subsecciones usadas solo cuando apliquen: `Added`, `Changed`, `Deprecated`, `Removed`, `Fixed`, `Security`.
- **Regla de honestidad:** solo listar como terminado lo que esté `✅` verificado; cualquier entrega parcial debe decir explícitamente `(parcial: falta …)`.

---

## Formato del Dictamen de Salida (Obligatorio)

```markdown
### [DICTAMEN SEMVER: BUMP_PATCH | BUMP_MINOR | BUMP_MAJOR] -> vX.Y.Z

- **Versión Actual:** vX.Y.Z-prev (o `sin tags previos`)
- **Nueva Versión Propuesta:** vX.Y.Z-next
- **Tipo de Incremento:** MAJOR | MINOR | PATCH
- **Estado de Compuertas:** Pint / PHPStan / Pest / `unslop` / Docker / MySQL 8.4
- **Justificación Técnica:**
  - [Motivo concreto basado en diff y commits reales]
- **Archivos Clave Afectados:**
  - `ruta/al/archivo.php`
- **Comando Git Tag Recomendado (tras commit en `main`):**
  `git tag -a vX.Y.Z-next -m "Release vX.Y.Z-next: <resumen conciso>"`
- **Entrada para CHANGELOG.md:**
  [Bloque Markdown listo para CHANGELOG.md]
```

## Checklist de Salida
- [ ] Última etiqueta Git verificada con comando real.
- [ ] Diff real analizado (incluyendo cambios sin commit si existen).
- [ ] Incremento SemVer 2.0.0 validado contra criterios clínicos/normativos.
- [ ] Veredicto de `code-evaluator` y compuertas verificados.
- [ ] Entrada de `CHANGELOG.md` redactada sin anunciar nada no verificado.
