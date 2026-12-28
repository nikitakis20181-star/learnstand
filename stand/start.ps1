# Поднимает всё одной командой. Повторный запуск безопасен.
Set-Location $PSScriptRoot
function dc { docker compose --env-file settings.env @args; if ($LASTEXITCODE -ne 0) { throw "Ошибка: docker compose $args" } }
$port = ((Get-Content settings.env | Select-String '^PORT=') -split '=')[1].Trim()

dc up -d
Write-Host "Жду сайт (первый запуск занимает несколько минут)..."
$ready = $false
foreach ($i in 1..120) {
    try { Invoke-WebRequest "http://localhost:$port/login/index.php" -UseBasicParsing | Out-Null; $ready = $true; break }
    catch { Start-Sleep 5 }
}
if (-not $ready) { dc logs --tail 50 platform; throw "Сайт не ответил" }
dc cp ../plugin/watchproof/. platform:/var/www/html/public/local/watchproof
dc exec -T platform php /var/www/html/admin/cli/upgrade.php --non-interactive
dc cp ./. platform:/tmp/setup
dc exec -T platform php /tmp/setup/setup.php /var/www/html /tmp/setup
Write-Host "Готово: http://localhost:$port"
