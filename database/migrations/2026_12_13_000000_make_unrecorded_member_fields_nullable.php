<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The fund's older ledgers do not record these details for every member.
 * Leaving them NULL keeps "not recorded" distinct from a real value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('father_name')->nullable()->change();
            $table->string('mother_name')->nullable()->change();
            $table->string('spouse_name')->nullable()->change();
            $table->date('date_of_birth')->nullable()->change();
            $table->string('mobile')->nullable()->change();
            $table->text('present_address')->nullable()->change();
            $table->text('permanent_address')->nullable()->change();
            $table->unsignedBigInteger('religion_id')->nullable()->change();
            $table->unsignedBigInteger('designation_id')->nullable()->change();
            $table->date('date_of_join_in_ibbl')->nullable()->change();
            $table->unsignedBigInteger('branch_id')->nullable()->change();
            $table->string('employees_id')->nullable()->change();
            $table->date('account_opening_date')->nullable()->change();
        });
    }

    /**
     * Not reversed: restoring NOT NULL would fail, or force invented values,
     * once members with unrecorded details exist.
     */
    public function down(): void
    {
        //
    }
};
