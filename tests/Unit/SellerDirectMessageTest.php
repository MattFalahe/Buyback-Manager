<?php

namespace BuybackManager\Tests\Unit;

use BuybackManager\Jobs\SendSellerDirectMessage;
use BuybackManager\Models\BuybackDirectMessage;
use BuybackManager\Models\BuybackSetting;
use BuybackManager\Models\BuybackWebhook;
use BuybackManager\Services\EventPublisher;
use BuybackManager\Services\Features;
use BuybackManager\Services\SellerDirectMessages;
use BuybackManager\Tests\NoLog;
use BuybackManager\Tests\ScriptedDispatcher;
use BuybackManager\Tests\Sqlite;
use Carbon\Carbon;
use Illuminate\Container\Container;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

/**
 * Direct messages to the seller and the master switches, through the real
 * SellerDirectMessages, Features and EventPublisher on the plugin's own
 * tables, with stand-ins for SeAT's accounts, SeAT Connector's table and its
 * Discord client.
 */
class SellerDirectMessageTest extends TestCase
{
    private const CORP = 98000001;
    private const CONTRACT = 300000123;

    private const SELLER = 10;
    private const SELLER_MAIN = 90000001;
    private const SELLER_ALT = 90000002;
    private const SELLER_OLD_ALT = 90000005;
    private const SELLER_DISCORD = '222222222222222222';

    private const GONE_MAIN = 90000003;
    private const UNLINKED_MAIN = 90000004;
    private const STRANGER = 90000009;

    private object $bus;

    protected function setUp(): void
    {
        Sqlite::migrate();
        Carbon::setTestNow('2026-12-05 12:00:00');
        Features::forget();
        NoLog::$lines = [];
        FakeDiscordClient::reset();
        SellerDirectMessages::$clientClass = FakeDiscordClient::class;

        $app = Facade::getFacadeApplication();
        Container::setInstance($app);
        $this->bus = new class {
            public array $jobs = [];

            public function dispatch($job)
            {
                $this->jobs[] = $job;
            }
        };
        $app->instance(Dispatcher::class, $this->bus);
        $app->instance('config', new class {
            public function get(string $key, mixed $default = null): mixed
            {
                return Arr::get(['app' => ['url' => 'https://seat.example.test']], $key, $default);
            }
        });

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
        if (! Schema::hasTable('corporation_infos')) {
            Schema::create('corporation_infos', function (Blueprint $table) {
                $table->unsignedBigInteger('corporation_id')->primary();
                $table->string('name');
                $table->string('ticker')->nullable();
            });
        }
        Schema::create('seat_connector_users', function (Blueprint $table) {
            $table->increments('id');
            $table->string('connector_type');
            $table->string('connector_id');
            $table->string('connector_name')->nullable();
            $table->unsignedInteger('user_id');
        });

        DB::table('users')->insert([
            ['id' => self::SELLER, 'name' => 'Seller Main', 'main_character_id' => self::SELLER_MAIN, 'active' => true],
            ['id' => 11, 'name' => 'Gone Main', 'main_character_id' => self::GONE_MAIN, 'active' => false],
            ['id' => 12, 'name' => 'Unlinked Main', 'main_character_id' => self::UNLINKED_MAIN, 'active' => true],
        ]);
        DB::table('refresh_tokens')->insert([
            ['character_id' => self::SELLER_MAIN, 'user_id' => self::SELLER, 'deleted_at' => null],
            ['character_id' => self::SELLER_ALT, 'user_id' => self::SELLER, 'deleted_at' => null],
            ['character_id' => self::SELLER_OLD_ALT, 'user_id' => self::SELLER, 'deleted_at' => '2026-11-30 10:00:00'],
            ['character_id' => self::GONE_MAIN, 'user_id' => 11, 'deleted_at' => null],
            ['character_id' => self::UNLINKED_MAIN, 'user_id' => 12, 'deleted_at' => null],
        ]);
        DB::table('character_infos')->insert(['character_id' => self::SELLER_ALT, 'name' => 'Seller Alt']);
        DB::table('corporation_infos')->insert(['corporation_id' => self::CORP, 'name' => 'Buying Corp', 'ticker' => 'BUY']);
        DB::table('seat_connector_users')->insert([
            ['connector_type' => 'discord', 'connector_id' => self::SELLER_DISCORD, 'connector_name' => 'seller', 'user_id' => self::SELLER],
            ['connector_type' => 'discord', 'connector_id' => '333333333333333333', 'connector_name' => 'gone', 'user_id' => 11],
        ]);

        BuybackSetting::create([
            'corporation_id' => self::CORP,
            'enabled' => true,
            'public_page_enabled' => true,
            'seller_dm_categories' => [
                BuybackWebhook::CATEGORY_CONTRACT_MATCHED,
                BuybackWebhook::CATEGORY_CONTRACT_FLAGGED,
                BuybackWebhook::CATEGORY_CONTRACT_COMPLETED,
            ],
        ]);
    }

    protected function tearDown(): void
    {
        SellerDirectMessages::$clientClass = SellerDirectMessages::CLIENT_CLASS;
        Features::forget();
        Container::setInstance(null);
        Carbon::setTestNow();
        Sqlite::close();
    }

    /** A contract event as ContractService sends it. */
    private static function event(int $issuer, array $extra = []): array
    {
        return $extra + [
            'source_plugin' => 'buyback-manager',
            'corporation_id' => self::CORP,
            'contract_id' => self::CONTRACT,
            'issuer_id' => $issuer,
            'issuer_character_id' => $issuer,
            'status' => 'outstanding',
            'matched' => true,
            'total_buyback_value' => 45000000.0,
            'asked_price' => 45000000.0,
            'flags' => ['price_drift'],
            'appraisal_public_id' => 'bb-k3y12345',
            'url' => 'https://seat.example.test/buyback-manager/contracts/1',
        ];
    }

    private function runJobs(bool $lastTry = false): void
    {
        $sender = new SellerDirectMessages();
        foreach ($this->bus->jobs as $job) {
            $sender->send($job->messageId, $job->eventName, $job->payload, $lastTry);
        }
    }

    public function test_seller_dms_start_off_and_send_nothing(): void
    {
        $this->assertFalse(Features::switchedOn(Features::SELLER_DMS));
        $this->assertTrue(Features::switchedOn(Features::SELLER_PINGS), 'on, as in 1.0.0');
        $this->assertTrue(Features::switchedOn(Features::OPEN_IN_GAME), 'on, as in 1.0.0');

        (new SellerDirectMessages())->queue('buyback.contract.matched', self::event(self::SELLER_MAIN));

        $this->assertSame(0, BuybackDirectMessage::count());
        $this->assertSame([], $this->bus->jobs);
    }

    public function test_they_cannot_be_switched_on_without_seat_connector_and_its_bot(): void
    {
        FakeDiscordClient::$configured = false;
        $this->assertFalse(Features::available(Features::SELLER_DMS));
        $this->assertFalse(Features::set(Features::SELLER_DMS, true, 1), 'no bot set up');
        $this->assertFalse(Features::switchedOn(Features::SELLER_DMS));

        SellerDirectMessages::$clientClass = 'Missing\\DiscordClient';
        $this->assertFalse(SellerDirectMessages::botReady(), 'no Discord driver installed');
        $this->assertFalse(Features::set(Features::SELLER_DMS, true, 1));

        SellerDirectMessages::$clientClass = FakeDiscordClient::class;
        FakeDiscordClient::$configured = true;
        Schema::drop('seat_connector_users');
        $this->assertFalse(Features::set(Features::SELLER_DMS, true, 1), 'no SeAT Connector');
        $this->assertFalse(Features::set(Features::SELLER_PINGS, true, 1));
        $this->assertTrue(Features::set(Features::SELLER_PINGS, false, 1), 'switching off is always allowed');
        $this->assertTrue(Features::set(Features::OPEN_IN_GAME, false, 1), 'needs no plugin');
        $this->assertFalse(Features::switchedOn(Features::OPEN_IN_GAME));
    }

    public function test_a_switch_on_that_lost_its_plugin_counts_as_off(): void
    {
        $this->assertTrue(Features::set(Features::SELLER_DMS, true, 1));
        $this->assertTrue(Features::enabled(Features::SELLER_DMS));

        FakeDiscordClient::$configured = false;
        $this->assertTrue(Features::switchedOn(Features::SELLER_DMS), 'what the admin set stays');
        $this->assertFalse(Features::enabled(Features::SELLER_DMS));

        (new SellerDirectMessages())->queue('buyback.contract.matched', self::event(self::SELLER_MAIN));
        $this->assertSame(0, BuybackDirectMessage::count());
    }

    public function test_a_linked_seller_gets_one_message_per_ticked_event_from_any_character(): void
    {
        Features::set(Features::SELLER_DMS, true, 1);
        $sender = new SellerDirectMessages();

        $sender->queue('buyback.contract.matched', self::event(self::SELLER_ALT));
        $sender->queue('buyback.contract.matched', self::event(self::SELLER_ALT));
        $sender->queue('buyback.contract.nudge', self::event(self::SELLER_ALT));
        $sender->queue('buyback.pricing.failing', self::event(self::SELLER_ALT));

        $this->assertCount(1, $this->bus->jobs, 'once per event, and only the events the programme ticks');
        $this->assertInstanceOf(SendSellerDirectMessage::class, $this->bus->jobs[0]);
        $row = BuybackDirectMessage::sole();
        $this->assertSame(BuybackDirectMessage::STATUS_PENDING, $row->status);
        $this->assertSame(self::SELLER, $row->user_id);
        $this->assertSame(self::SELLER_ALT, $row->character_id);

        $this->runJobs();

        $this->assertCount(2, FakeDiscordClient::$calls);
        [$open, $post] = FakeDiscordClient::$calls;
        $this->assertSame(['POST', 'users/@me/channels', ['recipient_id' => self::SELLER_DISCORD]], $open);
        $this->assertSame('POST', $post[0]);
        $this->assertSame('channels/{channel.id}/messages', $post[1]);
        $this->assertSame(FakeDiscordClient::CHANNEL, $post[2]['channel.id']);
        $this->assertSame(['parse' => []], $post[2]['allowed_mentions'], 'it pings nobody');

        $row->refresh();
        $this->assertSame(BuybackDirectMessage::STATUS_SENT, $row->status);
        $this->assertSame(1, $row->attempts);
        $this->assertNotNull($row->sent_at);
        $this->assertSame([], NoLog::$lines);
    }

    public function test_the_message_names_where_it_came_from_and_carries_the_sellers_figures(): void
    {
        $message = (new SellerDirectMessages())->message('buyback.contract.matched', self::event(self::SELLER_MAIN));
        $embed = $message['embeds'][0];

        $this->assertSame('Your buyback contract was received', $embed['title']);
        $this->assertSame(['Programme', 'Contract ID', 'Key', 'Quoted', 'Asked'], array_column($embed['fields'], 'name'));
        $this->assertSame('Buying Corp', $embed['fields'][0]['value']);
        $this->assertSame('45,000,000.00 ISK', $embed['fields'][3]['value']);
        $this->assertSame("Buyback Manager on seat.example.test. Sent through SeAT Connector's Discord bot.", $embed['footer']['text']);
        $this->assertStringContainsString('bb-k3y12345', $embed['url'], 'links the quote page');
        $this->assertStringNotContainsString('contracts/1', json_encode($message), 'never the SeAT page, which a seller may not open');

        $flagged = (new SellerDirectMessages())->message('buyback.contract.flagged', self::event(self::SELLER_MAIN));
        $this->assertStringContainsString('A director is checking it', $flagged['embeds'][0]['description']);
        $this->assertStringNotContainsString('price_drift', json_encode($flagged), 'never why');
        $this->assertStringNotContainsString('drift', strtolower(json_encode($flagged)));

        $unmatched = (new SellerDirectMessages())->message('buyback.contract.unmatched', self::event(self::SELLER_MAIN, [
            'matched' => false,
            'appraisal_public_id' => null,
            'attempted_appraisal_key' => 'bb-typo0000',
            'total_buyback_value' => 0.0,
        ]));
        $fields = array_column($unmatched['embeds'][0]['fields'], 'value', 'name');
        $this->assertSame('bb-typo0000', $fields['Key in the contract']);
        $this->assertArrayNotHasKey('Quoted', $fields);
        $this->assertArrayNotHasKey('url', $unmatched['embeds'][0], 'no quote to link');

        $rejected = (new SellerDirectMessages())->message('buyback.contract.cancelled', self::event(self::SELLER_MAIN, ['status' => 'rejected']));
        $this->assertSame('Your buyback contract was rejected', $rejected['embeds'][0]['title']);
    }

    public function test_a_hidden_public_page_is_not_linked(): void
    {
        BuybackSetting::where('corporation_id', self::CORP)->update([
            'public_page_enabled' => false,
            'public_closed_state' => BuybackSetting::PUBLIC_CLOSED_HIDDEN,
        ]);

        $message = (new SellerDirectMessages())->message('buyback.contract.matched', self::event(self::SELLER_MAIN));

        $this->assertArrayNotHasKey('url', $message['embeds'][0]);
    }

    public function test_a_seller_seat_connector_cannot_place_is_skipped_without_a_trace(): void
    {
        Features::set(Features::SELLER_DMS, true, 1);
        $sender = new SellerDirectMessages();

        foreach ([self::STRANGER, self::UNLINKED_MAIN, self::GONE_MAIN, self::SELLER_OLD_ALT] as $issuer) {
            $sender->queue('buyback.contract.matched', self::event($issuer, ['contract_id' => self::CONTRACT + $issuer % 100]));
        }

        $this->assertSame(0, BuybackDirectMessage::count());
        $this->assertSame([], $this->bus->jobs);
        $this->assertSame([], FakeDiscordClient::$calls);
        $this->assertSame([], NoLog::$lines, 'nothing logged for them');
    }

    public function test_a_seller_who_takes_no_dms_is_refused_once_and_not_logged(): void
    {
        Features::set(Features::SELLER_DMS, true, 1);
        FakeDiscordClient::$failMessages = new FakeHttpError(403, ['message' => 'Cannot send messages to this user', 'code' => 50007]);

        (new SellerDirectMessages())->queue('buyback.contract.matched', self::event(self::SELLER_MAIN));
        $this->runJobs();

        $row = BuybackDirectMessage::sole();
        $this->assertSame(BuybackDirectMessage::STATUS_REFUSED, $row->status);
        $this->assertStringContainsString('does not take direct messages', $row->error);
        $this->assertSame([], NoLog::$lines);

        // A second run of the job finds it settled and asks Discord nothing.
        $calls = count(FakeDiscordClient::$calls);
        $this->runJobs(true);
        $this->assertCount($calls, FakeDiscordClient::$calls);
    }

    public function test_a_discord_outage_is_retried_and_logged_only_when_it_gives_up(): void
    {
        Features::set(Features::SELLER_DMS, true, 1);
        FakeDiscordClient::$failMessages = new FakeHttpError(502, ['message' => 'Bad Gateway']);
        (new SellerDirectMessages())->queue('buyback.contract.completed', self::event(self::SELLER_MAIN, ['status' => 'finished']));

        try {
            $this->runJobs();
            $this->fail('a failure worth trying again goes back to the queue');
        } catch (FakeHttpError $e) {
        }
        $row = BuybackDirectMessage::sole();
        $this->assertSame(BuybackDirectMessage::STATUS_FAILED, $row->status);
        $this->assertSame([], NoLog::$lines);

        $this->runJobs(true);
        $row->refresh();
        $this->assertSame(BuybackDirectMessage::STATUS_FAILED, $row->status);
        $this->assertSame(2, $row->attempts);
        $this->assertCount(1, NoLog::$lines);
        $this->assertSame('warning', NoLog::$lines[0]['level']);
        $this->assertStringNotContainsString(FakeDiscordClient::CHANNEL, NoLog::$lines[0]['message']);

        FakeDiscordClient::$failMessages = null;
        $this->runJobs(true);
        $this->assertSame(BuybackDirectMessage::STATUS_SENT, $row->refresh()->status, 'a later try still sends it');
    }

    public function test_switched_off_while_it_waited_it_is_skipped(): void
    {
        Features::set(Features::SELLER_DMS, true, 1);
        (new SellerDirectMessages())->queue('buyback.contract.matched', self::event(self::SELLER_MAIN));
        Features::set(Features::SELLER_DMS, false, 1);

        $this->runJobs();

        $this->assertSame(BuybackDirectMessage::STATUS_SKIPPED, BuybackDirectMessage::sole()->status);
        $this->assertSame([], FakeDiscordClient::$calls);
    }

    public function test_publishing_an_event_queues_the_message_beside_the_webhooks(): void
    {
        Features::set(Features::SELLER_DMS, true, 1);
        $discord = new ScriptedDispatcher();
        BuybackWebhook::create([
            'corporation_id' => self::CORP,
            'name' => 'buyback',
            'url' => 'https://discord.test/api/webhooks/buyback',
            'enabled' => true,
            'categories' => BuybackWebhook::ALL_CATEGORIES,
        ]);

        (new EventPublisher($discord))->publish('buyback.contract.flagged', self::event(self::SELLER_MAIN));

        $this->assertCount(1, $discord->posts);
        $this->assertSame('buyback.contract.flagged', BuybackDirectMessage::sole()->event_name);
        $this->assertCount(1, $this->bus->jobs);
    }

    public function test_a_seller_outside_seat_or_without_discord_gets_every_post_and_no_message_or_log_line(): void
    {
        Features::set(Features::SELLER_DMS, true, 1);
        BuybackSetting::sole()->update(['seller_dm_categories' => BuybackWebhook::SELLER_CATEGORIES]);
        BuybackWebhook::create([
            'corporation_id' => self::CORP,
            'name' => 'buyback',
            'url' => 'https://discord.test/api/webhooks/buyback',
            'enabled' => true,
            'categories' => BuybackWebhook::ALL_CATEGORIES,
            'seller_mention_categories' => BuybackWebhook::SELLER_CATEGORIES,
        ]);
        $events = [
            'buyback.contract.matched' => [],
            'buyback.contract.flagged' => [],
            'buyback.contract.unmatched' => ['matched' => false, 'appraisal_public_id' => null],
            'buyback.contract.nudge' => [],
            'buyback.contract.completed' => ['status' => 'finished'],
            'buyback.contract.cancelled' => ['status' => 'deleted'],
            'buyback.contract.expired' => ['status' => 'expired'],
        ];
        $discord = new ScriptedDispatcher();
        $publish = function (int $issuer) use ($discord, $events): void {
            foreach ($events as $eventName => $extra) {
                (new EventPublisher($discord))->publish($eventName, self::event($issuer, $extra + ['contract_id' => self::CONTRACT + $issuer % 1000]));
            }
        };

        // Selling needs no SeAT account, and a member need not link Discord.
        $publish(self::STRANGER);
        $publish(self::UNLINKED_MAIN);

        // SeAT Connector taken away under a seller it used to know.
        Schema::drop('seat_connector_users');
        $publish(self::SELLER_MAIN);

        $this->assertCount(3 * count($events), $discord->posts, 'every post still goes out');
        foreach ($discord->posts as $post) {
            $this->assertStringNotContainsString('<@', $post['body']['content'] ?? '', 'and pings nobody');
        }
        $this->assertSame(0, BuybackDirectMessage::count());
        $this->assertSame([], $this->bus->jobs);
        $this->assertSame([], FakeDiscordClient::$calls);
        $this->assertSame([], NoLog::$lines, 'nothing logged');
    }

    public function test_a_seller_who_unlinked_discord_while_it_waited_is_skipped_quietly(): void
    {
        Features::set(Features::SELLER_DMS, true, 1);
        (new SellerDirectMessages())->queue('buyback.contract.matched', self::event(self::SELLER_MAIN));
        DB::table('seat_connector_users')->where('user_id', self::SELLER)->delete();

        $this->runJobs(true);

        $this->assertSame(BuybackDirectMessage::STATUS_SKIPPED, BuybackDirectMessage::sole()->status);
        $this->assertSame([], FakeDiscordClient::$calls);
        $this->assertSame([], NoLog::$lines);
    }

    public function test_seller_pings_switched_off_post_without_the_mention(): void
    {
        $discord = new ScriptedDispatcher();
        BuybackWebhook::create([
            'corporation_id' => self::CORP,
            'name' => 'buyback',
            'url' => 'https://discord.test/api/webhooks/buyback',
            'enabled' => true,
            'categories' => BuybackWebhook::ALL_CATEGORIES,
            'seller_mention_categories' => [BuybackWebhook::CATEGORY_CONTRACT_MATCHED],
        ]);

        $discord->dispatch('buyback.contract.matched', self::event(self::SELLER_MAIN));
        $this->assertSame('<@' . self::SELLER_DISCORD . '>', $discord->posts[0]['body']['content']);

        Features::set(Features::SELLER_PINGS, false, 1);
        $discord->dispatch('buyback.contract.matched', self::event(self::SELLER_MAIN, ['contract_id' => self::CONTRACT + 1]));
        $this->assertArrayNotHasKey('content', $discord->posts[1]['body']);
        $this->assertSame(
            [BuybackWebhook::CATEGORY_CONTRACT_MATCHED],
            BuybackWebhook::sole()->seller_mention_categories,
            'the webhook keeps its ticks'
        );
    }

    public function test_a_programme_only_messages_on_contract_categories(): void
    {
        $setting = BuybackSetting::sole();
        $setting->update(['seller_dm_categories' => [BuybackWebhook::CATEGORY_PRICE_PROVIDER, BuybackWebhook::CATEGORY_CONTRACT_NUDGE]]);

        $this->assertFalse($setting->dmsSellerFor(BuybackWebhook::CATEGORY_PRICE_PROVIDER));
        $this->assertTrue($setting->dmsSellerFor(BuybackWebhook::CATEGORY_CONTRACT_NUDGE));
        $this->assertFalse($setting->dmsSellerFor(BuybackWebhook::CATEGORY_CONTRACT_MATCHED));
    }

    public function test_before_the_migration_every_feature_keeps_its_default(): void
    {
        Schema::drop('buyback_manager_features');
        Features::forget();

        $this->assertFalse(Features::switchedOn(Features::SELLER_DMS));
        $this->assertTrue(Features::switchedOn(Features::SELLER_PINGS));
        $this->assertTrue(Features::switchedOn(Features::OPEN_IN_GAME));
        $this->assertFalse(Features::switchedOn('no-such-feature'));
        $this->assertSame([], Features::rows());
    }

    public function test_the_migration_runs_again_on_a_part_migrated_install(): void
    {
        $migration = new \AddFeaturesAndSellerDmsToBuybackManager();
        $migration->up();

        $this->assertTrue(Schema::hasTable('buyback_manager_features'));
        $this->assertTrue(Schema::hasTable('buyback_manager_direct_messages'));
        $this->assertTrue(Schema::hasColumn('buyback_manager_settings', 'seller_dm_categories'));
        $this->assertNull(BuybackSetting::create(['corporation_id' => 98000002])->refresh()->seller_dm_categories, 'a programme starts with no events ticked');
    }
}

/** Discord's answer to a failed call, as Guzzle reports it. */
final class FakeHttpError extends \RuntimeException
{
    public function __construct(private int $status, private array $body)
    {
        parent::__construct('Client error: POST https://discord.com/api/v6/channels/' . FakeDiscordClient::CHANNEL . '/messages resulted in ' . $status);
    }

    public function getResponse(): object
    {
        return new class ($this->status, $this->body) {
            public function __construct(private int $status, private array $body)
            {
            }

            public function getStatusCode(): int
            {
                return $this->status;
            }

            public function getBody(): string
            {
                return json_encode($this->body);
            }
        };
    }
}

/** SeAT Connector's Discord client: set up or not, recording each call. */
final class FakeDiscordClient
{
    public const CHANNEL = '444444444444444444';

    public static bool $configured = true;

    public static ?\Throwable $failMessages = null;

    /** @var array<int, array{0: string, 1: string, 2: array}> */
    public static array $calls = [];

    public static function reset(): void
    {
        self::$configured = true;
        self::$failMessages = null;
        self::$calls = [];
    }

    public static function getInstance(): self
    {
        if (! self::$configured) {
            throw new \RuntimeException('The Driver has not been configured yet.');
        }

        return new self();
    }

    public function sendCall(string $method, string $endpoint, array $arguments = [])
    {
        self::$calls[] = [$method, $endpoint, $arguments];

        if ($endpoint === 'users/@me/channels') {
            return ['id' => self::CHANNEL, 'type' => 1];
        }
        if (self::$failMessages !== null) {
            throw self::$failMessages;
        }

        return ['id' => '555555555555555555'];
    }
}
