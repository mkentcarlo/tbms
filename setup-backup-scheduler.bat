@echo off
setlocal
title TBMS - Automatic Backup Setup
cd /d "%~dp0"
set "TBMS_DIR=%~dp0"
set "TASK=TBMS-Scheduler"

echo ========================================
echo   TBMS - Automatic Backup Setup
echo ========================================
echo.

:: Find a PHP 8.2+ that can talk to MySQL (pdo_mysql): Laragon (newest that works), then XAMPP, then PATH
set "PHP_EXE="
for /d %%D in ("C:\laragon\bin\php\php-8.*") do call :checkphp "%%D\php.exe"
if not defined PHP_EXE call :checkphp "C:\xampp\php\php.exe"
if not defined PHP_EXE for /f "delims=" %%P in ('where php 2^>nul') do if not defined PHP_EXE call :checkphp "%%P"
if not defined PHP_EXE (
    echo ERROR: No PHP 8.2 or newer with MySQL support was found.
    echo Start Laragon once, or install PHP 8.2+, then run this file again.
    pause
    exit /b 1
)

echo TBMS folder: "%TBMS_DIR%"
echo PHP:         "%PHP_EXE%"
echo.
echo   1. Turn ON automatic backups (create the Windows task)
echo   2. Turn OFF automatic backups (remove the Windows task)
echo   3. Make a backup now
echo   4. Show whether the Windows task exists
echo   5. Exit
echo.
set /p "choice=Choose 1-5: "

if "%choice%"=="1" goto install
if "%choice%"=="2" goto remove
if "%choice%"=="3" goto backup
if "%choice%"=="4" goto status
exit /b 0

:install
:: run-scheduler.bat runs Laravel's scheduler; run-scheduler.vbs starts it without a window.
:: (Backup results are logged in storage\logs\backup.log; the every-minute output is discarded.)
> "%TBMS_DIR%run-scheduler.bat" echo @echo off
>> "%TBMS_DIR%run-scheduler.bat" echo cd /d "%TBMS_DIR%"
>> "%TBMS_DIR%run-scheduler.bat" echo "%PHP_EXE%" artisan schedule:run ^>nul 2^>^&1
> "%TBMS_DIR%run-scheduler.vbs" echo Set shell = CreateObject("WScript.Shell")
>> "%TBMS_DIR%run-scheduler.vbs" echo shell.Run """%TBMS_DIR%run-scheduler.bat""", 0, False

:: Every minute, also on battery, and catch up after sleep. Paths are passed through variables to avoid quoting problems.
set "TBMS_VBS=%TBMS_DIR%run-scheduler.vbs"
powershell -NoProfile -ExecutionPolicy Bypass -Command "$ErrorActionPreference='Stop'; $a = New-ScheduledTaskAction -Execute 'wscript.exe' -Argument ([char]34 + $env:TBMS_VBS + [char]34); $t = New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 1); $s = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Hours 2); Register-ScheduledTask -TaskName $env:TASK -Action $a -Trigger $t -Settings $s -Description 'TBMS automatic database backups' -Force | Out-Null"
if not errorlevel 1 goto installed
:: No brackets around these lines: a ")" in the folder name would end the block early.
echo PowerShell could not create the task, trying the simple method...
:: The short (8.3) form of the path has no spaces, "&" or brackets that would break the quoting below.
for %%I in ("%TBMS_VBS%") do set "TBMS_VBS_SHORT=%%~sI"
schtasks /create /tn "%TASK%" /tr "wscript.exe %TBMS_VBS_SHORT%" /sc minute /mo 1 /f
if errorlevel 1 goto installfailed
echo Note: with the simple method the task may not run while a laptop is on battery.

:installed
echo.
echo Done. Automatic backups are ON.
echo Open TBMS ^> Backups in a minute: it should say "Running".
pause
exit /b 0

:installfailed
echo.
echo ERROR: Could not create the task. Right-click this file and choose "Run as administrator".
pause
exit /b 1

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
"%~1" -r "exit(version_compare(PHP_VERSION, '8.2', '>=') && extension_loaded('pdo_mysql') ? 0 : 1);" >nul 2>&1 && set "PHP_EXE=%~1"
exit /b 0
