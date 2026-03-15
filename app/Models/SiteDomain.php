<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class SiteDomain extends Model
{
    use LogsActivity;

    protected $fillable = [
        'site_id',
        'domain',
        'is_primary',
        'force_https',
        'www_redirect',
        'ssl_status',
    ];

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'force_https' => 'boolean',
            'www_redirect' => 'boolean',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function activityProperties(): array
    {
        return ['domain' => $this->domain];
    }
}
