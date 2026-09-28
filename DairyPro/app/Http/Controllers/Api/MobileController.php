<?php

namespace App\Http\Controllers\Api;

use App\Enums\DeliveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\Delivery;
use App\Services\Inventory\StockMovementService;
use App\Helpers\DateHelper;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class MobileController extends Controller
{
    use ApiResponse;

    public function __construct(
        private StockMovementService $stockService
    ) {}
    /**
     * Get assigned deliveries for the authenticated delivery staff
     */
    public function assignedDeliveries(Request $request): JsonResponse
    {
        $request->validate([
            'date' => 'sometimes|date',
            'status' => ['sometimes', DeliveryStatus::validationRule()],
        ]);

        $user = $request->user();
        $date = $request->get('date', DateHelper::today()->toDateString());

        $query = Delivery::query()
            ->with(['customer', 'productVariant', 'subscription'])
            ->where('assigned_to', $user->id)
            ->where('delivery_date', $date);

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        $deliveries = $query->orderBy('delivery_slot')
                           ->orderBy('created_at')
                           ->get();

        return $this->successResponse([
            'date' => $date,
            'total_count' => $deliveries->count(),
            'deliveries' => $deliveries,
        ]);
    }

    /**
     * Update delivery status (mark as delivered, failed, etc.)
     */
    public function updateDeliveryStatus(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'status' => ['required', 'in:delivered,failed,cancelled'],
            'delivered_quantity' => 'sometimes|numeric|min:0.001',
            'gps_latitude' => 'nullable|numeric|between:-90,90',
            'gps_longitude' => 'nullable|numeric|between:-180,180',
            'gps_captured' => 'sometimes|boolean',
            'delivery_note' => 'nullable|string|max:500',
            'completed_at' => 'sometimes|date',
        ]);

        $user = $request->user();
        $delivery = Delivery::findOrFail($id);

        // Verify the delivery is assigned to this user (cast to string for UUID comparison)
        if ((string)$delivery->assigned_to !== (string)$user->id) {
            return $this->forbiddenResponse('You are not assigned to this delivery');
        }

        // Verify delivery can be updated
        if (in_array($delivery->status, [DeliveryStatus::DELIVERED, DeliveryStatus::CANCELLED])) {
            return $this->errorResponse('Cannot update completed delivery', 400);
        }

        DB::beginTransaction();
        try {
            $updateData = [
                'status' => $request->status,
                'completed_at' => $request->get('completed_at', now()),
                'gps_latitude' => $request->gps_latitude,
                'gps_longitude' => $request->gps_longitude,
                'gps_captured' => $request->get('gps_captured', false),
                'delivery_note' => $request->delivery_note,
            ];

            // Handle partial delivery
            if ($request->has('delivered_quantity')) {
                $updateData['delivered_package_count'] = (int) $request->delivered_quantity;

                // Recalculate total amount based on delivered quantity
                $updateData['total_amount'] = $request->delivered_quantity * $delivery->unit_price;
            }

            $delivery->update($updateData);

            // Deduct stock on delivered status - same atomic pattern as DeliveryController::handleStatusChange().
            // If deduction fails (e.g. insufficient stock), the exception propagates and the outer
            // catch rolls back the delivery status update.
            if ($request->status === DeliveryStatus::DELIVERED) {
                $this->stockService->deductForDelivery($delivery);
            }

            DB::commit();

            return $this->successResponse(
                $delivery->fresh(['customer', 'productVariant']),
                'Delivery updated successfully'
            );

        } catch (\Exception $e) {
            DB::rollBack();
            
            return $this->serverErrorResponse('Failed to update delivery: ' . $e->getMessage());
        }
    }

    /**
     * Batch sync deliveries (for offline mode)
     */
    public function syncBatch(Request $request): JsonResponse
    {
        $request->validate([
            'updates' => 'required|array|min:1',
            'updates.*.delivery_id' => 'required|uuid|exists:deliveries,id',
            'updates.*.status' => ['required', 'in:delivered,failed,cancelled'],
            'updates.*.delivered_quantity' => 'sometimes|numeric|min:0.001',
            'updates.*.gps_latitude' => 'nullable|numeric|between:-90,90',
            'updates.*.gps_longitude' => 'nullable|numeric|between:-180,180',
            'updates.*.gps_captured' => 'sometimes|boolean',
            'updates.*.delivery_note' => 'nullable|string|max:500',
            'updates.*.completed_at' => 'sometimes|date',
        ]);

        $user = $request->user();
        $updates = $request->updates;
        $results = [
            'success' => [],
            'failed' => [],
        ];

        DB::beginTransaction();
        try {
            foreach ($updates as $update) {
                try {
                    $delivery = Delivery::withoutGlobalScopes()->findOrFail($update['delivery_id']);

                    // Verify assignment (cast to string to handle any type mismatches)
                    if ((string)$delivery->assigned_to !== (string)$user->id) {
                        $results['failed'][] = [
                            'delivery_id' => $update['delivery_id'],
                            'error' => 'Not assigned to you',
                        ];
                        continue;
                    }

                    // Verify can update
                    if (in_array($delivery->status, [DeliveryStatus::DELIVERED, DeliveryStatus::CANCELLED])) {
                        $results['failed'][] = [
                            'delivery_id' => $update['delivery_id'],
                            'error' => 'Already completed',
                        ];
                        continue;
                    }

                    $updateData = [
                        'status' => $update['status'],
                        'completed_at' => $update['completed_at'] ?? now(),
                        'gps_latitude' => $update['gps_latitude'] ?? null,
                        'gps_longitude' => $update['gps_longitude'] ?? null,
                        'gps_captured' => $update['gps_captured'] ?? false,
                        'delivery_note' => $update['delivery_note'] ?? null,
                    ];

                    if (isset($update['delivered_quantity'])) {
                        $updateData['delivered_package_count'] = (int) $update['delivered_quantity'];
                        $updateData['total_amount'] = $update['delivered_quantity'] * $delivery->unit_price;
                    }

                    // Deduct stock BEFORE persisting the status: each item is processed in its own
                    // try/catch inside one outer transaction, so a deduction failure must leave the
                    // delivery status unchanged for that item (otherwise it would be committed as
                    // "delivered" with no stock movement).
                    if ($update['status'] === DeliveryStatus::DELIVERED) {
                        $delivery->status = DeliveryStatus::DELIVERED;
                        if (isset($updateData['delivered_package_count'])) {
                            $delivery->delivered_package_count = $updateData['delivered_package_count'];
                        }
                        $this->stockService->deductForDelivery($delivery); // throws -> caught -> item failed, status NOT saved
                    }

                    $delivery->update($updateData);

                    $results['success'][] = [
                        'delivery_id' => $update['delivery_id'],
                        'status' => $update['status'],
                    ];

                } catch (\Exception $e) {
                    $results['failed'][] = [
                        'delivery_id' => $update['delivery_id'],
                        'error' => $e->getMessage(),
                    ];
                }
            }

            DB::commit();

            return $this->successResponse([
                'total' => count($updates),
                'successful' => count($results['success']),
                'failed' => count($results['failed']),
                'results' => $results,
            ], 'Batch sync completed');

        } catch (\Exception $e) {
            DB::rollBack();
            
            return $this->serverErrorResponse('Batch sync failed: ' . $e->getMessage());
        }
    }

    /**
     * Get delivery statistics for the staff member
     */
    public function statistics(Request $request): JsonResponse
    {
        $request->validate([
            'from_date' => 'sometimes|date',
            'to_date' => 'sometimes|date|after_or_equal:from_date',
        ]);

        $user = $request->user();
        $fromDate = $request->get('from_date', DateHelper::today()->subDays(7)->toDateString());
        $toDate = $request->get('to_date', DateHelper::today()->toDateString());

        $deliveries = Delivery::where('assigned_to', $user->id)
            ->whereBetween('delivery_date', [$fromDate, $toDate])
            ->get();

        $stats = [
            'total' => $deliveries->count(),
            'delivered' => $deliveries->where('status', 'delivered')->count(),
            'failed' => $deliveries->where('status', 'failed')->count(),
            'cancelled' => $deliveries->where('status', 'cancelled')->count(),
            'pending' => $deliveries->whereIn('status', ['pending', 'assigned'])->count(),
            'success_rate' => 0,
        ];

        if ($stats['total'] > 0) {
            $stats['success_rate'] = round(($stats['delivered'] / $stats['total']) * 100, 2);
        }

        return $this->successResponse([
            'period' => ['from' => $fromDate, 'to' => $toDate],
            'statistics' => $stats,
        ]);
    }
}
