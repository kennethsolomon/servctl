<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_domains', function (Blueprint $table) {
            $table->string('mail_mode')->default('none')->after('dkim_key');
            $table->text('dkim_private_key_encrypted')->nullable()->after('mail_mode');
            $table->boolean('mail_server_provisioned')->default(false)->after('dkim_private_key_encrypted');
            $table->boolean('webmail_enabled')->default(false)->after('mail_server_provisioned');
            $table->boolean('spam_filtering_enabled')->default(false)->after('webmail_enabled');
            $table->text('provisioning_log')->nullable()->after('spam_filtering_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('mail_domains', function (Blueprint $table) {
            $table->dropColumn([
                'mail_mode',
                'dkim_private_key_encrypted',
                'mail_server_provisioned',
                'webmail_enabled',
                'spam_filtering_enabled',
                'provisioning_log',
            ]);
        });
    }
};
