<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Database;
use App\Models\Project;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class DatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_can_create_a_database_with_valid_data(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.databases.store', $project), [
            'server_id' => $server->id,
            'name' => 'myapp_production',
            'type' => 'mysql',
        ]);

        $response->assertRedirect(route('projects.show', $project));

        $this->assertDatabaseHas('databases', [
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'name' => 'myapp_production',
            'type' => 'mysql',
            'status' => 'pending',
        ]);
    }

    public function test_it_validates_database_creation_name_required(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.databases.store', $project), [
            'server_id' => $server->id,
            'type' => 'mysql',
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_it_validates_database_creation_server_id_must_exist(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.databases.store', $project), [
            'server_id' => 99999,
            'name' => 'test_db',
            'type' => 'mysql',
        ]);

        $response->assertSessionHasErrors('server_id');
    }

    public function test_it_validates_database_creation_type_must_be_valid(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.databases.store', $project), [
            'server_id' => $server->id,
            'name' => 'test_db',
            'type' => 'mongodb',
        ]);

        $response->assertSessionHasErrors('type');
    }

    public function test_it_can_view_database_detail_page(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->get(route('projects.databases.show', [$project, $database]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/databases/show')
            ->has('database')
            ->where('database.id', $database->id)
        );
    }

    public function test_it_can_delete_a_database(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->delete(route('projects.databases.destroy', [$project, $database]));

        $response->assertRedirect(route('projects.show', $project));
        $this->assertDatabaseMissing('databases', ['id' => $database->id]);
    }
}
