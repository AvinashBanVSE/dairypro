@echo off
setlocal enabledelayedexpansion
echo ============================================
echo Starting DairyPro Application Servers
echo ============================================
echo.

REM Resolve the project root from this script's own location so the batch
REM works from any drive/folder (no hardcoded paths, audit issue #7).
set "PROJECT_ROOT=%~dp0"

echo [CLEANUP] Stopping all existing server processes...

REM 1. Kill by Port (Precision Kill)
echo Checking port 8000 (Backend)...
for /f "tokens=5" %%a in ('netstat -ano ^| findstr :8000 ^| findstr LISTENING') do (
    echo   Killing PID: %%a
    taskkill /F /PID %%a >nul 2>&1
)

echo Checking port 5173 (Frontend)...
for /f "tokens=5" %%a in ('netstat -ano ^| findstr :5173 ^| findstr LISTENING') do (
    echo   Killing PID: %%a
    taskkill /F /PID %%a >nul 2>&1
)

echo Checking port 3000 (Frontend Alt)...
for /f "tokens=5" %%a in ('netstat -ano ^| findstr :3000 ^| findstr LISTENING') do (
    echo   Killing PID: %%a
    taskkill /F /PID %%a >nul 2>&1
)

REM 2. Kill by Window Title (Closes the actual windows)
echo Closing old server windows...
taskkill /F /FI "WINDOWTITLE eq DairyPro Backend" >nul 2>&1
taskkill /F /FI "WINDOWTITLE eq DairyPro Frontend" >nul 2>&1

REM 3. Kill Orphaned PHP/Node processes.
REM    Replaces the deprecated `wmic` (removed from Windows 11) with PowerShell.
echo Cleaning up orphaned processes...
powershell -NoProfile -ExecutionPolicy Bypass -Command "Get-CimInstance Win32_Process | Where-Object { $_.CommandLine -like '*artisan serve*' -or $_.CommandLine -like '*vite*' } | ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }" >nul 2>&1

echo.
echo [WAITING] Allowing 3 seconds for full cleanup...
ping 127.0.0.1 -n 4 >nul

echo.
echo [STARTING] Launching fresh servers...

REM Start Backend (Laravel) in a new window
echo [1/2] Starting Backend Server (Laravel)...
start "DairyPro Backend" cmd /k "cd /d ""%PROJECT_ROOT%DairyPro"" && php artisan serve"

REM Start Frontend (React) in a new window
echo [2/2] Starting Frontend Server (React)...
start "DairyPro Frontend" cmd /k "cd /d ""%PROJECT_ROOT%frontend"" && npm run dev"

echo.
echo ============================================
echo Both servers are starting!
echo ============================================
echo.
echo Backend:  http://127.0.0.1:8000
echo Frontend: Check the frontend window for URL
echo.
echo Two new windows will open:
echo   1. DairyPro Backend (Laravel)
echo   2. DairyPro Frontend (React)
echo.
echo To stop servers, close their windows
echo ============================================
