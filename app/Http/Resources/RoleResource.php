<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'guard_name' => $this->guard_name,
            'permissions_count' => $this->permissions_count ?? ($this->relationLoaded('permissions') ? $this->permissions->count() : 0),
            'users_count' => $this->users_count ?? 0,
            'permissions' => $this->whenLoaded('permissions', function () {
                return $this->permissions->pluck('name')->values()->all();
            }),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
