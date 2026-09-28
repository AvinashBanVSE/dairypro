<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Calculate total content quantity (package_quantity × content per package)
        $totalContentQuantity = null;
        $contentUnit = null;
        $contentUnitShort = null;
        
        if ($this->relationLoaded('productVariant') && $this->productVariant) {
            $totalContentQuantity = $this->package_quantity * $this->productVariant->content_quantity;
            $contentUnit = $this->productVariant->content_unit;
            
            // Get short unit format
            $contentUnitShort = match($contentUnit) {
                'liter' => 'L',
                'milliliter' => 'ML',
                'kilogram' => 'KG',
                'gram' => 'G',
                default => strtoupper($contentUnit),
            };
        }
        
        return [
            'id' => $this->id,
            'customer_id' => $this->customer_id,
            'product_variant_id' => $this->product_variant_id,
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'product_variant' => new ProductVariantResource($this->whenLoaded('productVariant')),
            'package_quantity' => $this->package_quantity,
            'billing_type' => $this->billing_type,
            'delivery_schedule_type' => $this->delivery_schedule_type,
            'interval_days' => $this->interval_days,
            'delivery_slot' => $this->delivery_slot,
            'price_type' => $this->price_type,
            'delivery_days' => $this->delivery_days,
            'excluded_dates' => $this->excluded_dates,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'is_active' => $this->is_active,
            'is_paused' => $this->is_paused,
            'pause_start_date' => $this->pause_start_date,
            'pause_end_date' => $this->pause_end_date,
            'auto_renew' => $this->auto_renew,
            'paused_at' => $this->paused_at?->toIso8601String(),
            'paused_by' => $this->paused_by,
            'pause_reason' => $this->pause_reason,
            
            // Calculated content fields for UX
            'total_content_quantity' => $totalContentQuantity,
            'content_unit' => $contentUnit,
            'content_unit_short' => $contentUnitShort,
            
            // Dynamic fields (added by controller)
            'current_price' => $this->when(isset($this->current_price), $this->current_price),
            'status' => $this->when(isset($this->status), $this->status),
            
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
