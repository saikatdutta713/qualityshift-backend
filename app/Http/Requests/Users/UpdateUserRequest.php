<?php

namespace App\Http\Requests\Users;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $targetUser = $this->route('user');
        return $this->user()?->can('update', $targetUser) ?? false;
    }

    public function rules(): array
    {
        $userId = $this->route('user')?->id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($userId),
            ],
            'password' => ['nullable', 'string', Password::defaults()],
            'client_organization_id' => ['nullable', 'integer', 'exists:client_organizations,id'],
            'access_expires_at' => ['nullable', 'date'],
            'allow_pdf_download' => ['sometimes', 'boolean'],
            'assigned_client_ids' => ['sometimes', 'array'],
            'assigned_client_ids.*' => ['integer', 'exists:client_organizations,id'],
        ];
    }
}
