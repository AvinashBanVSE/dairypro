<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\AuditLog;
use App\Models\Business;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * BusinessProfileController - Self-service business profile management
 *
 * Allows business owners and portal owners to view and update
 * business registration, tax, payment and branding information.
 */
class BusinessProfileController extends Controller
{
    use ApiResponse;

    private const GSTIN_REGEX = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/';

    private const PAN_REGEX = '/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/';

    private const IFSC_REGEX = '/^[A-Z]{4}0[A-Z0-9]{6}$/';

    /**
     * Display the authenticated user's business profile.
     */
    public function show(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);

        if (! $business) {
            return $this->notFoundResponse('Business not found');
        }

        return $this->successResponse(
            $this->formatBusinessProfile($business),
            'Business profile retrieved successfully'
        );
    }

    /**
     * Update the authenticated user's business profile.
     */
    public function update(Request $request): JsonResponse
    {
        $business = $this->resolveBusiness($request);

        if (! $business) {
            return $this->notFoundResponse('Business not found');
        }

        $validator = Validator::make($request->all(), $this->validationRules());

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $data = $validator->validated();

        if (! $this->authorizeUpdate($request, $business)) {
            return $this->forbiddenResponse('You do not have permission to update this business profile');
        }

        $oldValues = $this->auditableFields($business);
        $business->fill($this->prepareUpdateData($data));

        if ($business->isDirty()) {
            $business->save();
            $this->logUpdate($business, $oldValues);
        }

        return $this->successResponse(
            $this->formatBusinessProfile($business->fresh()),
            'Business profile updated successfully'
        );
    }

    /**
     * Upload or replace the business logo.
     */
    public function uploadLogo(Request $request): JsonResponse
    {
        return $this->uploadImage($request, 'logo', 'logo_path');
    }

    /**
     * Upload or replace the authorized signature/stamp.
     */
    public function uploadSignature(Request $request): JsonResponse
    {
        return $this->uploadImage($request, 'signature', 'signature_path');
    }

    /**
     * Delete the business logo.
     */
    public function deleteLogo(Request $request): JsonResponse
    {
        return $this->deleteImage($request, 'logo_path');
    }

    /**
     * Delete the authorized signature/stamp.
     */
    public function deleteSignature(Request $request): JsonResponse
    {
        return $this->deleteImage($request, 'signature_path');
    }

    /**
     * Validation rules for profile updates.
     */
    private function validationRules(): array
    {
        return [
            'business_name' => 'sometimes|string|max:255',
            'contact_person' => 'sometimes|string|max:255',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:1000',
            'registered_address' => 'nullable|string|max:1000',
            'billing_address' => 'nullable|string|max:1000',

            'gstin' => ['nullable', 'string', 'size:15', 'regex:'.self::GSTIN_REGEX],
            'gst_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'pan' => ['nullable', 'string', 'size:10', 'regex:'.self::PAN_REGEX],
            'msme_number' => 'nullable|string|max:50',

            'bank_name' => 'nullable|string|max:255',
            'bank_account_number' => 'nullable|string|max:50',
            'bank_ifsc' => ['nullable', 'string', 'size:11', 'regex:'.self::IFSC_REGEX],
            'upi_id' => 'nullable|string|max:255',

            'invoice_terms' => 'nullable|string|max:5000',
            'invoice_footer' => 'nullable|string|max:5000',
        ];
    }

    /**
     * Resolve the business from the authenticated user or portal context.
     */
    private function resolveBusiness(Request $request): ?Business
    {
        $user = $request->user();

        if (! $user) {
            return null;
        }

        if ($request->has('business_id') && $this->isPortalOwner($user)) {
            return Business::find($request->input('business_id'));
        }

        return $user->business;
    }

    /**
     * Format business profile for API response.
     */
    private function formatBusinessProfile(Business $business): array
    {
        return [
            'id' => $business->id,
            'business_name' => $business->business_name,
            'business_code' => $business->business_code,
            'contact_person' => $business->contact_person,
            'email' => $business->email,
            'phone' => $business->phone,
            'address' => $business->address,
            'registered_address' => $business->registered_address,
            'billing_address' => $business->getBillingAddress(),

            'gstin' => $business->getGstin(),
            'gst_rate' => $business->getGstRate(),
            'pan' => $business->pan,
            'msme_number' => $business->msme_number,

            'bank_name' => $business->bank_name,
            'bank_ifsc' => $business->bank_ifsc,
            'upi_id' => $business->getUpiId(),
            // Do NOT expose full account number; expose masked value only.
            'bank_account_number_masked' => $this->maskAccountNumber($business->bank_account_number),

            'logo_url' => $business->getLogoUrl(),
            'signature_url' => $business->getSignatureUrl(),

            'invoice_terms' => $business->getInvoiceTerms(),
            'invoice_footer' => $business->getInvoiceFooter(),
        ];
    }

    /**
     * Prepare update data from validated request data.
     */
    private function prepareUpdateData(array $data): array
    {
        return array_filter(
            [
                'business_name' => $data['business_name'] ?? null,
                'contact_person' => $data['contact_person'] ?? null,
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'registered_address' => $data['registered_address'] ?? null,
                'billing_address' => $data['billing_address'] ?? null,
                'gstin' => $data['gstin'] ?? null,
                'gst_rate' => $data['gst_rate'] ?? null,
                'pan' => $data['pan'] ?? null,
                'msme_number' => $data['msme_number'] ?? null,
                'bank_name' => $data['bank_name'] ?? null,
                'bank_account_number' => $data['bank_account_number'] ?? null,
                'bank_ifsc' => $data['bank_ifsc'] ?? null,
                'upi_id' => $data['upi_id'] ?? null,
                'invoice_terms' => $data['invoice_terms'] ?? null,
                'invoice_footer' => $data['invoice_footer'] ?? null,
            ],
            fn ($value) => $value !== null
        );
    }

    /**
     * Determine if the current user may update the given business.
     */
    private function authorizeUpdate(Request $request, Business $business): bool
    {
        $user = $request->user();

        if (! $user) {
            return false;
        }

        // Portal owner can update any business.
        if ($this->isPortalOwner($user)) {
            return true;
        }

        // Business owner may update only their own business.
        return $user->business_id === $business->id;
    }

    /**
     * Check whether the authenticated user is a portal owner.
     */
    private function isPortalOwner($user): bool
    {
        return method_exists($user, 'hasRole') && $user->hasRole('portal_owner');
    }

    /**
     * Handle image upload for logo or signature.
     */
    private function uploadImage(Request $request, string $field, string $column): JsonResponse
    {
        $business = $this->resolveBusiness($request);

        if (! $business) {
            return $this->notFoundResponse('Business not found');
        }

        if (! $this->authorizeUpdate($request, $business)) {
            return $this->forbiddenResponse();
        }

        $validator = Validator::make($request->all(), [
            $field => 'required|image|mimes:jpeg,png,jpg,gif,svg|max:2048',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        /** @var UploadedFile $file */
        $file = $request->file($field);
        $path = $this->storeImage($file, $business, $field);

        $oldValues = $this->auditableFields($business);
        $business->{$column} = $path;
        $business->save();
        $this->logUpdate($business, $oldValues);

        return $this->successResponse(
            $this->formatBusinessProfile($business->fresh()),
            ucfirst($field).' uploaded successfully'
        );
    }

    /**
     * Delete an uploaded image.
     */
    private function deleteImage(Request $request, string $column): JsonResponse
    {
        $business = $this->resolveBusiness($request);

        if (! $business) {
            return $this->notFoundResponse('Business not found');
        }

        if (! $this->authorizeUpdate($request, $business)) {
            return $this->forbiddenResponse();
        }

        if ($business->{$column}) {
            Storage::disk('local')->delete($business->{$column});
        }

        $oldValues = $this->auditableFields($business);
        $business->{$column} = null;
        $business->save();
        $this->logUpdate($business, $oldValues);

        return $this->successResponse(
            $this->formatBusinessProfile($business->fresh()),
            'Image deleted successfully'
        );
    }

    /**
     * Store an uploaded image and return its relative path.
     */
    private function storeImage(UploadedFile $file, Business $business, string $prefix): string
    {
        $extension = $file->getClientOriginalExtension();
        $filename = Str::slug($prefix).'.'.$extension;
        $directory = 'businesses/'.$business->id;

        return $file->storeAs($directory, $filename, 'local');
    }

    /**
     * Mask a bank account number for safe display.
     */
    private function maskAccountNumber(?string $accountNumber): ?string
    {
        if (! $accountNumber) {
            return null;
        }

        $length = strlen($accountNumber);
        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return str_repeat('*', $length - 4).substr($accountNumber, -4);
    }

    /**
     * Build auditable snapshot of the business profile.
     */
    private function auditableFields(Business $business): array
    {
        return [
            'business_name' => $business->business_name,
            'contact_person' => $business->contact_person,
            'email' => $business->email,
            'phone' => $business->phone,
            'address' => $business->address,
            'registered_address' => $business->registered_address,
            'billing_address' => $business->billing_address,
            'gstin' => $business->getGstin(),
            'gst_rate' => $business->getGstRate(),
            'pan' => $business->pan,
            'msme_number' => $business->msme_number,
            'bank_name' => $business->bank_name,
            'bank_ifsc' => $business->bank_ifsc,
            'upi_id' => $business->getUpiId(),
            'logo_path' => $business->logo_path,
            'signature_path' => $business->signature_path,
            'invoice_terms' => $business->getInvoiceTerms(),
            'invoice_footer' => $business->getInvoiceFooter(),
        ];
    }

    /**
     * Log a business profile update.
     */
    private function logUpdate(Business $business, array $oldValues): void
    {
        AuditLog::logUpdate(
            'business_profile',
            $business->id,
            $oldValues,
            $this->auditableFields($business)
        );
    }
}
