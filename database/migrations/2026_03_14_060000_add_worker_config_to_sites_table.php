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
            $table->boolean('worker_enabled')->default(false);
            $table->string('worker_connection')->default('redis');
            $table->string('worker_queue')->default('default');
            $table->integer('worker_tries')->default(3);
            $table->boolean('scheduler_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn([
                'worker_enabled',
                'worker_connection',
                'worker_queue',
                'worker_tries',
                'scheduler_enabled',
            ]);
        });
    }
};
