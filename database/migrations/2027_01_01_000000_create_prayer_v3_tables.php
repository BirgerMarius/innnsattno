<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('prayer_v3_months', function (Blueprint $table) {
            $table->id();
            $table->string('prison', 64);
            $table->string('location_code', 16);
            $table->string('method', 8);
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('last_changed_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->string('last_error')->nullable();
            $table->string('source')->default('IRN v3');
            $table->timestamps();
            $table->unique(['prison', 'location_code', 'method', 'year', 'month'], 'prayer_v3_month_identity');
        });
        Schema::create('prayer_v3_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('month_id')->constrained('prayer_v3_months');
            $table->string('location_code', 16);
            $table->string('method', 8);
            $table->date('date');
            foreach (['fajr', 'duhr', 'asr', 'maghrib', 'isha'] as $field) $table->string($field, 5);
            $table->unique(['location_code', 'method', 'date'], 'prayer_v3_day_identity');
        });
        Schema::create('prayer_v3_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('month_id')->constrained('prayer_v3_months');
            $table->date('date');
            $table->string('field', 16);
            $table->string('old_value', 5);
            $table->string('new_value', 5);
            $table->timestamp('detected_at');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('prayer_v3_corrections');
        Schema::dropIfExists('prayer_v3_days');
        Schema::dropIfExists('prayer_v3_months');
    }
};
