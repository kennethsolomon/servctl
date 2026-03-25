<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Server;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreFirewallRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $server = $this->route('server');

        return $server instanceof Server && $this->user()?->can('update', $server) === true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'protocol' => ['required', 'string', 'in:tcp,udp,both'],
            'action' => ['required', 'string', 'in:allow,deny'],
            'source_ip' => ['nullable', 'string', 'ip'],
        ];
    }
}
