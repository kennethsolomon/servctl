<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('waitlists', function (Blueprint $table) {
            $table->string('invite_token', 32)->nullable()->unique()->after('referral_token');
            $table->timestamp('redeemed_at')->nullable()->after('invited_at');
        });
    }

    public function down(): void
    {
        Schema::table('waitlists', function (Blueprint $table) {
            $table->dropColumn(['invite_token', 'redeemed_at']);
        });
    }
};
