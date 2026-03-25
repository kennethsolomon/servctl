<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Server;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

final class ServerWentOffline extends Notification
{
    use Queueable;

    public function __construct(
        public Server $server,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'server_offline',
            'title' => 'Server went offline',
            'message' => "Server {$this->server->name} ({$this->server->ip}) is offline.",
            'server_id' => $this->server->id,
            'server_name' => $this->server->name,
        ];
    }
}
