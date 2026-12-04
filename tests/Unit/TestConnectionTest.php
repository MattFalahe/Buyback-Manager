<?php

namespace BuybackManager\Tests\Unit;

use BuybackManager\Http\Controllers\SettingsController;
use BuybackManager\Models\BuybackSetting;
use BuybackManager\Models\BuybackSubscribedType;
use BuybackManager\Services\Pricing\PriceProviderService;
use BuybackManager\Tests\RecordingManagerCore;
use BuybackManager\Tests\Sqlite;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

/**
 * The Settings form's Test Connection, through the real price service with
 * Manager Core's bridge scripted. Manager Core holds prices only for what a
 * plugin subscribed, so a test that asks it for Tritanium alone found a
 * working link with nothing to show.
 */
class TestConnectionTest extends TestCase
{
    private const VELDSPAR = 1230;
    private const SCORDITE = 1228;

    private RecordingManagerCore $mc;

    /** @var array<int, array{buy: array, sell: array}> what Manager Core holds at Jita */
    private array $held = [];

    protected function setUp(): void
    {
        Sqlite::migrate('000009');
        Carbon::setTestNow('2026-12-03 12:00:00');

        Schema::create('invTypes', function (Blueprint $table) {
            $table->unsignedInteger('typeID')->primary();
            $table->string('typeName');
        });
        DB::table('invTypes')->insert([
            ['typeID' => 34, 'typeName' => 'Tritanium'],
            ['typeID' => self::VELDSPAR, 'typeName' => 'Veldspar'],
            ['typeID' => self::SCORDITE, 'typeName' => 'Scordite'],
        ]);

        $this->mc = new RecordingManagerCore();
        $this->mc->answers['pricing.getPrices'] = fn (array $typeIds) => array_intersect_key($this->held, array_flip($typeIds));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Sqlite::close();
    }

    private function hold(int $typeId, float $buy, float $sell, string $updatedAt = '2026-12-03 10:00:00'): void
    {
        $this->held[$typeId] = [
            'buy' => ['max' => $buy, 'updated_at' => $updatedAt],
            'sell' => ['min' => $sell, 'updated_at' => $updatedAt],
        ];
    }

    private function kept(int $typeId, string $market, string $subscribedAt, string $provider = ''): void
    {
        BuybackSubscribedType::create(['type_id' => $typeId, 'market' => $market, 'provider' => $provider, 'subscribed_at' => $subscribedAt]);
    }

    /** @return array{success: bool, status: string, message: string} */
    private function connection(string $provider = 'manager-core', ?PriceProviderService $prices = null, array $form = []): array
    {
        $controller = new class ($prices ?? $this->mc) extends SettingsController {
            public function run(string $provider, BuybackSetting $transient): array
            {
                return $this->providerTest($provider, $transient);
            }
        };

        return $controller->run($provider, new BuybackSetting($form + [
            'corporation_id' => 0,
            'enabled' => true,
            'price_provider' => $provider,
            'price_source' => 'jita',
            'manager_core_market' => 'jita',
            'fallback_to_jita' => false,
        ]));
    }

    public function test_through_a_provider_named_for_the_market_the_items_kept_through_it_are_read(): void
    {
        $this->mc->answers['pricing.listMarkets'] = [
            'jita' => ['key' => 'jita', 'name' => 'Jita', 'market_type' => 'hub', 'prices_own_place' => true, 'place_reason' => null,
                'providers' => ['janice' => ['label' => 'Janice', 'own' => false, 'available' => true, 'prices_place' => true, 'place_reason' => null]]],
        ];
        $this->mc->answers['pricing.getVariantPrices'] = $this->mc->answers['pricing.getPrices'];
        // A programme whose rules name only ores, kept through Janice: Manager
        // Core holds no Tritanium there.
        $this->kept(self::VELDSPAR, 'jita', '2026-12-01 23:52:41', 'janice');
        $this->kept(self::SCORDITE, 'jita', '2026-12-01 23:52:41');
        $this->hold(self::VELDSPAR, 12.5, 14.0);

        $this->assertSame(
            ['success' => true, 'status' => 'ok', 'message' => 'Veldspar at Jita (Janice): buy 12.50 ISK, sell 14.00 ISK'],
            $this->connection('manager-core', null, ['manager_core_provider' => 'janice'])
        );
        $this->assertSame([[[34, self::VELDSPAR], 'jita', 'janice', 'both']], $this->mc->callsTo('pricing.getVariantPrices'));
        $this->assertSame([], $this->mc->callsTo('pricing.getPrices'));
    }

    public function test_an_item_buyback_has_manager_core_keep_answers_when_it_holds_no_tritanium(): void
    {
        $this->kept(self::VELDSPAR, 'jita', '2026-12-01 09:00:00');
        $this->hold(self::VELDSPAR, 12.5, 14.0);

        $this->assertSame(
            ['success' => true, 'status' => 'ok', 'message' => 'Veldspar at Jita: buy 12.50 ISK, sell 14.00 ISK'],
            $this->connection()
        );
    }

    public function test_tritanium_is_still_shown_first_when_manager_core_holds_it(): void
    {
        $this->kept(self::VELDSPAR, 'jita', '2026-12-01 09:00:00');
        $this->hold(self::VELDSPAR, 12.5, 14.0);
        $this->hold(34, 4.1, 4.3);

        $this->assertSame('Tritanium at Jita: buy 4.10 ISK, sell 4.30 ISK', $this->connection()['message']);
    }

    public function test_one_read_asks_for_tritanium_and_the_oldest_kept_items_at_that_market_only(): void
    {
        foreach (range(1, PriceProviderService::TEST_KEPT_ITEMS + 5) as $i) {
            $this->kept(5000 + $i, 'jita', Carbon::parse('2026-11-01 00:00:00')->addHours($i)->toDateTimeString());
        }
        $this->kept(self::SCORDITE, 'amarr', '2026-10-01 00:00:00');
        $this->kept(self::VELDSPAR, 'jita', '2026-10-01 00:00:00', 'janice');
        $this->kept(34, 'jita', '2026-10-01 00:00:00');

        $this->connection();

        $reads = $this->mc->callsTo('pricing.getPrices');
        $this->assertCount(1, $reads);
        $expected = array_merge([34], range(5001, 5000 + PriceProviderService::TEST_KEPT_ITEMS));
        $this->assertSame([$expected, 'jita', 'both', 'buyback-manager'], $reads[0]);
        $this->assertSame([], $this->mc->callsTo('pricing.subscribeTypes'), 'a test changes nothing');
    }

    public function test_only_manager_core_reads_kept_items(): void
    {
        $this->kept(self::VELDSPAR, 'jita', '2026-12-01 09:00:00');

        $this->assertSame([34], $this->mc->testTypeIds('fuzzwork', 'jita'));
        $this->assertSame([34], $this->mc->testTypeIds('janice', 'jita'));
        $this->assertSame([34, self::VELDSPAR], $this->mc->testTypeIds('manager-core', 'jita'));
    }

    public function test_a_connected_manager_core_with_nothing_kept_is_a_note_not_a_failure(): void
    {
        $this->assertSame([
            'success' => true,
            'status' => 'note',
            'message' => 'Manager Core is connected, but holds no price at Jita for Buyback yet. Saving asks it to fetch the items your rules name, and each quote the items it prices.',
        ], $this->connection());
    }

    public function test_kept_items_without_a_price_yet_are_a_note_too(): void
    {
        $this->kept(self::VELDSPAR, 'jita', '2026-12-03 11:59:00');

        $this->assertSame([
            'success' => true,
            'status' => 'note',
            'message' => 'Manager Core is connected, but holds no price at Jita yet for the items Buyback asked it to keep there. They come in with its next price run.',
        ], $this->connection());
    }

    public function test_only_prices_too_old_to_use_mean_its_refresh_has_stopped(): void
    {
        $this->kept(self::VELDSPAR, 'jita', '2026-11-01 09:00:00');
        $this->hold(self::VELDSPAR, 12.5, 14.0, '2026-12-02 12:00:00');

        $this->assertSame([
            'success' => false,
            'status' => 'fail',
            'message' => 'Manager Core holds prices at Jita, but none from the last 8 hours. Check that its price refresh is running.',
        ], $this->connection());
    }

    public function test_a_manager_core_that_cannot_be_read_fails(): void
    {
        $this->mc->answers['pricing.getPrices'] = new \RuntimeException('bridge down');

        $this->assertSame(
            ['success' => false, 'status' => 'fail', 'message' => 'Manager Core did not answer: bridge down'],
            $this->connection()
        );
    }

    public function test_a_provider_that_answers_without_a_price_is_a_note(): void
    {
        $fuzzwork = new class extends RecordingManagerCore {
            public array $asked = [];

            protected function fetchFromFuzzwork(string $market, array $typeIds): array
            {
                $this->asked[] = $typeIds;

                return ['prices' => [], 'answered' => [], 'unanswered' => $typeIds, 'errors' => 0, 'error' => null];
            }
        };
        $this->kept(self::VELDSPAR, 'jita', '2026-12-01 09:00:00');

        $this->assertSame(
            ['success' => true, 'status' => 'note', 'message' => 'Fuzzwork answered, but had no Tritanium price at Jita.'],
            $this->connection('fuzzwork', $fuzzwork)
        );
        $this->assertSame([[34]], $fuzzwork->asked);
    }
}
