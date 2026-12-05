<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Stored as text so leading zeros are kept (e.g. "02400789").
            // Nullable because teachers and admins have no Apogée number.
            $table->string('apogee', 20)->nullable()->unique()->after('email');
            $table->unsignedSmallInteger('birth_year')->nullable()->after('apogee');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['apogee']);
            $table->dropColumn(['apogee', 'birth_year']);
        });
    }
};