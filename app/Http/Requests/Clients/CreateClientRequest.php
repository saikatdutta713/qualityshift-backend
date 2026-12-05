<?php

namespace App\Http\Requests\Clients;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('clients.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required',
                'string',
                'max:50',
                'regex:/^[a-zA-Z0-9_-]+$/',
                'unique:client_organizations,code',
            ],
            'status' => ['sometimes', 'string', Rule::in(['draft', 'active', 'inactive'])],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'string', 'max:1048576'],
            'industry' => ['nullable', 'string', 'max:100'],
            'standards' => ['nullable', 'array'],
            'standards.*' => ['string', 'max:100'],
            'doc_prefix' => ['nullable', 'string', 'max:50', 'regex:/^[a-zA-Z0-9_\/-]+$/'],
            'default_issue_no' => ['nullable', 'string', 'max:20'],
            'default_rev_no' => ['nullable', 'string', 'max:20'],
            'prepared_by_title' => ['nullable', 'string', 'max:100'],
            'incharge_title' => ['nullable', 'string', 'max:100'],
            'approved_by_title' => ['nullable', 'string', 'max:100'],
            'director_title' => ['nullable', 'string', 'max:100'],
            'payment_status' => ['sometimes', 'string', Rule::in(['pending', 'paid', 'overdue'])],
            'renewal_date' => ['nullable', 'date'],
            'lapse_behavior' => ['sometimes', 'string', Rule::in(['read_only', 'locked'])],
        ];
    }
}
