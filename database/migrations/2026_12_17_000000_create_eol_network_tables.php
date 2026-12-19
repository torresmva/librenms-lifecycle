<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per distinct (os, hardware) pair seen in the devices table.
        // This is the de-duplication unit: 1500 devices of one model = one row = one query.
        Schema::create('eol_network_models', function (Blueprint $table) {
            $table->id();
            $table->string('os', 64);
            $table->string('hardware', 255);
            $table->string('chassis_model', 191)->nullable(); // ENTITY-MIB part number most of its devices report
            $table->string('query', 255)->nullable();         // what was actually sent to /match
            $table->boolean('matched')->default(false);
            $table->string('confidence', 16)->default('none');
            $table->string('vendor_slug', 64)->nullable();
            $table->string('product_id', 191)->nullable();
            $table->string('error_code', 64)->nullable();
            // admin override for every device with this (os, hardware)
            //   pin:    use override_vendor_slug/override_product_id instead of the automatic match
            //   ignore: not tracked (VMs, generic x86, things with no lifecycle)
            $table->string('override_mode', 8)->nullable();
            $table->string('override_vendor_slug', 64)->nullable();
            $table->string('override_product_id', 191)->nullable();
            $table->string('override_error', 255)->nullable();
            $table->string('override_by', 64)->nullable();
            $table->timestamp('override_at')->nullable();
            $table->timestamp('matched_at')->nullable();   // last time this row was sent to /match
            $table->timestamps();
            $table->unique(['os', 'hardware']);
            $table->index(['vendor_slug', 'product_id']);
        });

        // One row per matched eol.network product, shared by every model row that matched it.
        Schema::create('eol_network_products', function (Blueprint $table) {
            $table->id();
            $table->string('vendor_slug', 64);
            $table->string('product_id', 191);
            $table->string('product_name')->nullable();
            $table->date('end_of_sale_date')->nullable();
            $table->date('end_of_sw_maintenance_date')->nullable();
            $table->date('end_of_vuln_security_support_date')->nullable();
            $table->date('last_date_of_support')->nullable();
            $table->string('url')->nullable();
            $table->boolean('kev_exposed')->default(false);
            $table->unsignedInteger('kev_count')->default(0);
            $table->json('kev_cve_ids')->nullable();
            $table->timestamp('kev_checked_at')->nullable();
            $table->timestamps();
            $table->unique(['vendor_slug', 'product_id']);
        });

        Schema::create('eol_network_runs', function (Blueprint $table) {
            $table->id();
            $table->string('trigger', 16);         // schedule | manual | cli
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->string('status', 16)->default('running'); // running | ok | partial | failed
            $table->unsignedInteger('models_total')->default(0);
            $table->unsignedInteger('models_queried')->default(0);
            $table->unsignedInteger('models_matched')->default(0);
            $table->unsignedInteger('kev_refreshed')->default(0);
            $table->unsignedInteger('api_calls')->default(0);
            $table->unsignedInteger('api_items')->default(0);
            $table->text('message')->nullable();
            $table->index('started_at');
        });

        // Operator lifecycle decisions (admins can switch the feature off in settings).
        // A plan is for a LibreNMS model (every device with that os + hardware) or a
        // single device; a device plan wins over its model's plan.
        Schema::create('eol_network_plans', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('model_id')->nullable()->unique();
            $table->unsignedInteger('device_id')->nullable()->unique();
            $table->string('decision', 16)->default('undecided'); // replace | extend | retire | undecided
            $table->string('successor', 191)->nullable();          // the operator's choice, free text
            $table->date('target_date')->nullable();
            $table->string('owner', 128)->nullable();
            $table->text('notes')->nullable();
            $table->string('updated_by', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eol_network_plans');
        Schema::dropIfExists('eol_network_runs');
        Schema::dropIfExists('eol_network_products');
        Schema::dropIfExists('eol_network_models');
    }
};
