<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeliveryResource extends JsonResource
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
            'delivery_group_id' => $this->delivery_group_id,
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'product_variant' => new ProductVariantResource($this->whenLoaded('productVariant')),
            'subscription_id' => $this->subscription_id,
            'quantity' => (float) $this->package_quantity,
            'package_quantity' => (float) $this->package_quantity,
            'delivered_package_count' => (float) $this->delivered_package_count,
            'unit_price' => (float) $this->unit_price,
            'discount_amount' => (float) $this->discount_amount,
            'total_amount' => (float) $this->total_amount,
            'delivery_date' => $this->delivery_date,
            'delivery_slot' => $this->delivery_slot,
            'status' => $this->status,
            'assigned_to' => new UserResource($this->whenLoaded('assignedTo')),
            'delivery_note' => $this->delivery_note,
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'gps_latitude' => $this->gps_latitude,
            'gps_longitude' => $this->gps_longitude,
            
            // Calculated content fields for UX
            'total_content_quantity' => $totalContentQuantity,
            'content_unit' => $contentUnit,
            'content_unit_short' => $contentUnitShort,
            
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
