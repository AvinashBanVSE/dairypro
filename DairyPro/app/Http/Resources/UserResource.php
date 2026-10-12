<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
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
            'email' => $this->email,
            'phone' => $this->phone,
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->pluck('role')->toArray()),
            'branch' => new BranchResource($this->whenLoaded('branch')),
            'business' => $this->whenLoaded('business', fn () => [
                'id' => $this->business->id,
                'business_name' => $this->business->business_name,
                'slug' => $this->business->slug,
            ]),
            'business_id' => $this->business_id,
            'branch_id' => $this->branch_id,
            'is_active' => $this->is_active,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
        ];
    }
}
