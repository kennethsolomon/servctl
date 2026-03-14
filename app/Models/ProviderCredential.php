<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ProviderCredential extends Model
{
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
}
