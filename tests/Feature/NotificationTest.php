<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Database;
use App\Models\DatabaseBackup;
use App\Models\Deployment;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Notifications\BackupCompleted;
use App\Notifications\DeployFailed;
use App\Notifications\ServerWentOffline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

final class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_deploy_failed_notification_has_correct_data(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['server_id' => $server->id, 'user_id' => $user->id, 'domain' => 'test.com']);
        $deployment = Deployment::factory()->create(['site_id' => $site->id]);

        $notification = new DeployFailed($deployment, 'npm run build failed');
        $data = $notification->toArray($user);

        $this->assertSame('deploy_failed', $data['type']);
        $this->assertSame('Deployment failed', $data['title']);
        $this->assertStringContainsString('test.com', $data['message']);
        $this->assertStringContainsString('npm run build failed', $data['message']);
    }

    public function test_server_offline_notification_has_correct_data(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'name' => 'prod-1', 'ip' => '1.2.3.4']);

        $notification = new ServerWentOffline($server);
        $data = $notification->toArray($user);

        $this->assertSame('server_offline', $data['type']);
        $this->assertStringContainsString('prod-1', $data['message']);
        $this->assertStringContainsString('1.2.3.4', $data['message']);
    }

    public function test_backup_completed_notification_has_correct_data(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'name' => 'mydb',
        ]);
        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'filename' => 'mydb_2026.sql.gz',
            'status' => 'completed',
        ]);

        $notification = new BackupCompleted($backup);
        $data = $notification->toArray($user);

        $this->assertSame('backup_completed', $data['type']);
        $this->assertStringContainsString('mydb', $data['message']);
    }

    public function test_notification_api_returns_notifications(): void
    {
        $user = User::factory()->create();

        Notification::fake();

        $user->notify(new ServerWentOffline(Server::factory()->create(['user_id' => $user->id])));

        Notification::assertSentTo($user, ServerWentOffline::class);
    }

    public function test_notification_index_endpoint_returns_json(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->getJson('/notifications');

        $response->assertOk();
        $response->assertJsonStructure([
            'notifications',
            'unread_count',
        ]);
    }

    public function test_mark_all_as_read(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->postJson('/notifications/read-all');

        $response->assertOk();
        $response->assertJson(['success' => true]);
    }
}
