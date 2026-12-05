<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master switches, and direct messages to the seller.
 *
 * buyback_manager_features holds the switches an admin has set on the
 * Features tab. A feature with no row keeps its default, so a server that
 * never opens the tab works exactly as before.
 *
 * seller_dm_categories lists the contract categories on which a programme
 * sends the seller a direct message through SeAT Connector's Discord bot.
 * It starts empty, so no programme messages anyone until it is ticked.
 *
 * buyback_manager_direct_messages records each message tried, one per
 * contract and event, so a contract seen again is never messaged twice and
 * Settings can show what went out.
 */
class AddFeaturesAndSellerDmsToBuybackManager extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('buyback_manager_features')) {
            Schema::create('buyback_manager_features', function (Blueprint $table) {
                $table->id();
                $table->string('feature', 40);
                $table->boolean('enabled')->default(false);
                $table->unsignedInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique('feature', 'bb_features_feature_unique');
            });
        }

        if (Schema::hasTable('buyback_manager_settings') && ! Schema::hasColumn('buyback_manager_settings', 'seller_dm_categories')) {
            Schema::table('buyback_manager_settings', function (Blueprint $table) {
                $table->json('seller_dm_categories')->nullable()->after('open_in_game');
            });
        }

        if (! Schema::hasTable('buyback_manager_direct_messages')) {
            Schema::create('buyback_manager_direct_messages', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('contract_id');
                $table->unsignedBigInteger('corporation_id');
                $table->string('event_name', 64);
                $table->unsignedBigInteger('character_id');
                $table->unsignedInteger('user_id')->nullable();
                $table->string('status', 16)->default('pending');
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->string('error', 255)->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();

                $table->unique(['contract_id', 'event_name'], 'bb_dm_contract_event_unique');
                $table->index('created_at', 'bb_dm_created_at_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('buyback_manager_direct_messages');

        if (Schema::hasTable('buyback_manager_settings') && Schema::hasColumn('buyback_manager_settings', 'seller_dm_categories')) {
            Schema::table('buyback_manager_settings', fn (Blueprint $table) => $table->dropColumn('seller_dm_categories'));
        }

        Schema::dropIfExists('buyback_manager_features');
    }
}
