<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('maintenances', function (Blueprint $table) {
            $table->string('sent_via', 100)->nullable();
            $table->dateTime('sent_at')->nullable();
        });
        Schema::table('settings', function (Blueprint $table) {
            $table->text('maintenance_sent_via_options')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('maintenances', function (Blueprint $table) {
            $table->dropColumn(['sent_via', 'sent_at']);
        });
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn('maintenance_sent_via_options');
        });
    }
};
