<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\ValidDomain;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DeployFromPlanRequest extends FormRequest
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
            'server_id' => ['required', Rule::exists('servers', 'id')->where('user_id', $this->user()?->id)],
            'domain' => ['nullable', 'string', 'max:255', new ValidDomain],
            'type' => ['required', 'in:laravel,laravel-echo,nextjs,nuxtjs,nodejs,static,wordpress'],
            'source_type' => ['required', 'in:template,github,zip'],
            'template_slug' => ['required_if:source_type,template', 'nullable', 'string'],
            'repository' => ['required_if:source_type,github', 'nullable', 'url'],
            'branch' => ['nullable', 'string'],
            'env_vars' => ['nullable', 'array'],
        ];
    }
}
