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
        if (Schema::hasTable('attempt_response') && ! Schema::hasColumn('attempt_response', 'sequence_no')) {
            Schema::table('attempt_response', function (Blueprint $table): void {
                $table->integer('sequence_no')->nullable()->after('question_id');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('attempt_response') && Schema::hasColumn('attempt_response', 'sequence_no')) {
            Schema::table('attempt_response', function (Blueprint $table): void {
                $table->dropColumn('sequence_no');
            });
        }
    }
};
