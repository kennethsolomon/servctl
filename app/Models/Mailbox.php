<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Mailbox extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $fillable = [
        'mail_domain_id',
        'email',
        'password_encrypted',
        'quota_mb',
        'status',
        'status_message',
    ];

    protected $hidden = [
        'password_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'quota_mb' => 'integer',
        ];
    }

    public function mailDomain(): BelongsTo
    {
        return $this->belongsTo(MailDomain::class);
    }

    public function activityProperties(): array
    {
        return ['email' => $this->email];
    }
}
