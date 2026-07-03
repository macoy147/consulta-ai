@echo off
setlocal
cd /d "%~dp0"

where php >nul 2>&1
if errorlevel 1 (
    echo PHP was not found. Start this file from a terminal where PHP is available.
    pause
    exit /b 1
)

powershell -NoProfile -Command "try { $r = Invoke-WebRequest -UseBasicParsing -TimeoutSec 2 'http://127.0.0.1:8000'; if ($r.Content -match 'CONSULTA.AI') { exit 0 } }; exit 1" >nul 2>&1
if not errorlevel 1 (
    echo CONSULTA.AI is already running at http://127.0.0.1:8000
    start "" "http://127.0.0.1:8000"
    exit /b 0
)

echo Checking and preparing the CONSULTA.AI MySQL database...
php artisan config:clear
php artisan migrate --seed --force
if errorlevel 1 (
    echo.
    echo MySQL database setup failed.
    echo Start MySQL in XAMPP and make sure the database named consulta_ai_proposal_demo exists, then run this file again.
    pause
    exit /b 1
)

echo.
echo CONSULTA.AI is opening at http://127.0.0.1:8000
echo Keep this window open while using the website. Press Ctrl+C to stop it.
start "" "http://127.0.0.1:8000"
php artisan serve --host=127.0.0.1 --port=8000
