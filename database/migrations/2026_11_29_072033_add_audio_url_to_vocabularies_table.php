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
        if (Schema::hasTable('vocabularies') && ! Schema::hasColumn('vocabularies', 'audio_url')) {
            Schema::table('vocabularies', function (Blueprint $table) {
                $table->string('audio_url', 500)->nullable()->after('image_url');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('vocabularies') && Schema::hasColumn('vocabularies', 'audio_url')) {
            Schema::table('vocabularies', function (Blueprint $table) {
                $table->dropColumn('audio_url');
            });
        }
    }
};
