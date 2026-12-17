<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PH03 row 15: GCM's signature on a trip is the CHOSEN representative's, not always the one of whoever completed it —
 * `gcm_signer_id` is whose signature and stamp the trip carries (the documents print that person's name and phone),
 * `completed_by` keeps meaning who really completed it.
 *
 * Until now the two were always the same person, so every trip already signed gets its completer: its documents keep
 * printing exactly what they print today.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('trips', 'gcm_signer_id')) {
            Schema::table('trips', function (Blueprint $table) {
                $table->foreignId('gcm_signer_id')->nullable()->after('gcm_stamp_path')->constrained('users')->nullOnDelete();
            });
        }

        DB::table('trips')
            ->whereNull('gcm_signer_id')
            ->whereNotNull('completed_by')
            ->whereNotNull('gcm_signature_path')
            ->update(['gcm_signer_id' => DB::raw('completed_by')]);
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table) {
            $table->dropConstrainedForeignId('gcm_signer_id');
        });
    }
};
