@echo off
REM ============================================================================
REM Business Owner Workflow Tests - Complete Execution Script
REM ============================================================================
REM This script runs all E2E tests in the correct order:
REM 1. Clean database
REM 2. Run portal setup (creates businesses and owners)
REM 3. Run business owner workflows in parallel
REM ============================================================================

REM Generate timestamped log file
for /f "tokens=2 delims==" %%I in ('wmic os get localdatetime /value') do set datetime=%%I
set LOG_FILE=test-logs-%datetime:~0,8%-%datetime:~8,6%.txt

REM Clear log file if exists and add header with UTF8 encoding
powershell -NoProfile -Command "Set-Content -Path '%LOG_FILE%' -Value '============================================================================' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value 'E2E Test Suite Execution Log' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value 'Started: %date% %time%' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '============================================================================' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '' -Encoding UTF8"

echo.
echo ============================================================================
echo STEP 1: Cleaning Database
echo ============================================================================
echo.

powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '============================================================================' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value 'STEP 1: Cleaning Database' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '============================================================================' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '' -Encoding UTF8"

cd ..\DairyPro
call php artisan migrate:fresh --seed 2>&1 | powershell -NoProfile -Command "$input | ForEach-Object { Write-Host $_; Add-Content -Path '../e2e-tests/%LOG_FILE%' -Value $_ -Encoding UTF8 }"
if %ERRORLEVEL% NEQ 0 (
    echo ERROR: Database cleanup failed!
    powershell -NoProfile -Command "Add-Content -Path '../e2e-tests/%LOG_FILE%' -Value 'ERROR: Database cleanup failed!' -Encoding UTF8"
    exit /b 1
)

echo.
echo ============================================================================
echo STEP 2: Running Portal Setup (Create Businesses and Business Owners)
echo ============================================================================
echo.

powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '============================================================================' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value 'STEP 2: Running Portal Setup (Create Businesses and Business Owners)' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '============================================================================' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '' -Encoding UTF8"

cd ..\e2e-tests
call npx playwright test tests/portal-setup.spec.ts --headed --reporter=list 2>&1 | powershell -NoProfile -Command "$input | ForEach-Object { Write-Host $_; Add-Content -Path '%LOG_FILE%' -Value $_ -Encoding UTF8 }"
if %ERRORLEVEL% NEQ 0 (
    echo ERROR: Portal setup failed!
    powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value 'ERROR: Portal setup failed!' -Encoding UTF8"
    exit /b 1
)

echo.
echo ============================================================================
echo STEP 3: Running Business Owner Workflows in Parallel (2 Workers)
echo ============================================================================
echo.

powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '============================================================================' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value 'STEP 3: Running Business Owner Workflows in Parallel (2 Workers)' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '============================================================================' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '' -Encoding UTF8"

call npx playwright test tests/business-owner-1-workflow.spec.ts tests/business-owner-2-workflow.spec.ts --headed --workers=2 --reporter=list 2>&1 | powershell -NoProfile -Command "$input | ForEach-Object { Write-Host $_; Add-Content -Path '%LOG_FILE%' -Value $_ -Encoding UTF8 }"
if %ERRORLEVEL% NEQ 0 (
    echo ERROR: Business owner workflows failed!
    powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value 'ERROR: Business owner workflows failed!' -Encoding UTF8"
    exit /b 1
)

echo.
echo ============================================================================
echo STEP 4: Running Business Owner Branch 2 Workflows Sequentially (1 Worker)
echo ============================================================================
echo.

powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '============================================================================' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value 'STEP 4: Running Business Owner Branch 2 Workflows Sequentially (1 Worker)' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '============================================================================' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '' -Encoding UTF8"

call npx playwright test tests/business-owner-1-branch-2-workflow.spec.ts tests/business-owner-2-branch-2-workflow.spec.ts --headed --workers=1 --reporter=list 2>&1 | powershell -NoProfile -Command "$input | ForEach-Object { Write-Host $_; Add-Content -Path '%LOG_FILE%' -Value $_ -Encoding UTF8 }"
if %ERRORLEVEL% NEQ 0 (
    echo ERROR: Business owner branch 2 workflows failed!
    powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value 'ERROR: Business owner branch 2 workflows failed!' -Encoding UTF8"
    exit /b 1
)

echo.
echo ============================================================================
echo ALL TESTS COMPLETED SUCCESSFULLY!
echo ============================================================================
echo.
echo Reports generated:
echo - test-results\BUSINESS_OWNER_1_DETAILED_REPORT.md
echo - test-results\BUSINESS_OWNER_2_DETAILED_REPORT.md
echo - test-results\BUSINESS_OWNER_1_BRANCH_2_DETAILED_REPORT.md
echo - test-results\BUSINESS_OWNER_2_BRANCH_2_DETAILED_REPORT.md
echo.
echo Log file saved: %LOG_FILE%
echo.

powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '============================================================================' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value 'ALL TESTS COMPLETED SUCCESSFULLY!' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value 'Completed: %date% %time%' -Encoding UTF8"
powershell -NoProfile -Command "Add-Content -Path '%LOG_FILE%' -Value '============================================================================' -Encoding UTF8"

pause
