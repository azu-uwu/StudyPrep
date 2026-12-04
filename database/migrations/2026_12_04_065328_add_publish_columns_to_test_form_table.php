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
        if (! Schema::hasTable('test_form')) {
            return;
        }

        Schema::table('test_form', function (Blueprint $table): void {
            if (! Schema::hasColumn('test_form', 'is_published')) {
                $table->boolean('is_published')->default(false)->after('title');
            }

            if (! Schema::hasColumn('test_form', 'published_at')) {
                $table->timestamp('published_at')->nullable()->after('is_published');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('test_form')) {
            return;
        }

        Schema::table('test_form', function (Blueprint $table): void {
            $dropColumns = [];
            if (Schema::hasColumn('test_form', 'published_at')) {
                $dropColumns[] = 'published_at';
            }
            if (Schema::hasColumn('test_form', 'is_published')) {
                $dropColumns[] = 'is_published';
            }

            if (! empty($dropColumns)) {
                $table->dropColumn($dropColumns);
            }
        });
    }
};
