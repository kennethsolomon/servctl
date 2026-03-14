<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use Database\Factories\SourceProviderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SourceProvider extends Model
{
    /** @use HasFactory<SourceProviderFactory> */
    use HasFactory;
    use LogsActivity;

    protected $fillable = [
        'user_id',
        'provider',
        'provider_user_id',
        'name',
        'nickname',
        'token',
        'refresh_token',
        'expires_at',
    ];

    protected $hidden = [
        'token',
        'refresh_token',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'expires_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function activityProperties(): array
    {
        return ['provider' => $this->provider, 'name' => $this->name];
    }
}
