<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Product form expansion for the AI auto-fill feature:
 *   - short_description: 2–3 sentences, sales-focused intro
 *   - focus_keyword:      the page's primary SEO keyword
 *   - specifications:    JSON array of {key, value} technical specs
 *
 * All three are nullable so the migration is safe in production, and the code
 * reads them through `Schema::hasColumn` guards so re-runs cannot fail and a
 * site whose migration order is off will still load models.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'short_description')) {
            Schema::table('products', function (Blueprint $table) {
                $table->text('short_description')->nullable()->after('description');
            });
        }

        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'focus_keyword')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('focus_keyword', 191)->nullable()->after('meta_description');
            });
        }

        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'specifications')) {
            Schema::table('products', function (Blueprint $table) {
                $table->json('specifications')->nullable()->after('size_chart_html');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('products')) {
            return;
        }

        foreach (['short_description', 'focus_keyword', 'specifications'] as $col) {
            if (Schema::hasColumn('products', $col)) {
                Schema::table('products', function (Blueprint $t) use ($col) {
                    $t->dropColumn($col);
                });
            }
        }
    }
};
