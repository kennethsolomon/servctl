<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Site extends Model
{
    use HasFactory;

    protected $fillable = [
        'server_id',
        'user_id',
        'domain',
        'type',
        'php_version',
        'web_root',
        'status',
        'repository',
        'branch',
        'worker_enabled',
        'worker_connection',
        'worker_queue',
        'worker_tries',
        'scheduler_enabled',
    ];

    protected function casts(): array
    {
        return [
            'worker_enabled' => 'boolean',
            'worker_tries' => 'integer',
            'scheduler_enabled' => 'boolean',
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

    public function deployments(): HasMany
    {
        return $this->hasMany(Deployment::class);
    }

    public function environmentVariables(): HasMany
    {
        return $this->hasMany(EnvironmentVariable::class);
    }
}
