<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductVariantResource extends JsonResource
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
            'subcategory_id' => $this->subcategory_id,
            'sku' => $this->sku,
            'name' => $this->name,
            'packaging_type' => $this->packaging_type,
            'content_unit' => $this->content_unit,
            'content_quantity' => (float) $this->content_quantity,
            'hsn_code' => $this->hsn_code,
            'gst_rate' => $this->gst_rate !== null ? (float) $this->gst_rate : null,
            'is_active' => $this->is_active,
            'subcategory' => new SubcategoryResource($this->whenLoaded('subcategory')),
            'retail_price' => $this->when(isset($this->retail_price), (float) $this->retail_price),
            'wholesale_price' => $this->when(isset($this->wholesale_price), (float) $this->wholesale_price),
            'created_at' => $this->created_at
                ? ($this->created_at instanceof \DateTimeInterface
                    ? $this->created_at->format(\DateTimeInterface::ATOM)
                    : \Illuminate\Support\Carbon::parse($this->created_at)->toIso8601String())
                : null,
            'updated_at' => $this->updated_at
                ? ($this->updated_at instanceof \DateTimeInterface
                    ? $this->updated_at->format(\DateTimeInterface::ATOM)
                    : \Illuminate\Support\Carbon::parse($this->updated_at)->toIso8601String())
                : null,
        ];
    }
}
