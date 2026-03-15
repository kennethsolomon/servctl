<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Server extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $fillable = [
        'name',
        'ip',
        'ssh_port',
        'ssh_user',
        'status',
        'bootstrap_log',
        'os',
        'cpu',
        'ram',
        'disk',
        'type',
        'provider',
        'provider_id',
        'region',
    ];

    protected $hidden = [
        'bootstrap_log',
    ];

    protected function casts(): array
    {
        return [
            'ssh_port' => 'integer',
            'cpu' => 'integer',
            'ram' => 'integer',
            'disk' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sshKey(): HasOne
    {
        return $this->hasOne(ServerSshKey::class);
    }

    public function sites(): HasMany
    {
        return $this->hasMany(Site::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function databases(): HasMany
    {
        return $this->hasMany(Database::class);
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(ServerMetric::class);
    }

    public function mailDomains(): HasMany
    {
        return $this->hasMany(MailDomain::class);
    }

    public function activityProperties(): array
    {
        return ['name' => $this->name, 'ip' => $this->ip];
    }
}
