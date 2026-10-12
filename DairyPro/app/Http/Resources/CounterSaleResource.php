<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CounterSaleResource extends JsonResource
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
            'sale_number' => $this->sale_number,
            'customer' => new CustomerResource($this->whenLoaded('customer')),
            'sale_date' => $this->sale_date,
            'subtotal' => (float) $this->subtotal,
            'total_amount' => (float) $this->total_amount,
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status,
            'prepaid_amount_used' => (float) $this->prepaid_amount_used,
            'cash_received' => $this->when(isset($this->cash_received), (float) $this->cash_received),
            'items' => CounterSaleItemResource::collection($this->whenLoaded('items')),
            'created_by' => new UserResource($this->whenLoaded('createdBy')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
