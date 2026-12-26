# 10. Ambientes Docker y Seguridad Operativa (`clinica-app`)

Tres ambientes separados con políticas de datos incompatibles entre sí:

> **Los datos de prueba viven en `dev` y `test`. Producción no los toca jamás.**

---

## 1. Cuadro Comparativo de Ambientes

| Aspecto | `dev` (Local) | `test` (QA / Staging) | `producción` |
|---|---|---|---|
| **Compose** | `docker-compose.dev.yml` (`clinica-dev`) | `docker-compose.test.yml` (`clinica-test`) | `docker-compose.prod.yml` (`clinica-prod`) |
| **Plantilla env** | `.env.dev.example` → `.env.dev` | `.env.test.example` → `.env` | `.env.prod.example` → `.env` |
| **`APP_ENV` / `APP_DEBUG`** | `local` / `true` | `staging` / `false` | `production` / `false` |
| **Base de datos** | `mysql:8.4` (`127.0.0.1:3308`) | `mysql:8.4` (solo red interna) | `mysql:8.4` (solo red `internal: true`) |
| **Colas y caché** | `redis:7-alpine` (`127.0.0.1:6380`) + `horizon` | `redis:7-alpine` + `horizon` | `redis:7-alpine` (`internal: true`) + `horizon` + `scheduler` (`clinica_edge` + `clinica_internal`) |
| **Assets / HMR** | `vite` (`127.0.0.1:5174`, glibc) | Build estático en imagen `prod` | Build estático en imagen `prod` |
| **Correo** | Mailpit (`127.0.0.1:8026`) | Mailpit (`127.0.0.1:8025`, túnel SSH/SSM) | SMTP TLS real (sin Mailpit) |
| **Migraciones** | `migrate:fresh --seed` | `migrate:fresh --seed --force` | Backup obligatorio + `migrate --force` |
| **Datos demo** | Sí (`DemoDataSeeder`, sintéticos) | Sí (`DemoDataSeeder`, sintéticos) | **Bloqueado por código** (`RuntimeException`) |

---

## 2. Puesta en Marcha en Desarrollo (`dev`)

1. Prepara `.env.dev`:
   ```bash
   cp .env.dev.example .env.dev
   ```
2. Levanta los contenedores (MySQL 8.4, Redis 7, PHP 8.5-FPM, Horizon, Nginx, Vite, Mailpit):
   ```bash
   docker compose -f docker-compose.dev.yml up -d --build
   ```
3. Inicializa clave de aplicación, recarga las variables de entorno en `app`/`horizon` (porque `env_file: .env.dev` inyectó `APP_KEY=` vacío al crear los contenedores) y ejecuta migraciones con usuario `appuser` (UID `1000`, nunca `root`):
   ```bash
   docker compose -f docker-compose.dev.yml exec -u appuser app php artisan key:generate
   docker compose -f docker-compose.dev.yml up -d --force-recreate app horizon
   docker compose -f docker-compose.dev.yml exec -u appuser app php artisan migrate:fresh --seed
   docker compose -f docker-compose.dev.yml exec -u appuser app php artisan storage:link
   ```
4. Opcional: añade `127.0.0.1 demo.clinica.local clinica.local` a `/etc/hosts` y entra por `http://demo.clinica.local:8090` (puertos dedicados `8090`/`3308`/`6380`/`5174`/`8026` para convivir en paralelo con `fluvia-dev`).

### Usuarios demo sembrados (`APP_ENV != production`)
Contraseña única para ambiente local/QA: `ClinicaDemo2026!`

- `admin@clinica.local` (`AdminIps`)
- `medico@clinica.local` (`Medico`)
- `visitante@clinica.local` (`EspecialistaVisitante`)
- `recepcion@clinica.local` (`Recepcion`)
- `facturador@clinica.local` (`Facturador`)
- `auditor@clinica.local` (`Auditor`)

### Modo recursos compartidos en local (`./bin/dev-up` — recomendado cuando corre `fluvia-dev`)

Si ya existen recursos compartibles corriendo en tu máquina (por ejemplo `fluvia-dev-redis` o servicios de `docker/shared/docker-compose.shared.yml`), **no ejecutes** `docker compose -f docker-compose.dev.yml up -d` a secas (intentaría levantar un segundo MySQL en el puerto `3308` ya ocupado por `dev-shared-mysql84`). Usa el lanzador inteligente `./bin/dev-up`:

> **Regla crítica de permisos:** ejecuta siempre `exec -u appuser app ...` (UID `1000`, igual al del host). Si entras sin `-u appuser`, los logs o caches en `storage/` y `bootstrap/cache/` quedarán a nombre de `root`.

#### 1. Inicio por primera vez (desde cero)

```bash
# 1. Dependencias PHP y JS (una sola vez; o dentro del contenedor tras ./bin/dev-up)
composer install
npm install

# 2. Levantar o reutilizar recursos compartidos (Redis, Mailpit, MySQL 8.4) + app/horizon/nginx/vite
#    (Crea .env.dev, genera APP_KEY, crea la BD clinica_dev en dev-shared-mysql84 y genera .env.dev.shared)
./bin/dev-up

# 3. Enlace simbólico de storage, migraciones y datos demo (catálogos + usuarios sintéticos)
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml exec -u appuser app php artisan storage:link
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml exec -u appuser app php artisan migrate:fresh --seed

# 4. Compilar assets iniciales (para fallback cuando Vite HMR esté detenido)
npm run build
```

Añade en `/etc/hosts` (una sola vez) para habilitar subdominios multi-tenant locales:
```text
127.0.0.1  clinica.local demo.clinica.local
```

Accesos locales:
- **App Clínica:** `http://demo.clinica.local:8090`
- **Mailpit (correos salientes):** `http://127.0.0.1:8025` (si usas `dev-shared-mailpit`)
- **MySQL 8.4 (cliente SQL):** `127.0.0.1:3308` (usuario `clinica` / `clinica_dev_secret`, BD `clinica_dev`)

#### 2. Subir y bajar los contenedores

```bash
# Subir (reutiliza recursos compartidos activos o inicia los que falten)
./bin/dev-up

# Bajar SOLO los contenedores propios de clinica-app (app, horizon, nginx, vite)
# Conserva dev-shared-mysql84, dev-shared-mailpit y fluvia-dev-redis encendidos para otros proyectos
./bin/dev-down

# Bajar clinica-app Y también detener dev-shared-infra (solo si ningún otro proyecto los usa)
./bin/dev-down --prune-shared

# Empezar de cero borrando también los volúmenes del stack compartido (destruye la BD de dev)
./bin/dev-down --prune-shared
docker compose -f docker/shared/docker-compose.shared.yml down -v
```

*(Si necesitas cambiar al modo **standalone** de `docker-compose.dev.yml`, apaga primero el stack compartido con `./bin/dev-down --prune-shared` antes de correr `docker compose -f docker-compose.dev.yml up -d`).*

#### 3. Comandos de migraciones y base de datos

```bash
# Atajo opcional recomendado en ~/.bashrc:
# alias cdev='docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml'

# Ver estado de migraciones
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml exec -u appuser app php artisan migrate:status

# Aplicar migraciones nuevas sin perder datos existentes
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml exec -u appuser app php artisan migrate

# Revertir la última migración (o --step=N para N migraciones)
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml exec -u appuser app php artisan migrate:rollback --step=1

# Rehacer toda la base de datos desde cero con catálogos CIE/CUPS, roles y datos demo
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml exec -u appuser app php artisan migrate:fresh --seed

# Ejecutar solo seeders idempotentes (catálogos / demo) sin borrar registros
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml exec -u appuser app php artisan db:seed
```

#### 4. Operación diaria, Horizon, caché y diagnóstico

```bash
# Ver estado de contenedores y logs en vivo
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml ps
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml logs -f app horizon

# Shell interactivo dentro del contenedor app como appuser
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml exec -u appuser app bash

# Verificar colas Horizon y reiniciar worker tras cambios en jobs o config/horizon.php
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml exec -u appuser app php artisan horizon:status
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml restart horizon

# Limpiar cachés de configuración, rutas y vistas
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml exec -u appuser app php artisan optimize:clear

# Verificar lista de preparación a piloto y correr pruebas dentro de Docker
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml exec -u appuser app php artisan clinica:pilot-readiness
docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml exec -u appuser app php artisan test
```

Cómo funciona `./bin/dev-up` internamente:
1. Detecta si ya existe un contenedor activo de **Redis (`:6379`)**, **Mailpit (`:8025`)** o **MySQL 8.4 (`mysql:8.4`)**; si ya existe, lo conecta a la red `dev_shared_net` y **lo reutiliza sin levantar uno duplicado** (nunca reutiliza `mariadb` de Fluvia para preservar fidelidad MySQL 8.4).
2. Si algún servicio compartible no está arriba, lo levanta una sola vez desde `docker/shared/docker-compose.shared.yml` (`dev-shared-infra`).
3. Crea automáticamente la base de datos `clinica_dev` y aísla Redis usando `REDIS_DB=2`, `REDIS_CACHE_DB=3`, `REDIS_PREFIX=clinica_dev_database_` y `HORIZON_PREFIX=clinica_dev_horizon:`.

---

## 3. Controles de Seguridad y Límites de Recursos

Todos los stacks (`dev`, `test`, `prod` y `shared`) fijan límites explícitos de `cpus`, `mem_limit` y `pids_limit` (más `innodb_buffer_pool_size = 256M` en `docker/mysql/my.cnf`) para evitar consumo excesivo o agotamiento de memoria del host:

| Servicio | `dev` / `shared` | `test` | `prod` | `pids_limit` |
|---|---|---|---|---|
| `app` (PHP-FPM) | `1.5` CPU / `1024m` | `1.5` CPU / `768m` | `2.0` CPU / `1024m` | `128` |
| `horizon` | `1.0` CPU / `512m` | `1.0` CPU / `512m` | `1.5` CPU / `768m` | `128` |
| `scheduler` | Opcional CLI | Opcional CLI | `0.25` CPU / `256m` | `64` |
| `db` (`mysql:8.4`) | `1.5` CPU / `1024m` | `1.5` CPU / `1024m` | `2.0` CPU / `1536m` | `256` |
| `redis` | `0.5` CPU / `256m` | `0.5` CPU / `256m` | `0.5` CPU / `384m` | `64` |
| `nginx` | `0.5` CPU / `128m` | `0.5` CPU / `128m` | `0.5` CPU / `128m` | `64` |
| `vite` / `mailpit` | `1.0` CPU `512m` / `0.25` CPU `128m` | `mailpit` `0.25` CPU `128m` | No incluidos | `128` / `64` |

1. **Contenedores sin privilegios:** usuario `appuser` (`uid 1000`), `no-new-privileges:true`, `cap_drop: [ALL]` en target `prod`, `php_admin_value[disable_functions]` en `docker/8.5/php-fpm-pool.conf` (aislado a FPM web sin afectar Horizon CLI) y `expose_php = Off` en `docker/8.5/php-prod.ini`.
2. **Aislamiento de red en producción:** `db` y `redis` operan exclusivamente dentro de la red Docker `internal: true` sin puertos expuestos al host; `app` y `horizon` se conectan a `clinica_internal` (acceso a DB/Redis) y `clinica_edge` (salida controlada a Fluvia ERP, DIAN, MUV y Google Calendar).
3. **Hardening HTTP, caché clínica y logging JSON sin PHI:** Nginx (`docker/nginx/snippets/security-headers.conf`) + Laravel (`App\Http\Middleware\SecurityHeaders`) aplican `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `CSP`, `limit_req` en login/API y `Cache-Control: no-store` en todas las rutas clínicas y administrativas (`/dashboard`, `/hce*`, `/pacientes*`, `/agenda*`, `/especialistas*`, `/medicos*`, `/usuarios*`, `/consultorios*`, `/contratos*`, `/catalogos*`, `/rips*`, `/auditoria*`, `/soporte*`, `/integraciones/*`, `/landlord*`, `/settings/*`, `/livewire*`). Producción y staging utilizan `LOG_CHANNEL=json_secure` con `RedactPhiLogProcessor` para eliminar PHI/PII y credenciales de los logs.
4. **Respaldo previo cifrado y comandos operativos de administración:**
   - `docker/scripts/backup-db.sh` genera dos archivos cifrados AES-256 (permisos `700`/`600`): la base de datos y los archivos clínicos de `storage/app` (consentimientos, XML FEV, RIPS, acuses y adjuntos). Comprueba ambos antes de depurar los de más de 35 días.
   - **Programación:** cree `~/.config/clinica/backup.env` (permisos `600`) con `BACKUP_ENCRYPTION_PASSPHRASE` y `BACKUP_DIR`, y ejecute una vez `bash docker/scripts/install-backup-cron.sh`. Deja el respaldo diario a las 01:30 y la prueba de restauración los domingos a las 04:30 (hora del servidor), con registro en `~/clinica-backup.log`.
   - **Restauración:** `bash docker/scripts/restore-db.sh <clinica-FECHA.sql.gz.enc> --files <clinica-FECHA.files.tar.gz.enc> --yes`. Los archivos se agregan o reemplazan; nunca se borran.
   - **Claves:** guarde `APP_KEY` y la frase de cifrado fuera del servidor. Los datos clínicos están cifrados con `APP_KEY` y el respaldo no la incluye: sin ella no se pueden leer.
   - **Límite:** las copias quedan en el mismo servidor. La réplica externa (3-2-1) sigue pendiente (`🔭`).
   - `docker/scripts/deploy-prod.sh` (construye y levanta `app`, `horizon`, `scheduler` y `nginx`).
   - `php artisan clinica:create-tenant "Nombre IPS" <subdominio> admin@clinica.com --nit=... --reps=...` aprovisiona una clínica nueva con roles Spatie teams y usuario `AdminIps` (contraseña aleatoria de 24 caracteres mostrada una sola vez).
   - `php artisan clinica:create-landlord-admin operador@clinica.com --role=superadmin` crea o promueve un operador del Panel Landlord central (`/landlord`, protegido con `LANDLORD_REQUIRE_MFA=true` en staging/producción).
   - `php artisan clinica:create-superadmin admin@clinica.com --tenant=<subdominio>` genera o vincula un administrador adicional con contraseña aleatoria de 24 caracteres.
   - `php artisan clinica:import-catalogs {cie10|cie11|cups|medication} <archivo.csv|json>` importa catálogos oficiales SISPRO/CUM de forma idempotente (también disponible desde `/landlord/catalogos`; en las clínicas `/catalogos` es de solo consulta).
   - `php artisan clinica:sync-official-catalogs [cie10 cie11 cups medication] [--dry-run]` descarga los catálogos completos desde SISPRO, OMS e INVIMA. Ejecútalo en cada servidor después de migrar y repítelo cuando cambie la norma; no está programado. Los códigos IUM no se cargan.
   - `php artisan clinica:saas-reconcile-fluvia` (`02:30 COT`) y `php artisan clinica:saas-billing-cycle` (`06:00 COT`) ejecutan la reconciliación nocturna con Fluvia SaaS, emisión automática, ventana de gracia y auto-suspensión por mora.
   - `php artisan clinica:check-rips-deadlines` evalúa el semáforo de 22 días hábiles (incluyendo `RipsSinFactura` sin CUV) y envía alertas sin PHI (programado diariamente a las 07:30 `America/Bogota` mediante el servicio `scheduler` en producción).
   - El cliente MUV (`HttpMuvClient`) soporta `MUV_RIPS_MODE=gateway` (pasarela estándar) y `MUV_RIPS_MODE=docker` (API nativa Docker SISPRO `/api/Auth/LoginSISPRO` + `/api/PaquetesFevRips/{CargarFevRips,CargarRipsSinFactura,CargarNotaAjuste,CargarNC,CargarND}` con `xmlFevFile` en Base64).
5. **Auditoría automatizada:** `bash bin/audit-docker-security.sh` (ejecutado también en GitHub Actions `.github/workflows/tests.yml`) y tests Pest en `tests/Feature/Security/EnvironmentAndSecurityTest.php`.
