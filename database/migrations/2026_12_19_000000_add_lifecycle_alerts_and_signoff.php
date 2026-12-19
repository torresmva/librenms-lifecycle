<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per device with a confirmed lifecycle match, kept current by the plugin, for
        // LibreNMS alert rules (custom SQL joins it on device_id). Unmatched devices have no row.
        Schema::create('eol_network_device_lifecycle', function (Blueprint $table) {
            $table->unsignedInteger('device_id')->primary();
            $table->string('status', 16);                     // past_support | support_ending | past_sale | current
            $table->string('vendor_slug', 64)->nullable();
            $table->string('product_id', 191)->nullable();
            $table->date('end_of_sale_date')->nullable();
            $table->date('end_of_support_date')->nullable();
            $table->unsignedInteger('kev_count')->default(0);
            $table->string('plan_decision', 16)->nullable(); // null = no plan
            $table->date('plan_target_date')->nullable();
            $table->timestamp('refreshed_at')->nullable();
            $table->index('end_of_support_date');
        });

        // sign-off for audits: who approved the plan and when, compensating controls, last review
        Schema::table('eol_network_plans', function (Blueprint $table) {
            $table->string('approved_by', 128)->nullable();
            $table->date('approved_at')->nullable();
            $table->string('compensating_control', 255)->nullable();
            $table->timestamp('reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('eol_network_plans', function (Blueprint $table) {
            $table->dropColumn(['approved_by', 'approved_at', 'compensating_control', 'reviewed_at']);
        });
        Schema::dropIfExists('eol_network_device_lifecycle');
    }
};
