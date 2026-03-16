<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Site;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DeleteSiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $site = $this->route('site');

        return $site instanceof Site && $this->user()?->can('delete', $site) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $site = $this->route('site');
        $domain = $site instanceof Site ? (string) $site->domain : '';

        return [
            'delete_database' => ['nullable', 'boolean'],
            'confirmed_name' => ['required', 'string', Rule::in([$domain])],
        ];
    }
}
