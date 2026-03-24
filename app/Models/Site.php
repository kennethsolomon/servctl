<?php

declare(strict_types=1);

namespace App\Models;

use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

final class Site extends Model
{
    use HasFactory;
    use LogsActivity;

    protected $fillable = [
        'server_id',
        'user_id',
        'project_id',
        'domain',
        'type',
        'php_version',
        'web_root',
        'status',
        'dns_verified',
        'ssl_status',
        'repository',
        'branch',
        'webhook_secret',
        'deploy_script',
        'linked_dirs',
        'linked_files',
        'worker_enabled',
        'worker_connection',
        'worker_queue',
        'worker_tries',
        'worker_timeout',
        'worker_sleep',
        'worker_command',
        'worker_auto_detected',
        'scheduler_enabled',
        'source_type',
        'template_slug',
        'source_provider_id',
    ];

    protected $hidden = [
        'webhook_secret',
    ];

    protected $appends = ['url'];

    protected function casts(): array
    {
        return [
            'dns_verified' => 'boolean',
            'worker_enabled' => 'boolean',
            'worker_auto_detected' => 'boolean',
            'worker_tries' => 'integer',
            'worker_timeout' => 'integer',
            'worker_sleep' => 'integer',
            'scheduler_enabled' => 'boolean',
            'linked_dirs' => 'array',
            'linked_files' => 'array',
        ];
    }

    public function getUrlAttribute(): string
    {
        if ($this->ssl_status === 'active' && $this->hasCustomDomain()) {
            return "https://{$this->domain}";
        }

        return "http://{$this->domain}";
    }

    public function hasCustomDomain(): bool
    {
        return ! empty($this->domain) && ! filter_var($this->domain, FILTER_VALIDATE_IP);
    }

    public function getNodePort(): int
    {
        return 3000 + $this->id;
    }

    public function getReverbPort(): int
    {
        return 8080 + $this->id;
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

    public function deployments(): HasMany
    {
        return $this->hasMany(Deployment::class);
    }

    public function environmentVariables(): HasMany
    {
        return $this->hasMany(EnvironmentVariable::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(SiteDomain::class);
    }

    /** @return HasMany<SiteDomain, $this> */
    public function siteDomains(): HasMany
    {
        return $this->domains();
    }

    /** @return HasOne<Database, $this> */
    public function linkedDatabase(): HasOne
    {
        return $this->hasOne(Database::class, 'linked_site_id');
    }

    /** @return BelongsTo<SourceProvider, $this> */
    public function sourceProvider(): BelongsTo
    {
        return $this->belongsTo(SourceProvider::class);
    }

    public function activityProperties(): array
    {
        return ['domain' => $this->domain, 'type' => $this->type];
    }
}
