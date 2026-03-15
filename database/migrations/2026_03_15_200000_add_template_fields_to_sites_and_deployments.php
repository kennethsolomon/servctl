<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table): void {
            $table->string('source_type')->nullable()->after('branch');
            $table->string('template_slug')->nullable()->after('source_type');
        });

        Schema::table('deployments', function (Blueprint $table): void {
            $table->json('diagnostics')->nullable()->after('log');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table): void {
            $table->dropColumn(['source_type', 'template_slug']);
        });

        Schema::table('deployments', function (Blueprint $table): void {
            $table->dropColumn('diagnostics');
        });
    }
};
