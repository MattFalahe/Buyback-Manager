<?php

namespace BuybackManager\Tests\Unit;

use BuybackManager\Http\Controllers\WebhookController;
use BuybackManager\Models\BuybackWebhook;
use BuybackManager\Services\DiscordMemberResolver;
use BuybackManager\Services\DiscordRoleResolver;
use BuybackManager\Tests\ScriptedDispatcher;
use BuybackManager\Tests\Sqlite;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

/**
 * Pinging the seller and leaving details out, through the real
 * WebhookDispatcher on the plugin's own tables and stand-ins for SeAT's
 * accounts and SeAT Connector's, with only the HTTP post scripted.
 */
class SellerPingTest extends TestCase
{
    private const CORP = 98000001;
    private const ROLE = '<@&111111111111111111>';

    /** Linked to Discord, selling from their main. */
    private const SELLER = 10;
    private const SELLER_MAIN = 90000001;
    private const SELLER_ALT = 90000002;
    // Once on the seller's account, its token since removed.
    private const SELLER_OLD_ALT = 90000005;
    private const SELLER_DISCORD = '222222222222222222';

    /** Linked to Discord, but SeAT has switched the account off. */
    private const GONE = 11;
    private const GONE_MAIN = 90000003;
    private const GONE_ALT = 90000006;

    /** In SeAT, never linked to Discord. */
    private const UNLINKED = 12;
    private const UNLINKED_MAIN = 90000004;
    private const UNLINKED_ALT = 90000007;

    /** A character SeAT has no account for. */
    private const STRANGER = 90000009;

    private ScriptedDispatcher $discord;

    protected function setUp(): void
    {
        Sqlite::migrate('000010', '000011', '000021');
        Carbon::setTestNow('2026-12-02 12:00:00');
        $this->discord = new ScriptedDispatcher();

        Schema::create('users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->unsignedBigInteger('main_character_id')->nullable();
            $table->boolean('active')->default(true);
        });
        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->unsignedBigInteger('character_id')->primary();
            $table->unsignedInteger('user_id');
            $table->timestamp('deleted_at')->nullable();
        });
        Schema::create('character_infos', function (Blueprint $table) {
            $table->unsignedBigInteger('character_id')->primary();
            $table->string('name');
        });
        Schema::create('character_affiliations', function (Blueprint $table) {
            $table->unsignedBigInteger('character_id')->primary();
            $table->unsignedBigInteger('corporation_id');
        });
        Schema::create('corporation_infos', function (Blueprint $table) {
            $table->unsignedBigInteger('corporation_id')->primary();
            $table->string('name');
        });
        $this->connectorTable(true);

        DB::table('users')->insert([
            ['id' => self::SELLER, 'name' => 'Seller Main', 'main_character_id' => self::SELLER_MAIN, 'active' => true],
            ['id' => self::GONE, 'name' => 'Gone Main', 'main_character_id' => self::GONE_MAIN, 'active' => false],
            ['id' => self::UNLINKED, 'name' => 'Unlinked Main', 'main_character_id' => self::UNLINKED_MAIN, 'active' => true],
        ]);
        DB::table('refresh_tokens')->insert([
            ['character_id' => self::SELLER_MAIN, 'user_id' => self::SELLER, 'deleted_at' => null],
            ['character_id' => self::SELLER_ALT, 'user_id' => self::SELLER, 'deleted_at' => null],
            ['character_id' => self::SELLER_OLD_ALT, 'user_id' => self::SELLER, 'deleted_at' => '2026-11-30 10:00:00'],
            ['character_id' => self::GONE_MAIN, 'user_id' => self::GONE, 'deleted_at' => null],
            ['character_id' => self::GONE_ALT, 'user_id' => self::GONE, 'deleted_at' => null],
            ['character_id' => self::UNLINKED_MAIN, 'user_id' => self::UNLINKED, 'deleted_at' => null],
            ['character_id' => self::UNLINKED_ALT, 'user_id' => self::UNLINKED, 'deleted_at' => null],
        ]);
        DB::table('character_infos')->insert([
            ['character_id' => self::SELLER_MAIN, 'name' => 'Seller Main'],
            ['character_id' => self::SELLER_ALT, 'name' => 'Seller Alt'],
        ]);
        DB::table('seat_connector_users')->insert([
            ['connector_type' => 'discord', 'connector_id' => self::SELLER_DISCORD, 'connector_name' => 'seller#0001', 'name_override' => null, 'user_id' => self::SELLER],
            ['connector_type' => 'discord', 'connector_id' => '333333333333333333', 'connector_name' => 'gone#0002', 'name_override' => null, 'user_id' => self::GONE],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Sqlite::close();
    }

    private function connectorTable(bool $withOverride): void
    {
        Schema::create('seat_connector_users', function (Blueprint $table) use ($withOverride) {
            $table->increments('id');
            $table->string('connector_type');
            $table->string('connector_id');
            $table->string('connector_name')->nullable();
            if ($withOverride) {
                $table->string('name_override')->nullable();
            }
            $table->unsignedInteger('user_id');
        });
    }

    private function webhook(array $values = []): BuybackWebhook
    {
        return BuybackWebhook::create($values + [
            'corporation_id' => self::CORP,
            'name' => 'buyback',
            'url' => 'https://discord.test/api/webhooks/buyback',
            'enabled' => true,
            'categories' => BuybackWebhook::ALL_CATEGORIES,
        ]);
    }

    /** A contract event as ContractService sends it. */
    private static function event(int $issuer, array $extra = []): array
    {
        return $extra + [
            'source_plugin' => 'buyback-manager',
            'event_id' => 'bb-evt-' . bin2hex(random_bytes(8)),
            'corporation_id' => self::CORP,
            'contract_id' => 300000000 + $issuer % 1000,
            'issuer_id' => $issuer,
            'issuer_character_id' => $issuer,
            'status' => 'outstanding',
            'total_buyback_value' => 45000000.0,
            'items_count' => 2,
            'appraisal_public_id' => 'bb-k3y' . $issuer,
        ];
    }

    private function lastBody(): array
    {
        return $this->discord->posts[array_key_last($this->discord->posts)]['body'];
    }

    private static function fieldNames(array $body): array
    {
        return array_column($body['embeds'][0]['fields'], 'name');
    }

    public function test_a_ticked_category_pings_the_sellers_main_beside_the_role(): void
    {
        $this->webhook([
            'role_mention' => self::ROLE,
            'seller_mention_categories' => [BuybackWebhook::CATEGORY_CONTRACT_MATCHED],
        ]);

        $this->discord->dispatch('buyback.contract.matched', self::event(self::SELLER_MAIN));
        $body = $this->lastBody();
        $this->assertSame(self::ROLE . ' <@' . self::SELLER_DISCORD . '>', $body['content']);
        $this->assertSame(['parse' => ['roles', 'users']], $body['allowed_mentions']);

        // Completions are announced too, but not ticked for the seller.
        $this->discord->dispatch('buyback.contract.completed', self::event(self::SELLER_MAIN, ['status' => 'finished']));
        $this->assertSame(self::ROLE, $this->lastBody()['content']);
    }

    public function test_an_alt_pings_the_account_it_is_on(): void
    {
        $this->webhook([
            'role_mention' => self::ROLE,
            'seller_mention_categories' => [BuybackWebhook::CATEGORY_CONTRACT_MATCHED],
        ]);

        $this->discord->dispatch('buyback.contract.matched', self::event(self::SELLER_ALT));

        $this->assertSame(self::ROLE . ' <@' . self::SELLER_DISCORD . '>', $this->lastBody()['content']);
        $this->assertSame('<@' . self::SELLER_DISCORD . '>', DiscordMemberResolver::mentionForCharacter(self::SELLER_ALT));
    }

    public function test_a_stranger_a_removed_token_a_switched_off_or_unlinked_account_is_posted_without_the_ping(): void
    {
        $this->webhook(['seller_mention_categories' => [BuybackWebhook::CATEGORY_CONTRACT_MATCHED]]);

        $issuers = [self::STRANGER, self::SELLER_OLD_ALT, self::GONE_MAIN, self::GONE_ALT, self::UNLINKED_MAIN, self::UNLINKED_ALT];
        foreach ($issuers as $issuer) {
            $this->discord->dispatch('buyback.contract.matched', self::event($issuer));
            $body = $this->lastBody();
            $this->assertArrayNotHasKey('content', $body, (string) $issuer);
            $this->assertArrayNotHasKey('allowed_mentions', $body, (string) $issuer);
        }
        $this->assertCount(count($issuers), $this->discord->posts, 'every contract is still posted');

        $this->discord->dispatch('buyback.contract.matched', self::event(self::SELLER_MAIN));
        $this->assertSame('<@' . self::SELLER_DISCORD . '>', $this->lastBody()['content'], 'a ping on its own still allows the mention');
    }

    public function test_without_seat_connector_the_post_goes_out_unpinged(): void
    {
        $this->webhook(['seller_mention_categories' => [BuybackWebhook::CATEGORY_CONTRACT_MATCHED], 'role_mention' => self::ROLE]);
        Schema::drop('seat_connector_users');

        $this->discord->dispatch('buyback.contract.matched', self::event(self::SELLER_MAIN));

        $this->assertCount(1, $this->discord->posts);
        $this->assertSame(self::ROLE, $this->lastBody()['content']);
        $this->assertNull(DiscordMemberResolver::mentionForCharacter(self::SELLER_MAIN));
        $this->assertSame([], DiscordMemberResolver::linkedMembers());
    }

    public function test_a_seller_the_webhook_already_mentions_is_named_once(): void
    {
        $this->webhook([
            'role_mention' => '<@!' . self::SELLER_DISCORD . '>',
            'seller_mention_categories' => [BuybackWebhook::CATEGORY_CONTRACT_MATCHED],
        ]);

        $this->discord->dispatch('buyback.contract.matched', self::event(self::SELLER_MAIN));

        $this->assertSame('<@!' . self::SELLER_DISCORD . '>', $this->lastBody()['content']);
    }

    public function test_only_a_category_about_one_contract_can_ping_a_seller(): void
    {
        $hook = $this->webhook(['seller_mention_categories' => [BuybackWebhook::CATEGORY_PRICE_PROVIDER, BuybackWebhook::CATEGORY_CONTRACT_NUDGE]]);

        $this->assertFalse($hook->pingsSellerFor(BuybackWebhook::CATEGORY_PRICE_PROVIDER), 'stored, but a pricing alert has no seller');
        $this->assertTrue($hook->pingsSellerFor(BuybackWebhook::CATEGORY_CONTRACT_NUDGE));
        $this->assertFalse($hook->pingsSellerFor(BuybackWebhook::CATEGORY_CONTRACT_MATCHED));

        $this->discord->dispatch('buyback.pricing.failing', [
            'corporation_id' => self::CORP,
            'provider' => 'fuzzwork',
            'issuer_character_id' => self::SELLER_MAIN,
        ]);
        $this->assertArrayNotHasKey('content', $this->lastBody());
    }

    public function test_each_hidden_detail_leaves_its_own_fields_out_and_nothing_else(): void
    {
        DB::table('character_affiliations')->insert(['character_id' => self::SELLER_ALT, 'corporation_id' => self::CORP]);
        DB::table('corporation_infos')->insert(['corporation_id' => self::CORP, 'name' => 'Buying Corp']);
        $flagged = self::event(self::SELLER_ALT, [
            'haul_fee' => 1500000.0,
            'asked_price' => 47000000.0,
            'deviation_percent' => 4.44,
            'market' => 'jita',
            'provider' => 'fuzzwork',
            'send_to' => 'Buying Corp',
            'flags' => ['price_mismatch', 'member_alt'],
            'seller_note' => 'alt of Seller Main',
        ]);
        $everything = ['Quoted', 'Haul fee', 'Asked', 'Appraisal', 'Items', 'Posted by', 'Market', 'Send to', 'Contract ID', 'Needs review'];
        $cases = [
            BuybackWebhook::DETAIL_PRICES => ['Quoted', 'Haul fee', 'Asked'],
            BuybackWebhook::DETAIL_FLAGS => ['Needs review'],
            BuybackWebhook::DETAIL_SELLER => ['Posted by'],
            BuybackWebhook::DETAIL_KEY_MARKET => ['Appraisal', 'Market', 'Send to'],
        ];

        $url = fn (string $name) => 'https://discord.test/api/webhooks/' . $name;
        $this->webhook(['url' => $url('shows all'), 'categories' => [BuybackWebhook::CATEGORY_CONTRACT_FLAGGED]]);
        foreach (array_keys($cases) as $detail) {
            $this->webhook(['url' => $url($detail), 'categories' => [BuybackWebhook::CATEGORY_CONTRACT_FLAGGED], 'hidden_details' => [$detail]]);
        }
        $this->discord->dispatch('buyback.contract.flagged', $flagged);

        $byName = [];
        foreach ($this->discord->posts as $post) {
            $byName[substr($post['url'], strlen($url('')))] = $post['body'];
        }
        $this->assertCount(5, $byName);
        $this->assertSame($everything, self::fieldNames($byName['shows all']));
        $this->assertStringContainsString('alt of Seller Main', json_encode($byName['shows all']));

        foreach ($cases as $detail => $gone) {
            $this->assertSame(array_values(array_diff($everything, $gone)), self::fieldNames($byName[$detail]), $detail);
        }

        // The member named on the alt flag is the seller too.
        $flags = collect($byName[BuybackWebhook::DETAIL_SELLER]['embeds'][0]['fields'])->firstWhere('name', 'Needs review')['value'];
        $this->assertStringContainsString('Seller is an alt of a member', $flags);
        $this->assertStringNotContainsString('Seller Main', json_encode($byName[BuybackWebhook::DETAIL_SELLER]));
        $this->assertStringNotContainsString('bb-k3y', json_encode($byName[BuybackWebhook::DETAIL_KEY_MARKET]));
        $this->assertStringNotContainsString('45,000,000', json_encode($byName[BuybackWebhook::DETAIL_PRICES]));
    }

    public function test_hiding_prices_takes_the_isk_out_of_the_title(): void
    {
        $this->webhook(['hidden_details' => [BuybackWebhook::DETAIL_PRICES]]);
        $this->discord->dispatch('buyback.contract.matched', self::event(self::STRANGER));
        $this->assertSame('New buyback contract #300000009', $this->lastBody()['embeds'][0]['title']);

        $this->discord->dispatch('buyback.contract.completed', self::event(self::STRANGER, ['status' => 'finished']));
        $this->assertSame('Buyback completed', $this->lastBody()['embeds'][0]['title']);
    }

    public function test_hiding_key_market_and_send_to_trims_the_pricing_and_feed_alerts(): void
    {
        $this->webhook(['hidden_details' => [BuybackWebhook::DETAIL_KEY_MARKET]]);

        $this->discord->dispatch('buyback.pricing.failing', ['corporation_id' => self::CORP, 'provider' => 'fuzzwork', 'market' => 'jita']);
        $provider = collect($this->lastBody()['embeds'][0]['fields'])->firstWhere('name', 'Provider')['value'];
        $this->assertSame('Fuzzwork', $provider);

        $this->discord->dispatch('buyback.feed.failing', ['corporation_id' => self::CORP, 'send_to' => 'Buying Corp', 'reason' => 'No token']);
        $this->assertNotContains('Send to', self::fieldNames($this->lastBody()));
        $this->assertContains('Why', self::fieldNames($this->lastBody()));
    }

    public function test_the_member_picker_lists_active_mains_by_name(): void
    {
        DB::table('users')->insert(['id' => 13, 'name' => 'Fresh Account', 'main_character_id' => 90000007, 'active' => true]);
        DB::table('seat_connector_users')->insert([
            ['connector_type' => 'discord', 'connector_id' => '444444444444444444', 'connector_name' => 'fresh#0003', 'name_override' => 'Freshly', 'user_id' => 13],
            ['connector_type' => 'teamspeak', 'connector_id' => '555', 'connector_name' => 'ts', 'name_override' => null, 'user_id' => self::UNLINKED],
            ['connector_type' => 'discord', 'connector_id' => 'not-a-snowflake', 'connector_name' => 'odd', 'name_override' => null, 'user_id' => self::UNLINKED],
        ]);

        $this->assertSame([
            ['id' => '444444444444444444', 'main' => 'Fresh Account', 'nickname' => 'Freshly', 'discord' => 'fresh#0003', 'mention' => '<@444444444444444444>'],
            ['id' => self::SELLER_DISCORD, 'main' => 'Seller Main', 'nickname' => null, 'discord' => 'seller#0001', 'mention' => '<@' . self::SELLER_DISCORD . '>'],
        ], DiscordMemberResolver::linkedMembers(), 'the switched-off account, the other connector and the bad id are left out');

        $described = DiscordRoleResolver::describeMentions(
            self::ROLE . ' <@' . self::SELLER_DISCORD . '> <@999999999999999999>',
            ['111111111111111111' => ['id' => '111111111111111111', 'name' => 'Directors', 'color' => '#ff0000']],
            DiscordMemberResolver::memberLookupMap()
        );
        $this->assertSame(['role', 'user', 'user'], array_column($described, 'kind'));
        $this->assertSame(['Directors', 'Seller Main', null], array_column($described, 'name'));
        $this->assertSame([true, true, false], array_column($described, 'known'));
    }

    public function test_an_older_seat_connector_without_nicknames_still_lists_members(): void
    {
        Schema::drop('seat_connector_users');
        $this->connectorTable(false);
        DB::table('seat_connector_users')->insert(['connector_type' => 'discord', 'connector_id' => self::SELLER_DISCORD, 'connector_name' => 'seller#0001', 'user_id' => self::SELLER]);

        $this->assertSame([[
            'id' => self::SELLER_DISCORD, 'main' => 'Seller Main', 'nickname' => null, 'discord' => 'seller#0001', 'mention' => '<@' . self::SELLER_DISCORD . '>',
        ]], DiscordMemberResolver::linkedMembers());
        $this->assertSame('<@' . self::SELLER_DISCORD . '>', DiscordMemberResolver::mentionForCharacter(self::SELLER_MAIN));
    }

    public function test_the_mention_field_is_saved_ready_to_send(): void
    {
        $this->assertNull(DiscordRoleResolver::normaliseMentions(null));
        $this->assertNull(DiscordRoleResolver::normaliseMentions("  \t "));
        $this->assertSame('<@&1234567890123456789>', DiscordRoleResolver::normaliseMentions(' 1234567890123456789 '));
        $this->assertSame(
            '<@&1234567890123456789> <@' . self::SELLER_DISCORD . '>',
            DiscordRoleResolver::normaliseMentions("1234567890123456789   <@" . self::SELLER_DISCORD . ">\n<@&1234567890123456789>")
        );
        $this->assertSame('<@!42> @here', DiscordRoleResolver::normaliseMentions('<@!42> @here'), 'anything else is kept as typed');
        $this->assertSame('12345', DiscordRoleResolver::normaliseMentions('12345'), 'too short for a Discord id');
    }

    public function test_the_form_keeps_only_seller_pings_the_webhook_can_send(): void
    {
        $values = WebhookController::formValues([
            'id' => 5,
            'url' => null,
            'role_mention' => '1234567890123456789',
            'categories' => [BuybackWebhook::CATEGORY_CONTRACT_MATCHED, BuybackWebhook::CATEGORY_PRICE_PROVIDER],
            'seller_mention_categories' => [BuybackWebhook::CATEGORY_CONTRACT_MATCHED, BuybackWebhook::CATEGORY_CONTRACT_COMPLETED],
            'hidden_details' => [BuybackWebhook::DETAIL_SELLER, BuybackWebhook::DETAIL_PRICES, BuybackWebhook::DETAIL_SELLER],
        ]);

        $this->assertArrayNotHasKey('url', $values, 'blank on an edit keeps the saved URL');
        $this->assertSame('<@&1234567890123456789>', $values['role_mention']);
        $this->assertSame([BuybackWebhook::CATEGORY_CONTRACT_MATCHED], $values['seller_mention_categories'], 'completions are not announced here');
        $this->assertSame([BuybackWebhook::DETAIL_PRICES, BuybackWebhook::DETAIL_SELLER], $values['hidden_details']);

        $none = WebhookController::formValues(['url' => 'https://discord.com/api/webhooks/1/x', 'categories' => [BuybackWebhook::CATEGORY_PRICE_PROVIDER]]);
        $this->assertSame('https://discord.com/api/webhooks/1/x', $none['url']);
        $this->assertNull($none['role_mention']);
        $this->assertNull($none['seller_mention_categories']);
        $this->assertNull($none['hidden_details']);

        // An edit that leaves the URL out keeps the one saved.
        $hook = $this->webhook();
        $hook->update(['name' => 'renamed'] + WebhookController::formValues(['categories' => [BuybackWebhook::CATEGORY_CONTRACT_MATCHED]]));
        $this->assertSame('https://discord.test/api/webhooks/buyback', $hook->fresh()->url);
    }

    public function test_the_migration_adds_both_columns_once_and_takes_them_away(): void
    {
        $this->assertTrue(Schema::hasColumn('buyback_manager_webhooks', 'seller_mention_categories'));
        $this->assertTrue(Schema::hasColumn('buyback_manager_webhooks', 'hidden_details'));

        $migration = new \AddSellerMentionToBuybackManagerWebhooks();
        $migration->up();
        $this->assertTrue(Schema::hasColumn('buyback_manager_webhooks', 'hidden_details'), 'running it again changes nothing');

        $hook = $this->webhook();
        $this->assertNull($hook->fresh()->seller_mention_categories, 'a webhook from before pings nobody new');
        $this->assertNull($hook->fresh()->hidden_details);

        $migration->down();
        $this->assertFalse(Schema::hasColumn('buyback_manager_webhooks', 'seller_mention_categories'));
        $this->assertFalse(Schema::hasColumn('buyback_manager_webhooks', 'hidden_details'));
    }
}
