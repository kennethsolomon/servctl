<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Database;
use App\Models\DatabaseBackup;
use App\Models\DatabaseUser;
use App\Models\Deployment;
use App\Models\EnvironmentVariable;
use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\MailDomain;
use App\Models\Project;
use App\Models\ProviderCredential;
use App\Models\Server;
use App\Models\Service;
use App\Models\Site;
use App\Models\SiteDomain;
use App\Models\SourceProvider;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ActivityController extends Controller
{
    /**
     * Map of filter-friendly resource names to morph class names.
     *
     * @var array<string, class-string>
     */
    private const array RESOURCE_TYPE_MAP = [
        'project' => Project::class,
        'server' => Server::class,
        'site' => Site::class,
        'deployment' => Deployment::class,
        'database' => Database::class,
        'database_user' => DatabaseUser::class,
        'database_backup' => DatabaseBackup::class,
        'mail_domain' => MailDomain::class,
        'mailbox' => Mailbox::class,
        'mail_alias' => MailAlias::class,
        'source_provider' => SourceProvider::class,
        'provider_credential' => ProviderCredential::class,
        'environment_variable' => EnvironmentVariable::class,
        'site_domain' => SiteDomain::class,
        'service' => Service::class,
    ];

    public function forSite(Request $request, Project $project, Site $site): Response
    {
        $query = $request->user()
            ->activityLogs()
            ->with('subject')
            ->where(function ($q) use ($site): void {
                $q->where(function ($q2) use ($site): void {
                    $q2->where('subject_type', Site::class)
                        ->where('subject_id', $site->id);
                })->orWhere(function ($q2) use ($site): void {
                    $q2->where('subject_type', Deployment::class)
                        ->whereIn('subject_id', $site->deployments()->pluck('id'));
                });
            })
            ->latest();

        $resourceType = $request->query('resource_type');
        if (is_string($resourceType) && isset(self::RESOURCE_TYPE_MAP[$resourceType])) {
            $query->where('subject_type', self::RESOURCE_TYPE_MAP[$resourceType]);
        }

        $activities = $query->paginate(20)->withQueryString();

        return Inertia::render('projects/sites/activity', [
            'project' => $project,
            'site' => $site,
            'activities' => $activities,
            'filters' => ['resource_type' => $resourceType],
        ]);
    }

    public function index(Request $request): Response
    {
        $query = $request->user()
            ->activityLogs()
            ->with('subject')
            ->latest();

        // Filter by resource type (subject_type)
        $resourceType = $request->query('resource_type');
        if (is_string($resourceType) && isset(self::RESOURCE_TYPE_MAP[$resourceType])) {
            $query->where('subject_type', self::RESOURCE_TYPE_MAP[$resourceType]);
        }

        // Filter by action (exact match or suffix match like "created", "deleted")
        $action = $request->query('action');
        if (is_string($action) && $action !== '') {
            if (str_contains($action, '.')) {
                // Exact match: "server.created"
                $query->where('action', $action);
            } else {
                // Suffix match: "created" matches "server.created", "project.created", etc.
                $query->where('action', 'like', '%.'.str_replace(['%', '_'], ['\%', '\_'], $action));
            }
        }

        $activities = $query->paginate(25)->withQueryString();

        return Inertia::render('activity/index', [
            'activities' => $activities,
            'filters' => [
                'resource_type' => $resourceType,
                'action' => $action,
            ],
            'resourceTypes' => array_keys(self::RESOURCE_TYPE_MAP),
            'actionTypes' => ['created', 'updated', 'deleted', 'deployed', 'rollback', 'connection_tested', 'bootstrap_started', 'ssl_requested', 'provisioned', 'backup_started', 'restore_started', 'linked_to_site', 'unlinked_from_site', 'password_reset', 'dns_verified', 'dkim_regenerated', 'mode_changed', 'spam_filtering_toggled', 'webmail_toggled', 'connected'],
        ]);
    }
}
