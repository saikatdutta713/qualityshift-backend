<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientOrganizationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'status' => $this->status,
            'contact_email' => $this->contact_email,
            'contact_phone' => $this->contact_phone,
            'address' => $this->address,
            'logo' => $this->logo,
            'industry' => $this->industry,
            'standards' => $this->standards ?? [],
            'doc_prefix' => $this->doc_prefix,
            'default_issue_no' => $this->default_issue_no ?? '01',
            'default_rev_no' => $this->default_rev_no ?? '00',
            'prepared_by_title' => $this->prepared_by_title,
            'incharge_title' => $this->incharge_title,
            'approved_by_title' => $this->approved_by_title,
            'director_title' => $this->director_title,
            'payment_status' => $this->payment_status ?? 'pending',
            'renewal_date' => $this->renewal_date?->format('Y-m-d'),
            'lapse_behavior' => $this->lapse_behavior ?? 'read_only',
            'workspace_access_mode' => $this->workspaceAccessMode(),
            'users_count' => $this->whenCounted('users'),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
