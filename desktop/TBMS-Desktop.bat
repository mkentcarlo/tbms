@echo off
REM TBMS Desktop Launcher
REM This script starts the server and opens the app in the browser

cd /d "%~dp0\.."

REM Start the server and open TBMS in the default browser
set PHP_CMD=php
if exist "php\php.exe" set PHP_CMD=php\php.exe

echo Starting TBMS server...
start /min "" "%PHP_CMD%" artisan serve --host=127.0.0.1 --port=8000

timeout /t 3 /nobreak >nul

REM Open in default browser (minimized)
start /min "" "http://127.0.0.1:8000"

echo TBMS is starting. Check your browser or system tray.
