<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreSiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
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
