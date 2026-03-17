<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\ValidDomain;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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
            'source_provider_id' => ['nullable', Rule::exists('source_providers', 'id')->where('user_id', $this->user()?->id)],
            'repository' => ['required_if:source_type,github', 'nullable', 'string', 'regex:/^(?:https:\/\/github\.com\/[a-zA-Z0-9_.\-]+\/[a-zA-Z0-9_.\-]+(?:\.git)?|[a-zA-Z0-9_.\-]+\/[a-zA-Z0-9_.\-]+)$/'],
            'branch' => ['nullable', 'string'],
            'env_vars' => ['nullable', 'array'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $envVars = $this->input('env_vars', []);

            if (! is_array($envVars)) {
                return;
            }

            foreach (array_keys($envVars) as $key) {
                if (! preg_match('/^[A-Z][A-Z0-9_]*$/', (string) $key)) {
                    $v->errors()->add('env_vars', "Invalid environment variable key: {$key}. Keys must be uppercase letters, digits, and underscores only.");
                }
            }
        });
    }
}
