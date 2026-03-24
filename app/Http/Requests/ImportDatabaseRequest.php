<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class ImportDatabaseRequest extends FormRequest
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
            'file' => ['required', 'file', 'max:102400', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! $value instanceof \Illuminate\Http\UploadedFile) {
                    $fail('The file must be a valid upload.');

                    return;
                }
                $name = strtolower($value->getClientOriginalName());
                if (! str_ends_with($name, '.sql') && ! str_ends_with($name, '.sql.gz') && ! str_ends_with($name, '.gz')) {
                    $fail('The file must be a .sql or .sql.gz file.');
                }
            }],
        ];
    }
}
