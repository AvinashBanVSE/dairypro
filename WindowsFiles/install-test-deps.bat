@echo off
echo ============================================
echo Installing E2E Test Dependencies
echo ============================================
echo.

echo [1/2] Installing npm packages...
call npm install
if %errorlevel% neq 0 (
    echo ERROR: npm install failed!
    pause
    exit /b 1
)

echo.
echo [2/2] Installing Playwright browsers...
call npx playwright install
if %errorlevel% neq 0 (
    echo ERROR: Playwright install failed!
    pause
    exit /b 1
)

echo.
echo ============================================
echo Installation Complete!
echo ============================================
pause
