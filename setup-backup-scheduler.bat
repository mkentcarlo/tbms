@echo off
setlocal EnableDelayedExpansion
title TBMS - Automatic Backup Setup
cd /d "%~dp0"
set "TBMS_DIR=%~dp0"
set "TASK=TBMS-Scheduler"

echo ========================================
echo   TBMS - Automatic Backup Setup
echo ========================================
echo.

:: Find PHP 8.2 or newer: Laragon (newest version), then XAMPP, then PATH
set "PHP_EXE="
for /d %%D in ("C:\laragon\bin\php\php-8.*") do call :checkphp "%%D\php.exe"
if not defined PHP_EXE if exist "C:\xampp\php\php.exe" set "PHP_EXE=C:\xampp\php\php.exe"
if not defined PHP_EXE for /f "delims=" %%P in ('where php 2^>nul') do if not defined PHP_EXE set "PHP_EXE=%%P"
if not defined PHP_EXE (
    echo ERROR: PHP 8.2 or newer was not found. Install Laragon, or add PHP to PATH.
    pause
    exit /b 1
)

echo TBMS folder: %TBMS_DIR%
echo PHP:         %PHP_EXE%
echo.
echo   1. Turn ON automatic backups (create the Windows task)
echo   2. Turn OFF automatic backups (remove the Windows task)
echo   3. Make a backup now
echo   4. Show whether the Windows task exists
echo   5. Exit
echo.
set /p choice="Choose 1-5: "

if "%choice%"=="1" goto install
if "%choice%"=="2" goto remove
if "%choice%"=="3" goto backup
if "%choice%"=="4" goto status
exit /b 0

:install
:: run-scheduler.bat runs Laravel's scheduler and logs; run-scheduler.vbs starts it without a window.
> "%TBMS_DIR%run-scheduler.bat" echo @echo off
>> "%TBMS_DIR%run-scheduler.bat" echo cd /d "%TBMS_DIR%"
>> "%TBMS_DIR%run-scheduler.bat" echo "%PHP_EXE%" artisan schedule:run ^>^> "%TBMS_DIR%storage\logs\scheduler.log" 2^>^&1
> "%TBMS_DIR%run-scheduler.vbs" echo Set shell = CreateObject("WScript.Shell")
>> "%TBMS_DIR%run-scheduler.vbs" echo shell.Run """%TBMS_DIR%run-scheduler.bat""", 0, False

schtasks /create /tn "%TASK%" /tr "wscript.exe \"%TBMS_DIR%run-scheduler.vbs\"" /sc minute /mo 1 /f
if errorlevel 1 (
    echo.
    echo ERROR: Could not create the task. Right-click this file and choose "Run as administrator".
    pause
    exit /b 1
)
echo.
echo Done. Automatic backups are ON.
echo Open TBMS ^> Backups in a minute: it should say "Running".
pause
exit /b 0

:remove
schtasks /delete /tn "%TASK%" /f
if errorlevel 1 (echo The task was not found.) else (echo Automatic backups are OFF.)
pause
exit /b 0

:backup
"%PHP_EXE%" artisan backup:database
pause
exit /b 0

:status
schtasks /query /tn "%TASK%" /fo list
if errorlevel 1 echo The task does not exist. Choose 1 to create it.
pause
exit /b 0

:checkphp
if not exist "%~1" exit /b 0
"%~1" -r "exit(version_compare(PHP_VERSION, '8.2', '>=') ? 0 : 1);" >nul 2>&1 && set "PHP_EXE=%~1"
exit /b 0
