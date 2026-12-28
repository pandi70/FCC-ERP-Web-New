@echo off
rem Nightly MRP run for the FCC ERP, started by the Windows task "FCC ERP Nightly MRP".
rem MySQL is not a Windows service on this PC, so start it first if it is down.
setlocal EnableDelayedExpansion
cd /d "%~dp0.."
set LOG=storage\logs\mrp-nightly.log
set MYSQLD=C:\Program Files\MySQL\MySQL Server 8.4\bin\mysqld.exe
set MYSQLCNF=C:\ProgramData\MySQL\MySQL Server 8.4\my.ini

echo ==== %date% %time% ==== >> "%LOG%"
"%SystemRoot%\System32\tasklist.exe" /fi "imagename eq mysqld.exe" | "%SystemRoot%\System32\find.exe" /i "mysqld.exe" > nul
if errorlevel 1 (
    echo MySQL was not running, starting it >> "%LOG%"
    start "" /b "%MYSQLD%" "--defaults-file=%MYSQLCNF%"
    "%SystemRoot%\System32\timeout.exe" /t 30 /nobreak > nul
)
rem Product Release: copy despatches and lots from the old ERP when FCC_OLD_DB_SERVER and FCC_OLD_DB_NAME are set
rem (with FCC_OLD_DB_USER and FCC_OLD_DB_PASSWORD for a SQL sign-in). Needs the office network.
if defined FCC_OLD_DB_SERVER if defined FCC_OLD_DB_NAME (
    set USERARG=
    if defined FCC_OLD_DB_USER set USERARG=-User "%FCC_OLD_DB_USER%"
    powershell -NoProfile -ExecutionPolicy Bypass -File scripts\export-old-release.ps1 -Server "%FCC_OLD_DB_SERVER%" -Database "%FCC_OLD_DB_NAME%" -OutDir storage\app\old-release !USERARG! >> "%LOG%" 2>&1
    if errorlevel 1 (echo OLD RELEASE EXPORT FAILED >> "%LOG%") else (php artisan release:import-old storage\app\old-release >> "%LOG%" 2>&1)
)
php artisan mrp:run >> "%LOG%" 2>&1
if errorlevel 1 echo MRP RUN FAILED, exit code %errorlevel% >> "%LOG%"
endlocal
