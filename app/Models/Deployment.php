<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Deployment extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $fillable = [
        'site_id',
        'commit_hash',
        'branch',
        'status',
        'log',
        'diagnostics',
        'duration',
        'deployed_at',
    ];

    protected function casts(): array
    {
        return [
            'deployed_at' => 'datetime',
            'duration' => 'integer',
            'diagnostics' => 'array',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function activityProperties(): array
    {
        return ['branch' => $this->branch, 'status' => $this->status];
    }
}
