<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubcategoryResource extends JsonResource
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
            'category_id' => $this->category_id,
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
            'category' => $this->whenLoaded('category', fn () => $this->category ? new CategoryResource($this->category) : null),
            'created_at' => $this->created_at
                ? ($this->created_at instanceof \DateTimeInterface
                    ? $this->created_at->format(\DateTimeInterface::ATOM)
                    : \Illuminate\Support\Carbon::parse($this->created_at)->toIso8601String())
                : null,
        ];
    }
}
