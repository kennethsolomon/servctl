<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class DatabaseBackup extends Model
{
    use LogsActivity;

    protected $fillable = [
        'database_id',
        'filename',
        'size_bytes',
        'status',
        'error_message',
        'restored_at',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'restored_at' => 'datetime',
        ];
    }

    public function database(): BelongsTo
    {
        return $this->belongsTo(Database::class);
    }

    public function activityProperties(): array
    {
        return ['filename' => $this->filename, 'status' => $this->status];
    }
}
