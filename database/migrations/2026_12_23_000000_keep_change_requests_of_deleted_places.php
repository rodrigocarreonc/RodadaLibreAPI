<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('change_requests', function (Blueprint $table) {
            $table->dropForeign(['place_id']);
            // Keeps the request in its author's contributions when the place is deleted
            $table->foreign('place_id')->references('id')->on('places')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('change_requests', function (Blueprint $table) {
            $table->dropForeign(['place_id']);
            $table->foreign('place_id')->references('id')->on('places')->cascadeOnDelete();
        });
    }
};
