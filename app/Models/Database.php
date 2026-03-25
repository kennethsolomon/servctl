<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Database extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $table = 'databases';

    protected $fillable = [
        'server_id',
        'user_id',
        'project_id',
        'linked_site_id',
        'name',
        'type',
        'status',
        'backup_frequency',
        'backup_retention_days',
        'last_backup_at',
    ];

    protected function casts(): array
    {
        return [
            'backup_retention_days' => 'integer',
            'last_backup_at' => 'datetime',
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

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Site, $this> */
    public function linkedSite(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'linked_site_id');
    }

    public function databaseUsers(): HasMany
    {
        return $this->hasMany(DatabaseUser::class);
    }

    public function backups(): HasMany
    {
        return $this->hasMany(DatabaseBackup::class);
    }

    /** Alias for implicit scoped route binding ({databaseBackup} parameter). */
    public function databaseBackups(): HasMany
    {
        return $this->backups();
    }

    public function activityProperties(): array
    {
        return ['name' => $this->name, 'type' => $this->type];
    }
}
