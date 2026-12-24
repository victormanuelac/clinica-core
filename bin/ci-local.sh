#!/usr/bin/env bash
set -euo pipefail

echo "=== Compuerta CI Local Completa (clinica-core) ==="

docker run --rm \
    --user "$(id -u):$(id -g)" \
    -e APP_KEY="base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    clinica-dev-app:latest \
    bash -lc './vendor/bin/pint --parallel --test && ./vendor/bin/phpstan analyse --memory-limit=1G && php artisan test'

node .ai/skills/unslop/scripts/detect.js --platform web resources/views resources/css
bash bin/audit-docker-security.sh

echo "=== Compuerta CI Local: 100% EN VERDE ==="
