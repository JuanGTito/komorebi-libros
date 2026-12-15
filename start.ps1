param([int]$Port = 8000)
$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
if (-not (Test-Path -LiteralPath 'vendor/autoload.php')) { throw 'Primero ejecuta composer install.' }
Write-Host "Komorebi Libros: http://localhost:$Port" -ForegroundColor Green
$webRoot = Join-Path $PSScriptRoot 'web'
$router = Join-Path $PSScriptRoot 'scripts/router.php'
php -S "127.0.0.1:$Port" -t $webRoot $router
