<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Service extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $fillable = [
        'server_id',
        'name',
        'type',
        'status',
    ];

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function activityProperties(): array
    {
        return ['name' => $this->name, 'status' => $this->status];
    }
}
