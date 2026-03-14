<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EnvironmentVariable extends Model
{
    protected $fillable = [
        'site_id',
        'key',
        'value_encrypted',
    ];

    protected $hidden = [
        'value_encrypted',
    ];

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }
}
