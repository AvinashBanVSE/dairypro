@echo off
echo ============================================
echo Checking E2E Test Environment
echo ============================================
echo.

echo [1/3] Checking Node.js...
node --version
if %errorlevel% neq 0 (
    echo ERROR: Node.js is not installed!
    pause
    exit /b 1
)

echo [2/3] Checking dependencies...
if exist "node_modules" (
    echo node_modules found.
) else (
    echo node_modules NOT found. Installing dependencies...
    call npm install
)

echo [3/3] Checking Playwright browsers...
call npx playwright install --dry-run >nul 2>&1
if %errorlevel% neq 0 (
    echo Playwright browsers might be missing.
    echo Run 'npx playwright install' to fix.
) else (
    echo Playwright browsers seem ready.
)

echo.
echo ============================================
echo Environment Check Complete
echo ============================================
echo.
pause
