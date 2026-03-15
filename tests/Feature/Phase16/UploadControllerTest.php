<?php

declare(strict_types=1);

namespace Tests\Feature\Phase16;

use App\Actions\ScanProject;
use App\DTOs\DeploymentPlan;
use App\Models\Project;
use App\Models\Server;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

final class UploadControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_can_view_upload_page(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('projects.sites.upload', $project));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('sites/new/upload')
        );
    }

    public function test_it_requires_auth_to_upload(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->get(route('projects.sites.upload', $project));

        $response->assertRedirect(route('login'));
    }

    public function test_it_rejects_non_zip_files(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $txtFile = UploadedFile::fake()->create('app.txt', 100, 'text/plain');

        $response = $this->actingAs($user)->post(route('projects.sites.upload.scan', $project), [
            'server_id' => $server->id,
            'file' => $txtFile,
        ]);

        $response->assertSessionHasErrors('file');
    }

    public function test_it_rejects_zip_over_500mb(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $bigFile = UploadedFile::fake()->create('big.zip', 600 * 1024, 'application/zip');

        $response = $this->actingAs($user)->post(route('projects.sites.upload.scan', $project), [
            'server_id' => $server->id,
            'file' => $bigFile,
        ]);

        $response->assertSessionHasErrors('file');
    }

    public function test_it_requires_server_id_to_upload(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $zipFile = UploadedFile::fake()->create('app.zip', 100, 'application/zip');

        $response = $this->actingAs($user)->post(route('projects.sites.upload.scan', $project), [
            'file' => $zipFile,
        ]);

        $response->assertSessionHasErrors('server_id');
    }

    public function test_it_rejects_another_users_server_id(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(now());

        $user = User::factory()->create();
        $other = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $other->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $zipFile = UploadedFile::fake()->create('app.zip', 100, 'application/zip');

        $response = $this->actingAs($user)->post(route('projects.sites.upload.scan', $project), [
            'server_id' => $server->id,
            'file' => $zipFile,
        ]);

        $response->assertSessionHasErrors('server_id');
    }

    public function test_it_rejects_zip_with_path_traversal_entries(): void
    {
        Carbon::setTestNow(now());

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $tmpZip = tempnam(sys_get_temp_dir(), 'test_zip_').'.zip';
        $zip = new ZipArchive;
        $zip->open($tmpZip, ZipArchive::CREATE);
        $zip->addFromString('../../../etc/cron.d/evil', 'malicious content');
        $zip->close();

        $maliciousZip = new UploadedFile($tmpZip, 'malicious.zip', 'application/zip', null, true);

        $response = $this->actingAs($user)->post(route('projects.sites.upload.scan', $project), [
            'server_id' => $server->id,
            'file' => $maliciousZip,
        ]);

        $response->assertStatus(422);

        @unlink($tmpZip);
    }

    public function test_it_can_upload_zip_and_returns_deployment_plan(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $zipFile = UploadedFile::fake()->create('app.zip', 100, 'application/zip');

        $fakePlan = new DeploymentPlan(
            framework: 'Laravel',
            siteType: 'laravel',
            runtimeRequirements: [],
            extensionRequirements: [],
            serviceRequirements: [],
            environmentVariables: [],
            actionItems: [],
            warnings: [],
            buildCommands: ['composer install --no-dev --optimize-autoloader'],
        );

        $this->mock(ScanProject::class)
            ->shouldReceive('execute')
            ->once()
            ->andReturn($fakePlan);

        $response = $this->actingAs($user)->post(route('projects.sites.upload.scan', $project), [
            'server_id' => $server->id,
            'file' => $zipFile,
        ]);

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('sites/new/plan')
            ->has('plan')
            ->where('plan.framework', 'Laravel')
        );
    }
}
