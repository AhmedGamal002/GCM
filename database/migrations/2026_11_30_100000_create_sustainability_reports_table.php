<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Part 8.5 — a sustainability report asked for by a user and produced in the background (a detailed report holds
 * every trip's documents: thousands of pages). One row per request: its frozen parameters, its progress and, once
 * ready, the file on the private disk (removed after `reports.keep_days`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sustainability_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);                 // detailed | summary
            $table->json('params');                     // the frozen filters (SustainabilityReportContent::freeze)
            $table->json('documents')->nullable();      // the trip documents under each letter (detailed)
            $table->string('status', 16)->default('queued'); // queued | running | assembling | ready | failed | expired
            $table->string('title')->nullable();
            $table->string('scope')->nullable();
            $table->string('period_label')->nullable();
            $table->unsignedInteger('trips_total')->default(0);
            $table->unsignedInteger('trips_done')->default(0);
            $table->unsignedInteger('pages')->nullable();
            $table->string('file_path')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'user_id', 'created_at']);
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sustainability_reports');
    }
};
