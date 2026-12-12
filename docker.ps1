<#
    Те же команды, что в Makefile, но для PowerShell — make в Windows обычно нет.

    Примеры:
        .\docker.ps1 up            # собрать и поднять (http://localhost:8080)
        .\docker.ps1 up-offline    # сборка без packagist: vendor берётся с хоста
        .\docker.ps1 logs
        .\docker.ps1 reset         # удалить контейнеры вместе с данными
#>
param(
    [Parameter(Position = 0)]
    [ValidateSet('up', 'up-offline', 'down', 'reset', 'logs', 'shell', 'migrate', 'seed', 'warm', 'check-net', 'test-api')]
    [string]$Command = 'up'
)

$ErrorActionPreference = 'Stop'

switch ($Command) {
    'up' { docker compose up -d --build }

    'up-offline' {
        # Зависимости ставятся на хосте, образу нужен только Docker Hub
        if (Get-Command composer -ErrorAction SilentlyContinue) {
            composer install --no-dev --prefer-dist
        } else {
                        Write-Host 'composer not found on host - install it or build vendor another way' -ForegroundColor Yellow
        }
        $env:VENDOR_SOURCE = 'local'
        docker compose up -d --build
    }

    'down'  { docker compose down }
    'reset' { docker compose down -v }
    'logs'  { docker compose logs -f app queue scheduler }
    'shell' { docker compose exec app bash }

    'migrate' { docker compose exec app php artisan migrate --force }
    'seed'    { docker compose exec app php artisan db:seed --force }
    'warm'    { docker compose exec app php artisan cache:warm --fresh }

    'check-net' {
        docker run --rm debian:bookworm-slim sh -c 'apt-get update >/dev/null 2>&1 && echo "debian: ok"'
        docker run --rm composer:2 sh -c 'composer diagnose 2>&1 | tail -3'
    }

    'test-api' {
        curl.exe -s http://localhost:8080/api/v1/banks | Select-Object -First 1
        curl.exe -s "http://localhost:8080/api/v1/offers?per_page=3" | Select-Object -First 1
    }
}
