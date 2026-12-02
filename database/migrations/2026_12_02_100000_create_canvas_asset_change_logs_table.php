<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 (Axis 2) — local mirror of the platform Canvas asset change ledger.
 *
 * The customer dashboard must show a change the moment it happens, even when
 * the platform is briefly unreachable, so the rows are stored locally rather
 * than fetched-and-forgotten on every page load. `PlatformApiService::
 * canvasMarketplaceChanges()` pulls the platform's append-only feed and
 * `CanvasAssetChangeSyncService` upserts it here by `fingerprint`.
 *
 * `canvas_asset_versions` is mirrored too (guarded: on the platform it already
 * exists, here it is created) so the changelog modal can render the version
 * badge and `is_current` locally.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('canvas_asset_versions')) {
            Schema::create('canvas_asset_versions', function (Blueprint $table) {
                $table->id();
                $table->string('asset_kind', 32);
                $table->string('asset_slug', 120);
                $table->string('version', 32);
                $table->text('changelog')->nullable();
                $table->boolean('is_current')->default(false);
                $table->json('snapshot_summary')->nullable();
                $table->unsignedBigInteger('published_by_admin_id')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->timestamps();

                $table->unique(['asset_kind', 'asset_slug', 'version'], 'canvas_asset_versions_identity_unique');
                $table->index(['asset_kind', 'asset_slug', 'is_current'], 'canvas_asset_versions_current_idx');
            });
        } elseif (!Schema::hasColumn('canvas_asset_versions', 'is_current')) {
            Schema::table('canvas_asset_versions', function (Blueprint $table) {
                $table->boolean('is_current')->default(false)->after('changelog');
            });
        }

        if (!Schema::hasTable('canvas_asset_change_logs')) {
            Schema::create('canvas_asset_change_logs', function (Blueprint $table) {
                $table->id();
                $table->string('asset_kind', 32);
                $table->string('asset_slug', 120);
                $table->string('version_from', 32)->nullable();
                $table->string('version_to', 32)->nullable();
                // saas_admin | theme_update | site_editor
                $table->string('source', 32)->default('saas_admin');
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->json('changes')->nullable();
                $table->text('summary_fa');
                $table->string('fingerprint', 40)->unique();
                $table->timestamp('occurred_at')->nullable();
                $table->timestamps();

                $table->index(['asset_kind', 'asset_slug', 'occurred_at'], 'canvas_asset_change_logs_asset_idx');
                $table->index(['source', 'occurred_at'], 'canvas_asset_change_logs_source_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('canvas_asset_change_logs');
    }
};
