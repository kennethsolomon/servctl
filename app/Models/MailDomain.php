<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use App\Enums\MailMode;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class MailDomain extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $fillable = [
        'server_id',
        'user_id',
        'domain',
        'status',
        'dns_verified',
        'dkim_key',
        'mail_mode',
        'mail_server_provisioned',
        'webmail_enabled',
        'spam_filtering_enabled',
        'provisioning_log',
    ];

    protected $hidden = [
        'dkim_private_key_encrypted',
        'webmail_des_key_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'dns_verified' => 'boolean',
            'mail_mode' => MailMode::class,
            'mail_server_provisioned' => 'boolean',
            'webmail_enabled' => 'boolean',
            'spam_filtering_enabled' => 'boolean',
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

    public function activityProperties(): array
    {
        $mode = $this->mail_mode;

        return ['domain' => $this->domain, 'mail_mode' => $mode instanceof MailMode ? $mode->value : 'none'];
    }
}
