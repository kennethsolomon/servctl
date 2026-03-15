<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

final class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;
    use LogsActivity;

    protected $fillable = [
        'user_id',
        'name',
        'description',
        'repository',
        'default_branch',
        'status',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Site, $this> */
    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }

    /** @return HasMany<Database, $this> */
    public function databases(): HasMany
    {
        return $this->hasMany(Database::class);
    }

    /** @return HasManyThrough<Deployment, Site, $this> */
    public function deployments(): HasManyThrough
    {
        return $this->hasManyThrough(Deployment::class, Site::class);
    }

    public function activityProperties(): array
    {
        return ['name' => $this->name];
    }
}
