<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'canvas_asset_change_logs';
    private const INDEX_NAME = 'canvas_asset_change_logs_occurred_id_idx';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE) && !Schema::hasIndex(self::TABLE, self::INDEX_NAME)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->index(['occurred_at', 'id'], self::INDEX_NAME);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable(self::TABLE) && Schema::hasIndex(self::TABLE, self::INDEX_NAME)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropIndex(self::INDEX_NAME);
            });
        }
    }
};
