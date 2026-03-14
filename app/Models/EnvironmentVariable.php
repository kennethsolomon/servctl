<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class EnvironmentVariable extends Model
{
    use LogsActivity;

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

    public function activityProperties(): array
    {
        return ['key' => $this->key];
    }
}
