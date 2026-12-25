<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->boolean('require_document')->default(true);
        });
        Schema::table('settings', function (Blueprint $table) {
            $table->string('checkout_document_assets', 10)->default('new');
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->integer('replaced_by_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('require_document');
        });
        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn('checkout_document_assets');
        });
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['replaced_by_id']);
            $table->dropColumn('replaced_by_id');
        });
    }
};
