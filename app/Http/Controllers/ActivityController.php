<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ActivityController extends Controller
{
    /**
     * Map of filter-friendly resource names to morph class names.
     *
     * @var array<string, string>
     */
    private const array RESOURCE_TYPE_MAP = [
        'project' => 'App\Models\Project',
        'server' => 'App\Models\Server',
        'site' => 'App\Models\Site',
        'deployment' => 'App\Models\Deployment',
        'database' => 'App\Models\Database',
        'database_user' => 'App\Models\DatabaseUser',
        'database_backup' => 'App\Models\DatabaseBackup',
        'mail_domain' => 'App\Models\MailDomain',
        'mailbox' => 'App\Models\Mailbox',
        'mail_alias' => 'App\Models\MailAlias',
        'source_provider' => 'App\Models\SourceProvider',
        'provider_credential' => 'App\Models\ProviderCredential',
        'environment_variable' => 'App\Models\EnvironmentVariable',
        'site_domain' => 'App\Models\SiteDomain',
        'service' => 'App\Models\Service',
    ];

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
