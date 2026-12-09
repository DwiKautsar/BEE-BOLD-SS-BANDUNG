<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news', function (Blueprint $table) {
            // Allow articles to rely solely on age categories without requiring a custom category.
            $table->unsignedBigInteger('category_id')->nullable()->change();
            $table->json('age_categories')->nullable()->after('category_id');
        });
    }

    public function down(): void
    {
        Schema::table('news', function (Blueprint $table) {
            $table->dropColumn('age_categories');
            $table->unsignedBigInteger('category_id')->nullable(false)->change();
        });
    }
};
