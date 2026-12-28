# Rebuilds the separate DEMO database (fcc_erp_demo) with sample data in every module, start to end,
# and starts it on http://127.0.0.1:8001 (login admin / password, unit 1).
# The real database (fcc_erp, port 8000) is never touched.
#
#   powershell -ExecutionPolicy Bypass -File scripts\demo-db.ps1            rebuild + serve
#   powershell -ExecutionPolicy Bypass -File scripts\demo-db.ps1 -NoServe   rebuild only
#
# MySQL must be running. The first time, create the database as root:
#   CREATE DATABASE fcc_erp_demo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
#   GRANT ALL PRIVILEGES ON fcc_erp_demo.* TO 'fcc_erp'@'localhost';
param([switch]$NoServe)

$ErrorActionPreference = 'Stop'
Set-Location (Split-Path $PSScriptRoot -Parent)
$env:DB_DATABASE = 'fcc_erp_demo'

php artisan migrate:fresh --seed --seeder=DemoAllSeeder --force
if ($LASTEXITCODE -ne 0) { throw 'Demo data was not loaded.' }

if (-not $NoServe) {
    Write-Host 'Demo ERP: http://127.0.0.1:8001  (admin / password)'
    php artisan serve --host=127.0.0.1 --port=8001
}
