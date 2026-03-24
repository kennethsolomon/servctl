<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SFTP;
use Tests\TestCase;

final class FileControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $project;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $this->user->id]);
        $this->project = Project::factory()->create(['user_id' => $this->user->id]);
        $this->site = Site::factory()->create([
            'server_id' => $server->id,
            'user_id' => $this->user->id,
            'project_id' => $this->project->id,
            'domain' => 'example.com',
        ]);
    }

    private function mockSftp(?SFTP $sftp = null): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectSftp')->andReturn($sftp);
        $this->instance(SshService::class, $mock);
    }

    public function test_list_returns_directory_contents(): void
    {
        $sftp = Mockery::mock(SFTP::class);
        $sftp->shouldReceive('rawlist')
            ->with('/home/deploy/example.com/current')
            ->andReturn([
                '.' => ['type' => 2],
                '..' => ['type' => 2],
                'app' => ['type' => 2, 'size' => 0, 'mtime' => 1711234567, 'permissions' => 0o40755],
                'composer.json' => ['type' => 1, 'size' => 2100, 'mtime' => 1711234567, 'permissions' => 0o100644],
            ]);
        $sftp->shouldReceive('disconnect');

        $this->mockSftp($sftp);

        $response = $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/sites/{$this->site->id}/files?path=/home/deploy/example.com/current");

        $response->assertOk();
        $data = $response->json('entries');
        $this->assertCount(2, $data);
        $this->assertSame('app', $data[0]['name']);
        $this->assertSame('dir', $data[0]['type']);
        $this->assertSame('composer.json', $data[1]['name']);
        $this->assertSame('file', $data[1]['type']);
        $this->assertSame(2100, $data[1]['size']);
    }

    public function test_list_rejects_path_traversal(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/sites/{$this->site->id}/files?path=/home/deploy/example.com/../../etc/passwd");

        $response->assertForbidden();
        $response->assertJson(['error' => 'Invalid path.']);
    }

    public function test_list_rejects_path_outside_site_root(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/sites/{$this->site->id}/files?path=/etc/nginx");

        $response->assertForbidden();
    }

    public function test_read_returns_file_content(): void
    {
        $sftp = Mockery::mock(SFTP::class);
        $sftp->shouldReceive('stat')
            ->with('/home/deploy/example.com/current/.env')
            ->andReturn(['size' => 50]);
        $sftp->shouldReceive('get')
            ->with('/home/deploy/example.com/current/.env')
            ->andReturn("APP_NAME=Test\nAPP_ENV=production");
        $sftp->shouldReceive('disconnect');

        $this->mockSftp($sftp);

        $response = $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/sites/{$this->site->id}/files/read?path=/home/deploy/example.com/current/.env");

        $response->assertOk();
        $response->assertJson([
            'binary' => false,
            'size' => 50,
        ]);
        $this->assertStringContainsString('APP_NAME=Test', $response->json('content'));
    }

    public function test_read_rejects_large_files(): void
    {
        $sftp = Mockery::mock(SFTP::class);
        $sftp->shouldReceive('stat')
            ->andReturn(['size' => 2_000_000]);
        $sftp->shouldReceive('disconnect');

        $this->mockSftp($sftp);

        $response = $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/sites/{$this->site->id}/files/read?path=/home/deploy/example.com/current/large.bin");

        $response->assertOk();
        $response->assertJson(['binary' => true]);
    }

    public function test_write_saves_file(): void
    {
        $sftp = Mockery::mock(SFTP::class);
        $sftp->shouldReceive('put')
            ->with('/home/deploy/example.com/current/.env', 'APP_NAME=Updated')
            ->andReturn(true);
        $sftp->shouldReceive('disconnect');

        $this->mockSftp($sftp);

        $response = $this->actingAs($this->user)
            ->putJson("/projects/{$this->project->id}/sites/{$this->site->id}/files/write", [
                'path' => '/home/deploy/example.com/current/.env',
                'content' => 'APP_NAME=Updated',
            ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);
    }

    public function test_delete_removes_file(): void
    {
        $sftp = Mockery::mock(SFTP::class);
        $sftp->shouldReceive('stat')
            ->with('/home/deploy/example.com/current/temp.txt')
            ->andReturn(['type' => 1]);
        $sftp->shouldReceive('delete')
            ->with('/home/deploy/example.com/current/temp.txt')
            ->andReturn(true);
        $sftp->shouldReceive('disconnect');

        $this->mockSftp($sftp);

        $response = $this->actingAs($this->user)
            ->deleteJson("/projects/{$this->project->id}/sites/{$this->site->id}/files", [
                'path' => '/home/deploy/example.com/current/temp.txt',
            ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);
    }

    public function test_delete_rejects_site_root(): void
    {
        $response = $this->actingAs($this->user)
            ->deleteJson("/projects/{$this->project->id}/sites/{$this->site->id}/files", [
                'path' => '/home/deploy/example.com',
            ]);

        $response->assertForbidden();
    }

    public function test_create_directory(): void
    {
        $sftp = Mockery::mock(SFTP::class);
        $sftp->shouldReceive('mkdir')
            ->with('/home/deploy/example.com/current/new-folder')
            ->andReturn(true);
        $sftp->shouldReceive('disconnect');

        $this->mockSftp($sftp);

        $response = $this->actingAs($this->user)
            ->postJson("/projects/{$this->project->id}/sites/{$this->site->id}/files/directory", [
                'path' => '/home/deploy/example.com/current',
                'name' => 'new-folder',
            ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);
    }

    public function test_rename_file(): void
    {
        $sftp = Mockery::mock(SFTP::class);
        $sftp->shouldReceive('rename')
            ->with('/home/deploy/example.com/current/old.txt', '/home/deploy/example.com/current/new.txt')
            ->andReturn(true);
        $sftp->shouldReceive('disconnect');

        $this->mockSftp($sftp);

        $response = $this->actingAs($this->user)
            ->putJson("/projects/{$this->project->id}/sites/{$this->site->id}/files/rename", [
                'old_path' => '/home/deploy/example.com/current/old.txt',
                'new_name' => 'new.txt',
            ]);

        $response->assertOk();
        $response->assertJson(['success' => true]);
    }

    public function test_connection_failure_returns_502(): void
    {
        $this->mockSftp(null);

        $response = $this->actingAs($this->user)
            ->getJson("/projects/{$this->project->id}/sites/{$this->site->id}/files?path=/home/deploy/example.com/current");

        $response->assertStatus(502);
        $response->assertJson(['error' => 'Could not connect to server.']);
    }

    public function test_unauthenticated_user_cannot_access_files(): void
    {
        $response = $this->getJson("/projects/{$this->project->id}/sites/{$this->site->id}/files?path=/home/deploy/example.com/current");

        $response->assertUnauthorized();
    }
}
