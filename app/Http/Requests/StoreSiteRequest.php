<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\ValidDomain;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'server_id' => ['required', Rule::exists('servers', 'id')->where('user_id', $this->user()->id)],
            'domain' => ['nullable', 'string', 'max:255', new ValidDomain],
            'type' => ['required', 'in:laravel,laravel-echo,nextjs,nuxtjs,nodejs,static,wordpress'],
            'php_version' => ['nullable', 'string'],
            'repository' => ['nullable', 'url'],
            'branch' => ['nullable', 'string'],
            'create_database' => ['nullable', 'boolean'],
            'database_name' => ['required_if:create_database,true', 'nullable', 'string', 'max:255', 'regex:/^[a-zA-Z][a-zA-Z0-9_]*$/'],
            'database_type' => ['required_if:create_database,true', 'nullable', 'string', 'in:mysql,postgresql'],
        ];
    }
}
