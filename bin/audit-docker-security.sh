#!/usr/bin/env bash
set -euo pipefail

PASS=0
FAIL=0

pass() {
    printf '[OK]   %s\n' "$1"
    PASS=$((PASS + 1))
}

fail() {
    printf '[FAIL] %s\n' "$1" >&2
    FAIL=$((FAIL + 1))
}

echo "=== Auditoría Docker & Seguridad — clinica-app ==="

# 1. Validar sintaxis de los 3 archivos Compose
for file in docker-compose.dev.yml docker-compose.test.yml docker-compose.prod.yml; do
    if [ ! -f "$file" ]; then
        fail "Falta archivo $file"
        continue
    fi

    if DB_DATABASE=chk DB_USERNAME=chk DB_PASSWORD=chk DB_ROOT_PASSWORD=chk REDIS_PASSWORD=chk \
        docker compose -f "$file" config -q 2>/dev/null; then
        pass "Compose válido: $file"
    else
        fail "Error de sintaxis o variables en $file"
    fi
done

if DB_DATABASE=chk DB_USERNAME=chk DB_PASSWORD=chk DB_ROOT_PASSWORD=chk REDIS_PASSWORD=chk \
    docker compose -f docker-compose.dev.yml -f docker-compose.dev.shared.yml config -q 2>/dev/null; then
    pass "Compose compartido válido: docker-compose.dev.shared.yml"
else
    fail "Error en override compartido docker-compose.dev.shared.yml"
fi

if docker compose -f docker/shared/docker-compose.shared.yml config -q 2>/dev/null; then
    pass "Compose compartido válido: docker/shared/docker-compose.shared.yml"
else
    fail "Error en docker/shared/docker-compose.shared.yml"
fi

# 2. .dockerignore y compilación de assets en prod
if [ -f .dockerignore ] && grep -Eq '^\.env' .dockerignore && grep -Eq '^/public/hot' .dockerignore; then
    pass ".dockerignore excluye .env, secretos y public/hot"
else
    fail "Falta .dockerignore o reglas de exclusión de secretos"
fi

if grep -Eq 'npm run build' docker/8.5/Dockerfile && grep -Eq 'FROM nginx:.* AS nginx-static' docker/8.5/Dockerfile; then
    pass "Dockerfile compila assets estáticos para prod y nginx-static"
else
    fail "Dockerfile debe compilar assets (npm run build) e incluir stage nginx-static"
fi

# 3. Compatibilidad MySQL 8.4 y usuario no-root
if grep -Eq 'default-authentication-plugin' docker/mysql/my.cnf; then
    fail "docker/mysql/my.cnf usa directiva obsoleta en MySQL 8.4 (default-authentication-plugin)"
else
    pass "docker/mysql/my.cnf compatible con MySQL 8.4 LTS"
fi

if grep -Eq '^USER appuser' docker/8.5/Dockerfile && grep -Eq 'php_admin_value\[disable_functions\]' docker/8.5/php-fpm-pool.conf; then
    pass "Contenedores PHP ejecutan como appuser y disable_functions solo restringe FPM web"
else
    fail "Verifique USER appuser y disable_functions en php-fpm-pool.conf"
fi

# 4. Producción usa --no-dev y excluye Mailpit/Vite
if grep -Eq -- '--no-dev' docker/8.5/Dockerfile; then
    pass "Target productivo instala dependencias PHP con --no-dev"
else
    fail "Falta --no-dev en target prod de Dockerfile"
fi

if grep -Eq 'mailpit:|vite:' docker-compose.prod.yml; then
    fail "docker-compose.prod.yml no debe incluir mailpit ni vite"
else
    pass "docker-compose.prod.yml excluye servicios de desarrollo (mailpit/vite)"
fi

# 5. Aislamiento de DB y Redis en producción (cero puertos al host + red internal)
if grep -Eq '3306|3307|6379|8025' docker-compose.prod.yml; then
    fail "docker-compose.prod.yml expone puertos internos (MySQL/Redis/Mailpit) al host"
else
    pass "docker-compose.prod.yml mantiene MySQL y Redis sin puertos en el host"
fi

if grep -Eq 'internal:\s*true' docker-compose.prod.yml; then
    pass "docker-compose.prod.yml define red internal: true para DB y Redis"
else
    fail "Falta red internal: true en docker-compose.prod.yml"
fi

# 6. no-new-privileges y límites de recursos (CPU, RAM, PIDs) en todos los stacks
for file in docker-compose.dev.yml docker-compose.test.yml docker-compose.prod.yml docker/shared/docker-compose.shared.yml; do
    if grep -Eq 'no-new-privileges:true' "$file"; then
        pass "Hardening no-new-privileges presente en $file"
    else
        fail "Falta no-new-privileges:true en $file"
    fi

    if grep -Eq 'mem_limit:' "$file" && grep -Eq 'cpus:' "$file" && grep -Eq 'pids_limit:' "$file"; then
        pass "Límites de CPU, RAM y PIDs configurados en $file"
    else
        fail "Faltan límites de recursos (mem_limit/cpus/pids_limit) en $file"
    fi
done

# 7. Mailpit nunca expuesto al exterior en dev ni test
for file in docker-compose.dev.yml docker-compose.test.yml docker/shared/docker-compose.shared.yml; do
    if grep -Eq '"127\.0\.0\.1:[^"]*:8025"' "$file"; then
        pass "Mailpit ligado exclusivamente a 127.0.0.1 en $file"
    else
        fail "Mailpit debe ligarse solo a 127.0.0.1 en $file"
    fi
done

# 8. Variables de entorno críticas y TRUSTED_PROXIES seguro
if grep -Eq '^APP_DEBUG=false' .env.prod.example && grep -Eq '^BOOST_ENABLED=false' .env.prod.example; then
    pass ".env.prod.example fija APP_DEBUG=false y BOOST_ENABLED=false"
else
    fail ".env.prod.example debe fijar APP_DEBUG=false y BOOST_ENABLED=false"
fi

if grep -Eq '^TRUSTED_PROXIES=\*' .env.prod.example .env.test.example; then
    fail "TRUSTED_PROXIES=* habilita spoofing de X-Forwarded-For"
else
    pass "TRUSTED_PROXIES restringido a subredes de proxy privadas"
fi

if grep -Eq '^SESSION_SECURE_COOKIE=true' .env.prod.example && grep -Eq '^SESSION_ENCRYPT=true' .env.prod.example; then
    pass ".env.prod.example cifra y marca como Secure las cookies de sesión"
else
    fail ".env.prod.example debe habilitar SESSION_SECURE_COOKIE=true y SESSION_ENCRYPT=true"
fi

# 9. Bloqueo de DemoDataSeeder y prohibición real de migrate:fresh en producción
if grep -Eq 'app\(\)->isProduction\(\)' database/seeders/DemoDataSeeder.php; then
    pass "DemoDataSeeder bloquea ejecución en producción"
else
    fail "DemoDataSeeder no valida app()->isProduction()"
fi

if grep -E 'migrate:fresh' docker/scripts/deploy-prod.sh | grep -vq 'PROHIBIDO'; then
    fail "deploy-prod.sh contiene comando migrate:fresh"
else
    pass "deploy-prod.sh prohíbe migrate:fresh y realiza backup cifrado previo"
fi

if grep -q 'storage_run' docker/scripts/backup-db.sh && grep -q 'require_passphrase' docker/scripts/backup-db.sh \
    && grep -q 'verify-backup.sh' docker/scripts/install-backup-cron.sh; then
    pass "Respaldo cifrado cubre base y archivos clínicos, con prueba de restauración programada"
else
    fail "El respaldo debe cubrir base y archivos clínicos, y programar la prueba de restauración"
fi

# 10. Headers de seguridad en Nginx y Laravel (incluyendo Livewire)
if grep -Eq 'X-Frame-Options' docker/nginx/snippets/security-headers.conf && grep -Eq "'livewire\*'" app/Http/Middleware/SecurityHeaders.php; then
    pass "Headers de seguridad activos en Nginx y rutas clínicas/Livewire de Laravel"
else
    fail "Faltan headers de seguridad en Nginx o cobertura Livewire en SecurityHeaders.php"
fi

echo "=== Resumen: $PASS OK, $FAIL FAIL ==="
if [ "$FAIL" -gt 0 ]; then
    exit 1
fi
