<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pinging the seller, and leaving details out of a webhook's posts.
 *
 * seller_mention_categories lists the categories on which a webhook also
 * pings the seller's Discord account, found through SeAT Connector.
 * hidden_details lists the parts of a post the webhook leaves out, for a
 * channel more people read than the directors. Both start empty, so every
 * webhook posts exactly what it did before until someone ticks a box.
 */
class AddSellerMentionToBuybackManagerWebhooks extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('buyback_manager_webhooks')) {
            return;
        }

        if (! Schema::hasColumn('buyback_manager_webhooks', 'seller_mention_categories')) {
            Schema::table('buyback_manager_webhooks', function (Blueprint $table) {
                $table->json('seller_mention_categories')->nullable()->after('categories');
            });
        }

        if (! Schema::hasColumn('buyback_manager_webhooks', 'hidden_details')) {
            Schema::table('buyback_manager_webhooks', function (Blueprint $table) {
                $table->json('hidden_details')->nullable()->after('seller_mention_categories');
            });
        }
    }

    public function down(): void
    {
        foreach (['hidden_details', 'seller_mention_categories'] as $column) {
            if (Schema::hasTable('buyback_manager_webhooks') && Schema::hasColumn('buyback_manager_webhooks', $column)) {
                Schema::table('buyback_manager_webhooks', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
}
