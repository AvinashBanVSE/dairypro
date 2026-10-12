<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $canViewFinancialData = $user && ! $user->hasAnyRole(['counter_staff', 'delivery_staff']);

        return [
            'id' => $this->id,
            'supplier_code' => $this->supplier_code,
            'name' => $this->name,
            'contact_person' => $this->contact_person,
            'phone' => $this->phone,
            'alternate_phone' => $this->alternate_phone,
            'email' => $this->email,
            'address' => $this->address,
            'supplier_type' => $this->supplier_type,
            'payment_terms' => $this->when($canViewFinancialData, $this->payment_terms),
            'credit_days' => $this->when($canViewFinancialData, $this->credit_days),
            'credit_limit' => $this->when($canViewFinancialData && isset($this->credit_limit), (float) $this->credit_limit),
            'current_balance' => $this->when($canViewFinancialData, (float) $this->current_balance),
            'is_active' => $this->is_active,
            'notes' => $this->notes,
            'branch' => new BranchResource($this->whenLoaded('branch')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
