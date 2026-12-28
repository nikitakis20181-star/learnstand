#!/usr/bin/env bash
# Поднимает всё одной командой: контейнеры, модуль, курс. Повторный запуск безопасен.
set -euo pipefail
cd "$(dirname "$0")"
dc() { docker compose --env-file settings.env "$@"; }
port=$(grep '^PORT=' settings.env | cut -d= -f2 | tr -d '\r')

dc up -d
echo "Жду сайт (первый запуск занимает несколько минут)..."
for i in $(seq 1 120); do
    curl -fsS -o /dev/null "http://localhost:$port/login/index.php" && break
    [ "$i" = 120 ] && { echo "Сайт не ответил. Журнал:"; dc logs --tail 50 platform; exit 1; }
    sleep 5
done
dc cp ../plugin/watchproof/. platform:/var/www/html/public/local/watchproof
dc exec -T platform php /var/www/html/admin/cli/upgrade.php --non-interactive
dc cp ./. platform:/tmp/setup
dc exec -T platform php /tmp/setup/setup.php /var/www/html /tmp/setup
echo "Готово: http://localhost:$port"
