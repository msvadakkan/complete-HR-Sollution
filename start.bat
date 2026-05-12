@echo off
setlocal EnableDelayedExpansion
title HR Portal — Port 2408

echo.
echo  ======================================================
echo   HR Portal — Leave Management System
echo   Starting on http://localhost:2408
echo  ======================================================
echo.

:: ─────────────────────────────────────────────
:: Check / Install PHP
:: ─────────────────────────────────────────────
where php >nul 2>&1
if %errorlevel% equ 0 goto :check_version

echo  [INFO] PHP not found. Installing now...
echo.

:: 1) Try winget (built into Windows 10 2004+ and Windows 11)
where winget >nul 2>&1
if %errorlevel% equ 0 (
    echo  Using winget to install PHP...
    winget install --id PHP.PHP -e --silent --accept-package-agreements --accept-source-agreements
    if !errorlevel! equ 0 (
        echo  PHP installed via winget.
        goto :refresh_path
    )
    echo  winget install failed. Trying Chocolatey...
)

:: 2) Try Chocolatey if already installed
where choco >nul 2>&1
if %errorlevel% equ 0 (
    echo  Using Chocolatey to install PHP...
    choco install php -y
    goto :refresh_path
)

:: 3) Install Chocolatey then PHP
echo  Installing Chocolatey package manager (requires admin rights)...
powershell -NoProfile -ExecutionPolicy Bypass -Command ^
  "Set-ExecutionPolicy Bypass -Scope Process -Force; ^
   [Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor 3072; ^
   iex ((New-Object Net.WebClient).DownloadString('https://community.chocolatey.org/install.ps1'))"
if %errorlevel% neq 0 (
    echo.
    echo  [ERROR] Could not install Chocolatey automatically.
    echo.
    echo  Please install PHP manually in one of these ways:
    echo    A) winget install PHP.PHP
    echo    B) Download from https://windows.php.net/download/ (Thread Safe x64)
    echo       Extract and add the folder to your System PATH.
    echo.
    echo  Then re-run start.bat.
    pause
    exit /b 1
)
:: Refresh so choco command is available
set "PATH=%PATH%;%ALLUSERSPROFILE%\chocolatey\bin"
choco install php -y

:refresh_path
:: Reload PATH from registry so newly installed PHP is visible
echo.
echo  Refreshing PATH...
for /f "skip=2 tokens=*" %%P in ('reg query "HKLM\SYSTEM\CurrentControlSet\Control\Session Manager\Environment" /v Path 2^>nul') do (
    set "SYS_PATH=%%P"
    set "SYS_PATH=!SYS_PATH:~18!"
)
for /f "skip=2 tokens=*" %%P in ('reg query "HKCU\Environment" /v Path 2^>nul') do (
    set "USR_PATH=%%P"
    set "USR_PATH=!USR_PATH:~18!"
)
set "PATH=!SYS_PATH!;!USR_PATH!;%PATH%"

where php >nul 2>&1
if %errorlevel% neq 0 (
    echo.
    echo  [INFO] PHP was installed but this terminal session needs a refresh.
    echo  Please CLOSE this window and run start.bat again.
    echo.
    pause
    exit /b 0
)
echo  PHP installed successfully.
echo.

:check_version
:: Require PHP 7.4+
for /f "tokens=*" %%V in ('php -r "echo PHP_MAJOR_VERSION . \".\" . PHP_MINOR_VERSION;"') do set PHP_VER=%%V
for /f "tokens=1 delims=." %%M in ("%PHP_VER%") do set PHP_MAJOR=%%M
for /f "tokens=2 delims=." %%N in ("%PHP_VER%") do set PHP_MINOR=%%N

set TOO_OLD=0
if %PHP_MAJOR% LSS 7 set TOO_OLD=1
if %PHP_MAJOR% EQU 7 if %PHP_MINOR% LSS 4 set TOO_OLD=1
if %TOO_OLD% EQU 1 (
    echo  [ERROR] PHP 7.4 or higher required. Found PHP %PHP_VER%.
    echo  Run:  winget install PHP.PHP
    echo  Then re-run start.bat.
    pause
    exit /b 1
)

:: ─────────────────────────────────────────────
:: Check PDO SQLite (bundled with PHP on Windows)
:: ─────────────────────────────────────────────
php -r "new PDO('sqlite::memory:');" >nul 2>&1
if %errorlevel% neq 0 (
    echo  [INFO] PDO SQLite extension not active. Enabling in php.ini...
    for /f "tokens=*" %%I in ('php -r "echo php_ini_loaded_file();"') do set PHP_INI=%%I
    if exist "!PHP_INI!" (
        powershell -Command "(Get-Content '!PHP_INI!') -replace ';extension=pdo_sqlite','extension=pdo_sqlite' | Set-Content '!PHP_INI!'"
        powershell -Command "(Get-Content '!PHP_INI!') -replace ';extension=sqlite3','extension=sqlite3' | Set-Content '!PHP_INI!'"
        echo  Enabled pdo_sqlite in !PHP_INI!
    ) else (
        echo  [WARN] php.ini not found. PDO SQLite may not work.
        echo  Locate your php.ini, uncomment extension=pdo_sqlite and restart.
    )
)

:: ─────────────────────────────────────────────
:: Ensure data directory exists
:: ─────────────────────────────────────────────
if not exist "%~dp0data" (
    mkdir "%~dp0data"
    echo  [INFO] Created data\ directory.
)

:: ─────────────────────────────────────────────
:: Start server
:: ─────────────────────────────────────────────
echo.
echo  ──────────────────────────────────────────
echo   PHP %PHP_VER% — Server starting...
echo  ──────────────────────────────────────────
echo.
echo   URL      : http://localhost:2408
echo   First run: You will be prompted to create an admin password.
echo.
echo   Press Ctrl+C to stop the server.
echo  ──────────────────────────────────────────
echo.

cd /d "%~dp0"
php -S 0.0.0.0:2408 -t public

pause
