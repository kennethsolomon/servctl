<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class MailDomain extends Model
{
    use HasFactory;

    protected $fillable = [
        'server_id',
        'user_id',
        'domain',
        'status',
        'dns_verified',
        'dkim_key',
    ];

    protected function casts(): array
    {
        return [
            'dns_verified' => 'boolean',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function mailboxes(): HasMany
    {
        return $this->hasMany(Mailbox::class);
    }

    public function mailAliases(): HasMany
    {
        return $this->hasMany(MailAlias::class);
    }
}
