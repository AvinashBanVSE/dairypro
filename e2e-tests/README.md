# DairyPro E2E Tests

End-to-end testing suite for DairyPro using Playwright.

---

## 📁 Folder Structure

```
e2e-tests/
├── tests/                          # Test files
│   ├── portal-setup.spec.ts        # Portal owner creates businesses
│   ├── business-owner-1-workflow.spec.ts
│   └── business-owner-2-workflow.spec.ts
├── utils/                          # Helper utilities
├── test-results/                   # Generated reports and screenshots
├── playwright.config.ts            # Playwright configuration
└── .env                           # Environment variables
```

> **Note:** Windows-only helper scripts (`run-all-tests.bat`, `install-test-deps.bat`,
> `check-test-env.bat`) have been moved to the `../WindowsFiles/` folder.

---

## ⚠️ CRITICAL: Test Execution Order

Tests **MUST** be executed in this specific order:

1. **Clean Database** → `php artisan migrate:fresh --seed`
2. **Portal Setup** → Create businesses and business owners
3. **Business Owner Workflows** → Run in parallel (2 workers)

---

## 🚀 Quick Start

### Automated Execution (Recommended)

```bash
# Run all tests with correct sequence (Windows)
../WindowsFiles/run-all-tests.bat
```

This script automatically:
- ✅ Cleans the database
- ✅ Runs portal setup test
- ✅ Runs business owner workflows in parallel
- ✅ Generates reports in `test-results/` folder

### Manual Execution

```bash
# Step 1: Clean database
cd ..\DairyPro
php artisan migrate:fresh --seed

# Step 2: Run portal setup
cd ..\e2e-tests
npx playwright test tests/portal-setup.spec.ts --headed

# Step 3: Run business owner workflows (parallel)
npx playwright test tests/business-owner-1-workflow.spec.ts tests/business-owner-2-workflow.spec.ts --headed --workers=2
```

---

## 📊 Test Reports

All reports and screenshots are automatically saved to: **`test-results/`**

### Generated Files:
- `test-results/BUSINESS_OWNER_1_DETAILED_REPORT.md`
- `test-results/BUSINESS_OWNER_2_DETAILED_REPORT.md`
- `test-results/*.png` - Error screenshots
- `test-results/*/trace.zip` - Playwright traces for debugging

---

## 🔧 Configuration

### Screen Size
- **Viewport**: 1366x768
- **Browser**: Maximized window

### Parallel Execution
- **Workers**: 2 (one per business owner workflow)
- **Timeout**: 20 minutes per test

### Environment Variables (`.env`)

```bash
# Backend/Frontend URLs
BASE_URL=http://localhost:3000
API_URL=http://localhost:8000/api/v1

# Portal Owner Credentials
PORTAL_OWNER_PHONE=7507980750
PORTAL_OWNER_PASSWORD=Avinash@1003

# Business Owner Credentials (created by portal setup)
BUSINESS1_OWNER_PHONE=9000000001
BUSINESS1_OWNER_PASSWORD=Password@123

BUSINESS2_OWNER_PHONE=9000000002
BUSINESS2_OWNER_PASSWORD=Password@123
```

---

## 📋 Test Workflow

### Portal Setup Test
- **Purpose**: Create initial test data
- **Creates**:
  - 2 Businesses (E2E Test Business 1 & 2)
  - 2 Business Owners
  - 2 Default branches (one per business)
- **Duration**: ~1.5 minutes

### Business Owner 1 Workflow
- **Operations**:
  - Login
  - Create 8 Customers
  - Create 2 Brands (Electronics, Dairy)
  - Create 4 Categories
  - Create 4 Subcategories
  - Create 4 Products
  - Create 4 Suppliers
  - Logout
- **Duration**: ~10-15 minutes

### Business Owner 2 Workflow
- **Operations**: (Same as Business Owner 1 but with different data)
  - Login
  - Create 8 Customers
  - Create 2 Brands (Fashion, Food)
  - Create 4 Categories
  - Create 4 Subcategories
  - Create 4 Products
  - Create 4 Suppliers
  - Logout
- **Duration**: ~10-15 minutes

**Note**: Business Owner 1 & 2 workflows run in **parallel** (2 separate browser windows).

---

## 🛠️ Prerequisites

Before running tests:

- [ ] Node.js (v18+) installed
- [ ] Backend running: `http://localhost:8000`
- [ ] Frontend running: `http://localhost:3000`
- [ ] PostgreSQL database accessible
- [ ] Dependencies installed: `npm install`

---

## 🚫 Common Mistakes to Avoid

❌ **DON'T** run business owner tests without portal setup first  
❌ **DON'T** skip database cleanup between test runs  
❌ **DON'T** run portal setup multiple times without cleaning database  
❌ **DON'T** run tests manually in wrong order

✅ **DO** use `../WindowsFiles/run-all-tests.bat` for automated execution  
✅ **DO** clean database before each full test run  
✅ **DO** follow the 3-step sequence (Clean → Portal → Business Owners)

---

## 🐛 Troubleshooting

### Tests fail with "Login failed"
**Solution**: Run portal setup test first to create business owners

### Tests fail with "Branch not found"
**Solution**: Ensure portal setup completed successfully

### Duplicate data errors
**Solution**: Clean database before running tests:
```bash
cd ..\DairyPro
php artisan migrate:fresh --seed
```

### Browser doesn't open
**Solution**: Install Playwright browsers:
```bash
npx playwright install
```

---

## 📦 Installation

```bash
# Install dependencies
npm install

# Install Playwright browsers
npx playwright install
```

---

## ⏱️ Estimated Execution Time

| Step | Duration | Execution |
|------|----------|-----------|
| Database Cleanup | ~30 seconds | Sequential |
| Portal Setup | ~1.5 minutes | Sequential |
| Business Owner 1 | ~10-15 minutes | Parallel |
| Business Owner 2 | ~10-15 minutes | Parallel |
| **Total** | **~12-17 minutes** | |

---

## 📞 Support

For issues or questions:
1. Check `test-results/` folder for detailed error reports
2. Review Playwright traces in `test-results/*/trace.zip`
3. Verify all prerequisites are met
