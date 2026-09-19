@echo off
setlocal
cd /d "%~dp0"
where php >nul 2>&1
if errorlevel 1 (
    echo PHP was not found. Open this launcher where PHP is available.
    pause
    exit /b 1
)
php tools/verify-development.php
if errorlevel 1 (
    pause
    exit /b 1
)
php artisan migrate:status --no-interaction
if errorlevel 1 (
    pause
    exit /b 1
)
echo CONSULTA.AI development opens at http://127.0.0.1:8001
echo Keep this window open while using the development copy.
powershell -NoProfile -File "tools\start-development-reminders.ps1"
if errorlevel 1 echo Reminder startup failed. Check the development reminder log.
start "" "http://127.0.0.1:8001"
php artisan serve --host=127.0.0.1 --port=8001 --no-reload
