<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierMonthlyStatementResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'statement_number' => $this->statement_number,
            'statement_month' => $this->statement_month,
            'statement_date' => $this->statement_date?->toDateString(),
            'period_start' => $this->period_start?->toDateString(),
            'period_end' => $this->period_end?->toDateString(),
            'opening_balance' => (float) $this->opening_balance,
            'total_purchases' => (float) $this->total_purchases,
            'total_payments' => (float) $this->total_payments,
            'total_adjustments' => (float) $this->total_adjustments,
            'closing_balance' => (float) $this->closing_balance,
            'status' => $this->status,
            'status_description' => $this->getStatusDescription(),
            'status_badge_color' => $this->getStatusBadgeColor(),
            'generated_at' => $this->generated_at?->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'acknowledged_at' => $this->acknowledged_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'notes' => $this->notes,
            'supplier' => new SupplierResource($this->whenLoaded('supplier')),
            'payments' => SupplierMonthlyPaymentResource::collection($this->whenLoaded('payments')),
            'total_payments_made' => $this->getTotalPayments(),
            'remaining_balance' => $this->getRemainingBalance(),
            'is_fully_paid' => $this->isFullyPaid(),
            'created_by' => new UserResource($this->whenLoaded('createdBy')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
