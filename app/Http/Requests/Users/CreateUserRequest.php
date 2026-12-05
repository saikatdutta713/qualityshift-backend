<?php

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class CreateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('users.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', Password::defaults()],
            'status' => ['sometimes', 'string', Rule::in(['active', 'inactive'])],
            'client_organization_id' => ['nullable', 'integer', 'exists:client_organizations,id'],
            'access_expires_at' => ['nullable', 'date'],
            'allow_pdf_download' => ['sometimes', 'boolean'],
            'assigned_client_ids' => ['sometimes', 'array'],
            'assigned_client_ids.*' => ['integer', 'exists:client_organizations,id'],
            'roles' => ['sometimes', 'array'],
            'roles.*' => ['string', 'exists:roles,name'],
        ];
    }
}
