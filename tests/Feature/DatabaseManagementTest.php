<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\ImportDatabase;
use App\Models\Database;
use App\Models\Project;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class DatabaseManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $project;

    private Server $server;

    private Database $database;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->project = Project::factory()->create(['user_id' => $this->user->id]);
        $this->server = Server::factory()->create(['user_id' => $this->user->id]);
        $this->database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'project_id' => $this->project->id,
            'name' => 'test_db',
            'type' => 'mysql',
            'status' => 'active',
        ]);
    }

    /** @param array<string, string> $extra */
    private function route(string $action, array $extra = []): string
    {
        $base = "/projects/{$this->project->id}/databases/{$this->database->id}";

        return match ($action) {
            'import' => "$base/import",
            'drop' => "$base/drop",
            'query' => "$base/query",
            'tables' => "$base/tables",
            'drop-table' => "$base/tables/{$extra['table']}",
            'table-structure' => "$base/tables/{$extra['table']}/structure",
            default => $base,
        };
    }

    private function mockSshService(?SSH2 $ssh): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $mock);
    }

    // ── Import SQL ──────────────────────────────────────────────

    public function test_import_dispatches_job_with_sql_file(): void
    {
        Bus::fake([ImportDatabase::class]);

        $file = UploadedFile::fake()->create('dump.sql', 1024, 'application/sql');

        $response = $this->actingAs($this->user)->post($this->route('import'), [
            'file' => $file,
        ]);

        $response->assertRedirect();
        Bus::assertDispatched(ImportDatabase::class);
    }

    public function test_import_dispatches_job_with_gzipped_sql_file(): void
    {
        Bus::fake([ImportDatabase::class]);

        $file = UploadedFile::fake()->create('dump.sql.gz', 2048, 'application/gzip');

        $response = $this->actingAs($this->user)->post($this->route('import'), [
            'file' => $file,
        ]);

        $response->assertRedirect();
        Bus::assertDispatched(ImportDatabase::class);
    }

    public function test_import_rejects_non_sql_file(): void
    {
        $file = UploadedFile::fake()->create('image.png', 100, 'image/png');

        $response = $this->actingAs($this->user)->post($this->route('import'), [
            'file' => $file,
        ]);

        $response->assertSessionHasErrors('file');
    }

    public function test_import_rejects_oversized_file(): void
    {
        $file = UploadedFile::fake()->create('huge.sql', 200000, 'application/sql');

        $response = $this->actingAs($this->user)->post($this->route('import'), [
            'file' => $file,
        ]);

        $response->assertSessionHasErrors('file');
    }

    public function test_import_requires_file(): void
    {
        $response = $this->actingAs($this->user)->post($this->route('import'), []);

        $response->assertSessionHasErrors('file');
    }

    public function test_import_requires_authentication(): void
    {
        $response = $this->post($this->route('import'), []);

        $response->assertRedirect('/login');
    }

    public function test_import_forbids_non_owner(): void
    {
        $otherUser = User::factory()->create();
        $file = UploadedFile::fake()->create('dump.sql', 100, 'application/sql');

        $response = $this->actingAs($otherUser)->post($this->route('import'), [
            'file' => $file,
        ]);

        $response->assertForbidden();
    }

    // ── Drop Database ───────────────────────────────────────────

    public function test_drop_succeeds_for_mysql(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/DROP DATABASE.*`test_db`.*CREATE DATABASE.*utf8mb4/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $response = $this->actingAs($this->user)->post($this->route('drop'));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message');
    }

    public function test_drop_succeeds_for_postgresql(): void
    {
        $this->database->update(['type' => 'postgresql']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/DROP SCHEMA.*CREATE SCHEMA/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $response = $this->actingAs($this->user)->post($this->route('drop'));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message');
    }

    public function test_drop_requires_authentication(): void
    {
        $response = $this->post($this->route('drop'));

        $response->assertRedirect('/login');
    }

    public function test_drop_forbids_non_owner(): void
    {
        $otherUser = User::factory()->create();

        $response = $this->actingAs($otherUser)->post($this->route('drop'));

        $response->assertForbidden();
    }

    // ── Run Query ───────────────────────────────────────────────

    public function test_query_returns_select_results_for_mysql(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/mysql.*-B --column-names/'))
            ->once()
            ->andReturn("id\tname\n1\tJohn\n2\tJane\n");
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $response = $this->actingAs($this->user)->postJson($this->route('query'), [
            'query' => 'SELECT * FROM users',
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['columns', 'rows', 'row_count', 'truncated']);
        $response->assertJsonFragment(['columns' => ['id', 'name']]);
    }

    public function test_query_returns_select_results_for_postgresql(): void
    {
        $this->database->update(['type' => 'postgresql']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/sudo -u postgres psql/'))
            ->once()
            ->andReturn("id\tname\n1\tJohn\n2\tJane\n");
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $response = $this->actingAs($this->user)->postJson($this->route('query'), [
            'query' => 'SELECT * FROM users',
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['columns', 'rows', 'row_count', 'truncated']);
    }

    public function test_query_handles_non_select_result(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->andReturn('Query OK, 3 rows affected');
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $response = $this->actingAs($this->user)->postJson($this->route('query'), [
            'query' => "UPDATE users SET name = 'test'",
        ]);

        $response->assertOk();
        $response->assertJsonStructure(['message']);
    }

    public function test_query_handles_ssh_error(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->andReturn("ERROR 1064 (42000): You have an error in your SQL syntax");
        $mockSsh->shouldReceive('getExitStatus')->once()->andReturn(1);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $response = $this->actingAs($this->user)->postJson($this->route('query'), [
            'query' => 'INVALID SQL',
        ]);

        $response->assertUnprocessable();
        $response->assertJsonStructure(['error']);
    }

    public function test_query_validates_required(): void
    {
        $response = $this->actingAs($this->user)->postJson($this->route('query'), []);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('query');
    }

    public function test_query_validates_max_length(): void
    {
        $response = $this->actingAs($this->user)->postJson($this->route('query'), [
            'query' => str_repeat('A', 10001),
        ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('query');
    }

    public function test_query_requires_authentication(): void
    {
        $response = $this->postJson($this->route('query'), [
            'query' => 'SELECT 1',
        ]);

        $response->assertUnauthorized();
    }

    public function test_query_forbids_non_owner(): void
    {
        $otherUser = User::factory()->create();

        $response = $this->actingAs($otherUser)->postJson($this->route('query'), [
            'query' => 'SELECT 1',
        ]);

        $response->assertForbidden();
    }

    // ── Tables ──────────────────────────────────────────────────

    public function test_tables_returns_table_list_for_mysql(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/SHOW TABLE STATUS/'))
            ->once()
            ->andReturn("Name\tEngine\tRows\tData_length\nusers\tInnoDB\t100\t16384\nposts\tInnoDB\t500\t65536\n");
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $response = $this->actingAs($this->user)->getJson($this->route('tables'));

        $response->assertOk();
        $response->assertJsonStructure([['name', 'rows', 'engine', 'size']]);
    }

    public function test_tables_returns_table_list_for_postgresql(): void
    {
        $this->database->update(['type' => 'postgresql']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/pg_stat_user_tables/'))
            ->once()
            ->andReturn("name|rows\nusers|100\nposts|500\n(2 rows)\n");
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $response = $this->actingAs($this->user)->getJson($this->route('tables'));

        $response->assertOk();
        $response->assertJsonStructure([['name', 'rows']]);
    }

    public function test_tables_requires_authentication(): void
    {
        $response = $this->getJson($this->route('tables'));

        $response->assertUnauthorized();
    }

    public function test_tables_forbids_non_owner(): void
    {
        $otherUser = User::factory()->create();

        $response = $this->actingAs($otherUser)->getJson($this->route('tables'));

        $response->assertForbidden();
    }

    // ── Table Structure ─────────────────────────────────────────

    public function test_table_structure_returns_columns_for_mysql(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/DESCRIBE/'))
            ->once()
            ->andReturn("Field\tType\tNull\tKey\tDefault\tExtra\nid\tbigint unsigned\tNO\tPRI\tNULL\tauto_increment\nname\tvarchar(255)\tNO\t\tNULL\t\n");
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $response = $this->actingAs($this->user)->getJson(
            $this->route('table-structure', ['table' => 'users'])
        );

        $response->assertOk();
        $response->assertJsonStructure([['column', 'type', 'nullable', 'key', 'default', 'extra']]);
    }

    public function test_table_structure_returns_columns_for_postgresql(): void
    {
        $this->database->update(['type' => 'postgresql']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/information_schema\.columns/'))
            ->once()
            ->andReturn("column_name|data_type|is_nullable|column_default\nid|bigint|NO|nextval('users_id_seq')\nname|character varying|NO|\n(2 rows)\n");
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $response = $this->actingAs($this->user)->getJson(
            $this->route('table-structure', ['table' => 'users'])
        );

        $response->assertOk();
        $response->assertJsonStructure([['column', 'type', 'nullable', 'default']]);
    }

    public function test_table_structure_validates_table_name(): void
    {
        $response = $this->actingAs($this->user)->getJson(
            $this->route('table-structure', ['table' => 'invalid-table!'])
        );

        $response->assertUnprocessable();
    }

    public function test_table_structure_requires_authentication(): void
    {
        $response = $this->getJson(
            $this->route('table-structure', ['table' => 'users'])
        );

        $response->assertUnauthorized();
    }

    public function test_table_structure_forbids_non_owner(): void
    {
        $otherUser = User::factory()->create();

        $response = $this->actingAs($otherUser)->getJson(
            $this->route('table-structure', ['table' => 'users'])
        );

        $response->assertForbidden();
    }

    // ── Drop Table ──────────────────────────────────────────────

    public function test_drop_table_succeeds_for_mysql(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/DROP TABLE IF EXISTS `users`/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $response = $this->actingAs($this->user)->deleteJson(
            $this->route('drop-table', ['table' => 'users'])
        );

        $response->assertOk();
        $response->assertJsonFragment(['message' => "Table 'users' dropped."]);
    }

    public function test_drop_table_succeeds_for_postgresql(): void
    {
        $this->database->update(['type' => 'postgresql']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/DROP TABLE IF EXISTS.*users.*CASCADE/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $response = $this->actingAs($this->user)->deleteJson(
            $this->route('drop-table', ['table' => 'users'])
        );

        $response->assertOk();
    }

    public function test_drop_table_validates_table_name(): void
    {
        $response = $this->actingAs($this->user)->deleteJson(
            $this->route('drop-table', ['table' => 'invalid-name!'])
        );

        $response->assertUnprocessable();
    }

    public function test_drop_table_requires_authentication(): void
    {
        $response = $this->deleteJson(
            $this->route('drop-table', ['table' => 'users'])
        );

        $response->assertUnauthorized();
    }

    public function test_drop_table_forbids_non_owner(): void
    {
        $otherUser = User::factory()->create();

        $response = $this->actingAs($otherUser)->deleteJson(
            $this->route('drop-table', ['table' => 'users'])
        );

        $response->assertForbidden();
    }
}
