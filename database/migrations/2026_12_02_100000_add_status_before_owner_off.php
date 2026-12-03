<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client notes PH02, rows 10 and 15: deactivating a client company turns off its users and projects, and deactivating
 * a contractor turns off its users, drivers, vehicles and assets. This column holds the status each of them had before
 * that, so reactivating the owner brings back exactly those, as they were. NULL = not turned off by its owner.
 *
 * Nothing is backfilled: what belongs to an owner that is already off today keeps its own status.
 */
return new class extends Migration
{
    private const TABLES = [
        'users' => 'status',
        'projects' => 'operational_status',
        'vehicles' => 'operational_status',
        'assets' => 'operational_status',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name => $after) {
            Schema::table($name, function (Blueprint $table) use ($after) {
                $table->string('status_before_owner_off', 20)->nullable()->after($after);
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('status_before_owner_off');
            });
        }
    }
};
