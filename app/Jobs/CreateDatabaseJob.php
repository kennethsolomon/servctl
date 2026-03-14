<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\CreateDatabase;
use App\Actions\CreateDatabaseUser;
use App\Models\Database;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

final class CreateDatabaseJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public Database $database,
    ) {}

    public function handle(CreateDatabase $createDatabase, CreateDatabaseUser $createDatabaseUser): void
    {
        $createDatabase->handle($this->database);

        if ($this->database->status !== 'active') {
            return;
        }

        // Auto-create a default database user if none exists
        if ($this->database->databaseUsers()->count() === 0) {
            $baseName = Str::substr((string) preg_replace('/[^a-zA-Z0-9_]/', '', $this->database->name), 0, 27);
            $username = $baseName.'_user';
            $password = Str::random(32);

            $createDatabaseUser->handle($this->database, $username, $password);
        }
    }
}
