@echo off
setlocal enabledelayedexpansion

rem =====================================================================
rem  DairyPro UI test runner
rem  - Resets the backend database once at the start
rem  - Runs all 14 test suites (U01-U14) in order, one worker, headed
rem  - Clears the Laravel cache over ssh after EVERY TWO TEST CASES
rem    (resets the /auth/login rate limiter so tests never hit HTTP 429)
rem =====================================================================

set "TEST_DIR=E:\e2e test\dairypro-ui-tests"

set /a STEP=0
set /a COUNT=0
set /a CLEARS=0

cd /d "%TEST_DIR%"
if errorlevel 1 goto :failed

set /a STEP+=1
echo [step !STEP!] Resetting backend database and clearing cache...
ssh api-backend "cd /var/www/dairypro-backend/backend && php artisan optimize:clear && php artisan migrate:fresh --seed --force"
if errorlevel 1 goto :failed

for %%T in (
  "U01"
  "U02"
  "U03"
  "U04"
  "U05"
  "U06"
  "U07"
  "owner 1 creates 4 staff users"
  "owner 2 creates 4 staff users"
  "manager from owner 1 cannot assign roles"
  "manager from owner 2 cannot assign roles"
  "Ajay Pawar"
  "Neha Kale"
  "Sandeep More"
  "Ravi Chavan"
  "Vikas Salunkhe"
  "Meena Kulkarni"
  "Yogesh Desai"
  "Kiran Bhosale"
  "9100000001"
  "9100000002"
  "9100000003"
  "9100000004"
  "9200000001"
  "9200000002"
  "9200000003"
  "9200000004"
  "portal mode gates branch actions"
  "business mode keeps actions gated"
  "actions hidden in business mode"
  "branch actions always enabled"
  "taxonomy: add brand"
  "products: create variants"
  "customers: create retail"
  "inventory: add stock"
  "reports: analytics render"
  "purchase: create supplier"
  "subscriptions: create morning"
  "deliveries: generate from subscriptions"
  "pos: complete a counter sale"
  "billing: record payment"
  "purchase: create purchase order"
  "U13"
  "unauthenticated user is redirected"
  "manager cannot reach portal route"
  "accountant cannot reach users route"
  "delivery staff cannot reach billing"
  "business owner has no business switcher"
  "portal owner branch switch isolates"
) do (
  set /a COUNT+=1
  set /a STEP+=1
  echo.
  echo [step !STEP!] Running test case !COUNT! of 49: %%~T
  call npx playwright test -g "%%~T" --workers=1 --headed --reporter=line
  if errorlevel 1 goto :failed
  set /a MOD=!COUNT! %% 2
  if !MOD!==0 (
    set /a CLEARS+=1
    set /a STEP+=1
    echo [step !STEP!] Clearing backend cache after !COUNT! test cases...
    ssh api-backend "cd /var/www/dairypro-backend/backend && php artisan optimize:clear"
    if errorlevel 1 goto :failed
    rem give the rate-limit window a margin before the next test case
    ping -n 4 127.0.0.1 >nul
  )
  rem settle delay so the browser session is fully closed before the next case
  ping -n 6 127.0.0.1 >nul
)

echo.
echo ============================================================
echo All !COUNT! UI test cases passed.
echo Backend cache cleared !CLEARS! times, every 2 test cases.
echo ============================================================
pause
exit /b 0

:failed
echo.
echo ============================================================
echo ERROR: a command failed. Remaining commands were not run.
echo Completed !COUNT! of 49 test cases before failing.
echo ============================================================
pause
exit /b 1
