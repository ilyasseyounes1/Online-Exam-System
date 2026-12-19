<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attempts', function (Blueprint $table) {
            $table->decimal('score', 10, 2)->nullable()->after('submitted_at');
            $table->decimal('max_score', 10, 2)->nullable()->after('score');
        });
    }

    public function down(): void
    {
        Schema::table('attempts', function (Blueprint $table) {
            $table->dropColumn(['score', 'max_score']);
        });
    }
};
