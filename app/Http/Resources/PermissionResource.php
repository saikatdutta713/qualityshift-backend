<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PermissionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $parts = explode('.', (string) $this->name);
        $group = count($parts) > 1 ? $parts[0] : 'general';

        return [
            'id' => $this->id,
            'name' => $this->name,
            'group' => $group,
            'guard_name' => $this->guard_name,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
