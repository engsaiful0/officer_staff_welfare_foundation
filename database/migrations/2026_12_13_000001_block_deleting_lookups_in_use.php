<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Zones, investment types and relations cannot be deleted while something uses them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->foreign('zone_id')->references('id')->on('zones')->restrictOnDelete();
        });

        Schema::table('investments', function (Blueprint $table) {
            $table->foreign('investment_type_id')->references('id')->on('investment_types')->restrictOnDelete();
        });

        // Was "set null", which silently blanked the nominee relation on members
        Schema::table('members', function (Blueprint $table) {
            $table->dropForeign(['nominee_relation_id']);
        });
        Schema::table('members', function (Blueprint $table) {
            $table->foreign('nominee_relation_id')->references('id')->on('relations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('branches', fn (Blueprint $table) => $table->dropForeign(['zone_id']));
        Schema::table('investments', fn (Blueprint $table) => $table->dropForeign(['investment_type_id']));
        Schema::table('members', fn (Blueprint $table) => $table->dropForeign(['nominee_relation_id']));
        Schema::table('members', function (Blueprint $table) {
            $table->foreign('nominee_relation_id')->references('id')->on('relations')->nullOnDelete();
        });
    }
};
