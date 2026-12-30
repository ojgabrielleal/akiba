<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_schedules', function (Blueprint $table) {
            $table->string('recurrence_type', 20)->default('date')->after('action');
            $table->unsignedTinyInteger('day_of_week')->nullable()->after('recurrence_type');
            $table->time('start_time')->nullable()->after('day_of_week');
            $table->time('end_time')->nullable()->after('start_time');
            $table->dateTime('scheduled_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('program_schedules', function (Blueprint $table) {
            $table->dropColumn(['recurrence_type', 'day_of_week', 'start_time', 'end_time']);
            $table->dateTime('scheduled_at')->nullable(false)->change();
        });
    }
};
