<?php

namespace BuybackManager\Tests\Unit;

use BuybackManager\Models\BuybackContract;
use BuybackManager\Services\MyBuybacks;
use BuybackManager\Tests\Sqlite;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

/**
 * A member's own figures, from the plugin's contracts table and a stand-in
 * for SeAT's refresh_tokens.
 */
class MyBuybacksTest extends TestCase
{
    private const MEMBER = 10;
    private const MAIN = 90000001;
    private const ALT = 90000002;
    /** Its token lapsed, but it is still the member's character. */
    private const LAPSED = 90000003;
    private const SOMEONE_ELSE = 90000009;

    private int $contractId = 300000000;

    protected function setUp(): void
    {
        Sqlite::migrate();
        Carbon::setTestNow('2026-12-15 12:00:00');

        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->unsignedBigInteger('character_id')->primary();
            $table->unsignedInteger('user_id');
            $table->timestamp('deleted_at')->nullable();
        });
        DB::table('refresh_tokens')->insert([
            ['character_id' => self::MAIN, 'user_id' => self::MEMBER, 'deleted_at' => null],
            ['character_id' => self::ALT, 'user_id' => self::MEMBER, 'deleted_at' => null],
            ['character_id' => self::LAPSED, 'user_id' => self::MEMBER, 'deleted_at' => '2026-11-01 00:00:00'],
            ['character_id' => self::SOMEONE_ELSE, 'user_id' => 11, 'deleted_at' => null],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Sqlite::close();
    }

    private function contract(int $issuer, string $status, ?string $completed, float $price, array $extra = []): BuybackContract
    {
        return BuybackContract::create($extra + [
            'contract_id' => ++$this->contractId,
            'corporation_id' => 98000001,
            'issuer_id' => $issuer,
            'appraisal_id' => 1,
            'quoted_key' => 'bb-k3y' . $this->contractId,
            'status' => $status,
            'total_value' => $price - 1000000,
            'asked_price' => $price,
            'total_volume' => 100.0,
            'items_count' => 1,
            'issued_date' => '2026-01-01 00:00:00',
            'completed_date' => $completed,
        ]);
    }

    public function test_every_character_on_the_account_counts_and_nobody_elses(): void
    {
        $this->assertSame([self::MAIN, self::ALT, self::LAPSED], MyBuybacks::characterIds(self::MEMBER));
        $this->assertSame([], MyBuybacks::characterIds(99));
    }

    public function test_sold_is_what_the_accepted_contracts_paid(): void
    {
        $this->contract(self::MAIN, 'finished', '2026-12-03 10:00:00', 50000000);
        $this->contract(self::ALT, 'finished_issuer', '2026-11-20 10:00:00', 20000000);
        $this->contract(self::LAPSED, 'finished_contractor', '2025-11-30 10:00:00', 5000000, ['total_volume' => 40.0]);
        // Waiting, gone, unmatched or someone else's: none of it is sold.
        $this->contract(self::MAIN, 'outstanding', null, 7000000);
        $this->contract(self::ALT, 'outstanding', null, 9000000, ['expired_at' => '2026-12-10 00:00:00']);
        $this->contract(self::MAIN, 'cancelled', null, 3000000);
        $this->contract(self::MAIN, 'finished', '2026-12-04 10:00:00', 8000000, ['appraisal_id' => null, 'total_value' => 0]);
        $this->contract(self::SOMEONE_ELSE, 'finished', '2026-12-04 10:00:00', 99000000);

        $summary = MyBuybacks::summary(MyBuybacks::characterIds(self::MEMBER));

        $this->assertSame(['count' => 3, 'isk' => 75000000.0, 'volume' => 240.0], $summary['sold']);
        $this->assertSame(['count' => 1, 'isk' => 50000000.0], $summary['this_month']);
        $this->assertSame(['count' => 1, 'isk' => 7000000.0], $summary['waiting'], 'an expired contract is no longer waiting');

        $this->assertCount(MyBuybacks::MONTHS, $summary['months']);
        $this->assertSame(['2026-01', '2026-12'], [array_key_first($summary['months']), array_key_last($summary['months'])]);
        $this->assertSame(['label' => 'Dec 2026', 'count' => 1, 'isk' => 50000000.0], $summary['months']['2026-12']);
        $this->assertSame(['label' => 'Nov 2026', 'count' => 1, 'isk' => 20000000.0], $summary['months']['2026-11']);
        $this->assertSame(2, array_sum(array_column($summary['months'], 'count')), 'a sale thirteen months back counts all time, not in the year');
    }

    public function test_a_member_with_no_characters_sees_nothing(): void
    {
        $this->contract(self::SOMEONE_ELSE, 'finished', '2026-12-04 10:00:00', 99000000);

        $summary = MyBuybacks::summary([]);

        $this->assertSame(['count' => 0, 'isk' => 0.0, 'volume' => 0.0], $summary['sold']);
        $this->assertSame(0, array_sum(array_column($summary['months'], 'count')));
    }
}
