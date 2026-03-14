<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Database;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class DatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_can_list_databases_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);

        // Another user's database
        Database::factory()->create();

        $response = $this->actingAs($user)->get(route('databases.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('databases/index')
            ->has('databases', 1)
            ->where('databases.0.id', $database->id)
        );
    }

    public function test_it_can_create_a_database_with_valid_data(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('databases.store'), [
            'server_id' => $server->id,
            'name' => 'myapp_production',
            'type' => 'mysql',
        ]);

        $response->assertRedirect(route('databases.index'));

        $this->assertDatabaseHas('databases', [
            'user_id' => $user->id,
            'server_id' => $server->id,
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

        $response = $this->actingAs($user)->post(route('databases.store'), [
            'server_id' => $server->id,
            'type' => 'mysql',
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_it_validates_database_creation_server_id_must_exist(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('databases.store'), [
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

        $response = $this->actingAs($user)->post(route('databases.store'), [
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
        $database = Database::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);

        $response = $this->actingAs($user)->get(route('databases.show', $database));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('databases/show')
            ->has('database')
            ->where('database.id', $database->id)
        );
    }

    public function test_it_can_delete_a_database(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);

        $response = $this->actingAs($user)->delete(route('databases.destroy', $database));

        $response->assertRedirect(route('databases.index'));
        $this->assertDatabaseMissing('databases', ['id' => $database->id]);
    }
}
