<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Steam and CS2 status: last probe per component, outage incidents, and encrypted app settings (the Steam Web API key). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_status', function (Blueprint $t) {
            $t->string('key', 40)->primary();
            $t->string('state', 16)->default('ok');                 // confirmed: ok | degraded | down
            $t->string('probe', 16)->default('ok');                 // last raw probe result
            $t->string('detail', 300)->nullable();
            $t->unsignedSmallInteger('bad_streak')->default(0);
            $t->unsignedSmallInteger('good_streak')->default(0);
            $t->timestampTz('since')->nullable();
            $t->timestampTz('checked_at')->nullable();
        });
        Schema::create('service_incidents', function (Blueprint $t) {
            $t->id();
            $t->timestampTz('started_at');
            $t->timestampTz('ended_at')->nullable();
            $t->json('components');                                 // keys affected over the incident
            $t->timestampTz('notified_at')->nullable();
        });
        Schema::create('app_settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->text('value');                                      // encrypted by the app
            $t->timestampTz('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
        Schema::dropIfExists('service_incidents');
        Schema::dropIfExists('service_status');
    }
};
