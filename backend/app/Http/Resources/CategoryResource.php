<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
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
            'name' => $this->name,
            'branch_id' => $this->branch_id,
            'business_id' => $this->business_id,
            'branch' => $this->whenLoaded('branch', function () {
                if (! $this->branch) {
                    return null;
                }

                return [
                    'id' => $this->branch->id,
                    'name' => $this->branch->name,
                    'code' => $this->branch->code,
                ];
            }),
            'business' => $this->whenLoaded('business', function () {
                if (! $this->business) {
                    return null;
                }

                return [
                    'id' => $this->business->id,
                    'business_name' => $this->business->business_name,
                    'business_code' => $this->business->business_code,
                ];
            }),
            'brands' => BrandResource::collection($this->whenLoaded('brands')),
            'created_at' => $this->created_at,
        ];
    }
}
