<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->text('deploy_script')->nullable()->after('webhook_secret');
            $table->json('linked_dirs')->nullable()->after('deploy_script');
            $table->json('linked_files')->nullable()->after('linked_dirs');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['deploy_script', 'linked_dirs', 'linked_files']);
        });
    }
};
