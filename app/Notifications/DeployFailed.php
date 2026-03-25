<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Deployment;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

final class DeployFailed extends Notification
{
    use Queueable;

    public function __construct(
        public Deployment $deployment,
        public string $error,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        /** @var \App\Models\Site $site */
        $site = $this->deployment->site;

        return [
            'type' => 'deploy_failed',
            'title' => 'Deployment failed',
            'message' => "Deploy #{$this->deployment->id} on {$site->domain} failed: {$this->error}",
            'deployment_id' => $this->deployment->id,
            'site_id' => $site->id,
            'site_domain' => $site->domain,
        ];
    }
}
