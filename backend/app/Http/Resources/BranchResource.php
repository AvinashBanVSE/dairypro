<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BranchResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, // UUID
            'name' => $this->name,
            'code' => $this->code,
            'address' => $this->when($request->user()?->hasAnyRole(['portal_owner', 'business_owner', 'manager']), $this->address),
            'phone' => $this->when($request->user()?->hasAnyRole(['portal_owner', 'business_owner', 'manager']), $this->phone),
            'is_active' => $this->is_active,
        ];
    }
}
