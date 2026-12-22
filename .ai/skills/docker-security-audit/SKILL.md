---
name: docker-security-audit
description: Audita los ambientes Docker (dev, test, prod), endurecimiento de contenedores, aislamiento de bases de datos/Redis, headers HTTP, prevención de datos demo en producción y cumplimiento Ley 1581 en clinica-app. Usar cuando se modifiquen Dockerfiles, docker-compose.*.yml, configuraciones Nginx, middleware de seguridad, seeders o scripts de despliegue.
---

# Auditoría de Docker y Seguridad por Ambientes (`clinica-app`)

Este skill valida la separación estricta entre **dev**, **test (QA)** y **producción** junto con los controles técnicos obligatorios para una plataforma de salud colombiana (MySQL 8.4 + Redis/Horizon + HCE cifrada).

## Regla de Oro

> **Los datos de prueba viven en dev y test. Producción no los toca jamás.**

## Checklist Obligatorio de Validación

1. **Verificación determinística local:**
   Ejecuta siempre primero:
   ```bash
   bash bin/audit-docker-security.sh
   ```
   Debe terminar con `0` fallos (`exit 0`).

2. **Separación de ambientes y archivos `.env`:**
   - `docker-compose.dev.yml` usa `.env.dev` montado sobre `/var/www/html/.env` (`APP_ENV=local`) para no mezclarse con ningún `.env` externo del host.
   - `docker-compose.test.yml` usa `.env` basado en `.env.test.example` (`APP_ENV=staging`, `BOOST_ENABLED=false`).
   - `docker-compose.prod.yml` usa `.env` basado en `.env.prod.example` (`APP_ENV=production`, `APP_DEBUG=false`, `BOOST_ENABLED=false`, `SESSION_SECURE_COOKIE=true`, `SESSION_ENCRYPT=true`).
   - `.gitignore` permite `.env.*.example` pero bloquea `.env`, `.env.dev`, `.env.test`, `.env.prod`, llaves, certificados y dumps SQL.

3. **Endurecimiento de contenedores (`docker/8.5/Dockerfile` y Compose):**
   - Los contenedores PHP-FPM y Horizon corren como usuario no-root `appuser` (`uid 1000`), evitando archivos de `root` en `storage/`, `bootstrap/cache/` o `public/storage/`.
   - El servicio `vite` en `dev` usa Node sobre glibc (`node:24-bookworm-slim`, `user: 1000:1000`), nunca Alpine/musl (evita `invalid ELF header`).
   - Todos los servicios declaran `security_opt: [no-new-privileges:true]` junto con límites explícitos (`cpus`, `mem_limit` y `pids_limit`) en `dev`, `test`, `prod` y `docker/shared/docker-compose.shared.yml`.
   - En modo compartido local (`bin/dev-up`), solo se reutilizan Redis/Mailpit/MySQL 8.4 ya activos en `dev_shared_net` con aislamiento lógico (`REDIS_DB`, `REDIS_PREFIX`, `HORIZON_PREFIX`) y **jamás** se reutiliza MariaDB como reemplazo de MySQL 8.4.
   - Los contenedores PHP productivos declaran `cap_drop: [ALL]`.
   - En `prod`, `mysql` y `redis` viven exclusivamente en una red `internal: true`, sin puertos publicados al host.
   - En `dev` y `test`, Mailpit (`8025`) solo se enlaza a `127.0.0.1`.

4. **Seguridad HTTP y privacidad PHI (Ley 1581 de 2012):**
   - Nginx (`docker/nginx/snippets/security-headers.conf`) y Laravel (`App\Http\Middleware\SecurityHeaders`) aplican `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy` y bloquean acceso directo a `.env`, archivos ocultos y dumps.
   - Rutas clínicas (`/hce*`, `/pacientes*`, `/agenda*`, `/especialistas*`, `/contratos*`) responden `Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private`.
   - Endpoints de autenticación (`/login`, `/two-factor-challenge`, `/forgot-password`) aplican `limit_req` en Nginx.

5. **Salvaguardas de datos en producción:**
   - `DatabaseSeeder` omite `DemoDataSeeder` cuando `app()->isProduction()`.
   - `DemoDataSeeder` lanza `RuntimeException` si se invoca en producción.
   - `docker/scripts/deploy-prod.sh` exige `APP_DEBUG=false`, ejecuta `backup-db.sh` antes de `php artisan migrate --force` y jamás ejecuta `migrate:fresh`.
   - La creación inicial de administradores en producción se realiza con `php artisan clinica:create-superadmin` (contraseña aleatoria de 24 caracteres mostrada una sola vez).
