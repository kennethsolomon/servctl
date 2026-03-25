<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ProviderCredential extends Model
{
    /** @use HasFactory<\Database\Factories\ProviderCredentialFactory> */
    use HasFactory;
    use LogsActivity;

    protected $fillable = [
        'user_id',
        'provider',
        'api_key_encrypted',
        'label',
    ];

    protected $hidden = [
        'api_key_encrypted',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function activityProperties(): array
    {
        return ['provider' => $this->provider, 'label' => $this->label];
    }
}
