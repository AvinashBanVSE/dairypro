<?php

namespace App\Http\Controllers\Api;

use App\Helpers\PortalContextResolver;
use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\Customer;
use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class CustomerImportController extends Controller
{
    use ApiResponse;
    /**
     * Step 1: Validate CSV without importing
     */
    public function validateCsv(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:10240', // 10MB max
        ]);

        try {
            $file = $request->file('file');
            $data = array_map('str_getcsv', file($file->getRealPath()));
            
            if (empty($data)) {
                return $this->validationErrorResponse(['file' => ['CSV file is empty']]);
            }

            $headers = array_shift($data);

            // Required headers (alternate_phone is optional)
            $requiredHeaders = ['name', 'phone', 'address', 'branch_code'];
            $missingHeaders = array_diff($requiredHeaders, array_map('strtolower', $headers));

            if (!empty($missingHeaders)) {
                return $this->validationErrorResponse([
                    'headers' => ['Missing required headers: ' . implode(', ', $missingHeaders)]
                ]);
            }

            $errors = [];
            $validRows = 0;
            $warnings = [];

            // Resolve business context (X-Business-Context header for owners, user assignment for staff)
            $resolver = new PortalContextResolver($request);
            $businessId = $resolver->resolveBusinessId();

            // Portal owners / unassigned users must select a business before importing
            if (!$businessId) {
                return $this->validationErrorResponse([
                    'business_context' => ['Business context required. Please select a business before importing customers.']
                ]);
            }

            // Get branch codes belonging ONLY to the current business
            $branchCodes = Branch::where('business_id', $businessId)->pluck('code')->toArray();

            // Get existing phone numbers for duplicate check (scoped to the current business)
            $existingPhones = Customer::where('business_id', $businessId)
                ->where('is_active', true)
                ->pluck('phone')
                ->toArray();

            foreach ($data as $index => $row) {
                $rowNumber = $index + 2; // +2 because header is row 1, data starts row 2
                
                if (count($row) < count($headers)) {
                    $errors[] = "Row {$rowNumber}: Incomplete data (missing columns)";
                    continue;
                }

                $rowData = array_combine(array_map('strtolower', $headers), $row);
                
                // Validate each field
                $validator = Validator::make($rowData, [
                    'name' => 'required|string|max:255',
                    'phone' => 'required|digits:10',
                    'address' => 'required|string',
                    'branch_code' => 'required|string',
                    'customer_type' => 'sometimes|in:retail,wholesale',
                    'alternate_phone' => 'nullable|digits:10',
                ]);

                if ($validator->fails()) {
                    foreach ($validator->errors()->all() as $error) {
                        $errors[] = "Row {$rowNumber}: {$error}";
                    }
                    continue;
                }

                // Check if branch code exists in the current business
                if (!in_array($rowData['branch_code'], $branchCodes)) {
                    $errors[] = "Row {$rowNumber}: Branch code '{$rowData['branch_code']}' does not exist in your business or you do not have access to it";
                    continue;
                }

                // Check for duplicate phone
                if (in_array($rowData['phone'], $existingPhones)) {
                    $warnings[] = "Row {$rowNumber}: Phone number '{$rowData['phone']}' already exists (will be skipped during import)";
                }

                $validRows++;
            }

            $totalRows = count($data);
            $isValid = count($errors) === 0;

            return $this->successResponse([
                'valid' => $isValid,
                'total_rows' => $totalRows,
                'valid_rows' => $validRows,
                'invalid_rows' => $totalRows - $validRows,
                'errors' => $errors,
                'warnings' => $warnings,
            ], $isValid 
                ? "Validation passed. {$validRows} rows ready for import." 
                : "Validation failed. Please fix errors and try again.");

        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to validate CSV: ' . $e->getMessage());
        }
    }

    /**
     * Step 2: Import customers after validation passes
     */
    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:10240',
        ]);

        DB::beginTransaction();
        try {
            $file = $request->file('file');
            $data = array_map('str_getcsv', file($file->getRealPath()));
            
            if (empty($data)) {
                return $this->validationErrorResponse(['file' => ['CSV file is empty']]);
            }

            $headers = array_shift($data);

            // Resolve business context (same rule as validateCsv)
            $resolver = new PortalContextResolver($request);
            $businessId = $resolver->resolveBusinessId();

            if (!$businessId) {
                return $this->validationErrorResponse([
                    'business_context' => ['Business context required. Please select a business before importing customers.']
                ]);
            }

            // Get branch ID and business_id mapping - ONLY branches of the current business
            $branches = Branch::where('business_id', $businessId)->get()->keyBy('code')->toArray();

            // Get existing phone numbers to skip duplicates (scoped to the current business)
            $existingPhones = Customer::where('business_id', $businessId)
                ->where('is_active', true)
                ->pluck('phone')
                ->toArray();

            $imported = 0;
            $skipped = 0;
            $errors = [];

            foreach ($data as $index => $row) {
                $rowNumber = $index + 2;
                
                if (count($row) < count($headers)) {
                    $skipped++;
                    continue;
                }

                $rowData = array_combine(array_map('strtolower', $headers), $row);
                
                // Skip if phone already exists
                if (in_array($rowData['phone'], $existingPhones)) {
                    $skipped++;
                    continue;
                }

                // Validate again (safety check)
                $validator = Validator::make($rowData, [
                    'name' => 'required|string|max:255',
                    'phone' => 'required|digits:10',
                    'address' => 'required|string',
                    'branch_code' => 'required|string',
                    'customer_type' => 'sometimes|in:retail,wholesale',
                    'alternate_phone' => 'nullable|digits:10',
                ]);

                if ($validator->fails() || !isset($branches[$rowData['branch_code']])) {
                    // Foreign/unreachable branch codes are rejected, never imported
                    if (!$validator->fails() && !isset($branches[$rowData['branch_code']])) {
                        $errors[] = "Row {$rowNumber}: Branch code '{$rowData['branch_code']}' does not exist in your business or you do not have access to it";
                    }
                    $skipped++;
                    continue;
                }

                // Generate customer code
                $branchCode = $rowData['branch_code'];
                $customerCode = $this->generateCustomerCode($branchCode);

                // Create customer
                $branch = $branches[$rowData['branch_code']];
                Customer::create([
                    'business_id' => $branch['business_id'],
                    'branch_id' => $branch['id'],
                    'customer_code' => $customerCode,
                    'name' => trim($rowData['name']),
                    'phone' => $rowData['phone'],
                    'alternate_phone' => $rowData['alternate_phone'] ?? null,
                    'address' => trim($rowData['address']),
                    'customer_type' => $rowData['customer_type'] ?? 'retail',
                    'is_active' => true,
                ]);

                $imported++;
                
                // Add to existing phones to prevent duplicates within same import
                $existingPhones[] = $rowData['phone'];
            }

            DB::commit();

            $response = [
                'total_rows' => count($data),
                'imported' => $imported,
                'skipped' => $skipped,
            ];

            // Attach per-row errors when rows were rejected (e.g. foreign branch codes)
            if (!empty($errors)) {
                $response['errors'] = $errors;
            }

            return $this->createdResponse($response, "Import completed. {$imported} customers imported, {$skipped} skipped.");

        } catch (\Exception $e) {
            DB::rollBack();
            
            return $this->serverErrorResponse('Failed to import customers: ' . $e->getMessage());
        }
    }

    /**
     * Generate unique customer code
     */
    private function generateCustomerCode(string $branchCode): string
    {
        // Get last customer code for this branch
        $lastCustomer = Customer::whereHas('branch', function ($query) use ($branchCode) {
            $query->where('code', $branchCode);
        })
        ->orderBy('created_at', 'desc')
        ->first();

        if ($lastCustomer && preg_match('/(\d+)$/', $lastCustomer->customer_code, $matches)) {
            $nextNumber = intval($matches[1]) + 1;
        } else {
            $nextNumber = 1;
        }

        $code = strtoupper($branchCode) . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);

        // Ensure uniqueness
        while (Customer::where('customer_code', $code)->exists()) {
            $nextNumber++;
            $code = strtoupper($branchCode) . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
        }

        return $code;
    }

    /**
     * Download sample CSV template
     */
    public function downloadTemplate()
    {
        $headers = ['name', 'phone', 'address', 'branch_code', 'customer_type', 'alternate_phone'];
        $sampleData = [
            ['Ram Kumar', '9876543210', '123 Main Street, Mumbai', 'MAIN', 'retail', '9876543211'],
            ['Priya Sharma', '9876543212', '456 Park Avenue, Mumbai', 'MAIN', 'wholesale', ''],
        ];

        $filename = 'customer_import_template.csv';
        $handle = fopen('php://temp', 'r+');
        
        fputcsv($handle, $headers);
        foreach ($sampleData as $row) {
            fputcsv($handle, $row);
        }
        
        rewind($handle);
        $content = stream_get_contents($handle);
        fclose($handle);

        return response($content, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
