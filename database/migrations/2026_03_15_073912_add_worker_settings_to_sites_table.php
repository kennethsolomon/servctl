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
            $table->integer('worker_timeout')->nullable()->default(90);
            $table->integer('worker_sleep')->nullable()->default(3);
            $table->string('worker_command')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn(['worker_timeout', 'worker_sleep', 'worker_command']);
        });
    }
};
