<?php

namespace BuybackManager\Tests\Unit;

use BuybackManager\Tests\Sqlite;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

class LocationOwnerMigrationTest extends TestCase
{
    private const MIGRATION = __DIR__ . '/../../src/Database/migrations/2026_11_01_000020_add_structure_owner_to_buyback_manager_location_rules.php';

    protected function tearDown(): void
    {
        Sqlite::close();
    }

    private function indexes(): array
    {
        return collect(DB::select('PRAGMA index_list(buyback_manager_location_rules)'))->pluck('name')->sort()->values()->all();
    }

    public function testEveryRuleKeepsWorkingAndAPlaceTakesAPlainAndAnOwnersRule(): void
    {
        Sqlite::migrate('000001', '000003');
        DB::table('buyback_manager_location_rules')->insert(['setting_id' => 1, 'location_type' => 'system', 'location_id' => 30000798, 'haul_fee_per_m3' => 250]);

        require_once self::MIGRATION;
        (new \AddStructureOwnerToBuybackManagerLocationRules())->up();
        (new \AddStructureOwnerToBuybackManagerLocationRules())->up();

        $this->assertSame(0, (int) DB::table('buyback_manager_location_rules')->value('owner_corporation_id'));
        $this->assertSame(['bb_loc_rule_owner_unique'], $this->indexes());

        DB::table('buyback_manager_location_rules')->insert(['setting_id' => 1, 'location_type' => 'system', 'location_id' => 30000798, 'owner_corporation_id' => 144534752]);
        $this->assertSame(2, DB::table('buyback_manager_location_rules')->count());

        $this->expectException(QueryException::class);
        DB::table('buyback_manager_location_rules')->insert(['setting_id' => 1, 'location_type' => 'system', 'location_id' => 30000798, 'owner_corporation_id' => 144534752]);
    }

    public function testRollingBackLeavesOnlyThePlainRules(): void
    {
        Sqlite::migrate('000001', '000003', '000020');
        DB::table('buyback_manager_location_rules')->insert([
            ['setting_id' => 1, 'location_type' => 'system', 'location_id' => 30000798, 'owner_corporation_id' => 0],
            ['setting_id' => 1, 'location_type' => 'system', 'location_id' => 30000798, 'owner_corporation_id' => 144534752],
            ['setting_id' => 1, 'location_type' => 'anywhere', 'location_id' => 0, 'owner_corporation_id' => 144534752],
        ]);

        (new \AddStructureOwnerToBuybackManagerLocationRules())->down();

        $this->assertFalse(Schema::hasColumn('buyback_manager_location_rules', 'owner_corporation_id'));
        $this->assertFalse(Schema::hasColumn('buyback_manager_location_rules', 'owner_name'));
        $this->assertSame(['bb_loc_rule_unique'], $this->indexes());
        $this->assertSame(1, DB::table('buyback_manager_location_rules')->count());
    }
}
