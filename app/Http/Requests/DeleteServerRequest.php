<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Server;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DeleteServerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $server = $this->route('server');

        return $server instanceof Server && $this->user()?->can('delete', $server) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $server = $this->route('server');
        $name = $server instanceof Server ? (string) $server->name : '';

        return [
            'confirmed_name' => ['required', 'string', Rule::in([$name])],
            'cleanup_ssh' => ['nullable', 'boolean'],
        ];
    }
}
