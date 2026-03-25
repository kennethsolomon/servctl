<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('databases', function (Blueprint $table): void {
            $table->string('backup_frequency')->default('none')->after('status');
            $table->unsignedInteger('backup_retention_days')->default(7)->after('backup_frequency');
            $table->timestamp('last_backup_at')->nullable()->after('backup_retention_days');
        });
    }

    public function down(): void
    {
        Schema::table('databases', function (Blueprint $table): void {
            $table->dropColumn(['backup_frequency', 'backup_retention_days', 'last_backup_at']);
        });
    }
};
