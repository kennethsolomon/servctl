<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreSiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'server_id' => ['required', 'exists:servers,id'],
            'domain' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:laravel,nodejs,static'],
            'php_version' => ['nullable', 'string'],
            'repository' => ['nullable', 'url'],
            'branch' => ['nullable', 'string'],
        ];
    }
}
