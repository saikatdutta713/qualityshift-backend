<?php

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
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'status' => $this->status,
            'client_organization_id' => $this->client_organization_id,
            'access_expires_at' => $this->access_expires_at?->toISOString(),
            'allow_pdf_download' => (bool) $this->allow_pdf_download,
            'assigned_client_ids' => $this->whenLoaded('assignedClients', function () {
                return $this->assignedClients->pluck('id')->values()->all();
            }),
            'client_organization' => $this->whenLoaded('clientOrganization', function () {
                return $this->clientOrganization ? [
                    'id' => $this->clientOrganization->id,
                    'name' => $this->clientOrganization->name,
                    'code' => $this->clientOrganization->code,
                    'status' => $this->clientOrganization->status,
                    'payment_status' => $this->clientOrganization->payment_status ?? 'pending',
                    'renewal_date' => $this->clientOrganization->renewal_date?->format('Y-m-d'),
                    'lapse_behavior' => $this->clientOrganization->lapse_behavior ?? 'read_only',
                    'workspace_access_mode' => $this->clientOrganization->workspaceAccessMode(),
                ] : null;
            }),
            'roles' => $this->roles->pluck('name')->values()->all(),
            'permissions' => $this->getAllPermissions()->pluck('name')->values()->all(),
            'notification_preferences' => $this->notification_preferences ?? [
                'email_notifications' => true,
                'security_alerts' => true,
                'document_updates' => false,
            ],
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
