<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The tenant's own outgoing mailbox (SMTP), set by the system admin on the General Settings page. One row per tenant;
 * no row, or `enabled` off, means the server's .env mail settings. `password` holds encrypted text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_mail_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->string('host')->nullable();
            $table->unsignedSmallInteger('port')->nullable();
            $table->string('encryption', 20)->nullable();
            $table->string('username')->nullable();
            $table->text('password')->nullable();
            $table->string('from_address')->nullable();
            $table->string('from_name')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();

            // The last "send test e-mail". last_test_key says which settings it tested (a keyed hash), so the page can
            // tell an old result from one that is about the settings saved now.
            $table->timestamp('last_test_at')->nullable();
            $table->boolean('last_test_ok')->nullable();
            $table->string('last_test_code', 40)->nullable();
            $table->string('last_test_to')->nullable();
            $table->string('last_test_key', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_mail_settings');
    }
};
