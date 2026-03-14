<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class MailAlias extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $fillable = [
        'mail_domain_id',
        'source',
        'destination',
    ];

    public function mailDomain(): BelongsTo
    {
        return $this->belongsTo(MailDomain::class);
    }

    public function activityProperties(): array
    {
        return ['source' => $this->source, 'destination' => $this->destination];
    }
}
