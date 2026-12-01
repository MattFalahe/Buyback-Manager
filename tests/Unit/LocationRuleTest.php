<?php

namespace BuybackManager\Tests\Unit;

use BuybackManager\Models\BuybackLocationRule;
use BuybackManager\Models\BuybackSetting;
use BuybackManager\Services\LocationResolver;
use BuybackManager\Tests\Sqlite;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

class LocationRuleTest extends TestCase
{
    private const JITA_44 = 60003760;
    private const JITA = 30000142;
    private const KIMOTORO = 20000020;
    private const THE_FORGE = 10000002;
    private const AMARR_VIII = 60008494;
    private const DOMAIN = 10000043;

    /** A citadel SeAT knows, in Jita. */
    private const KNOWN_CITADEL = 1035466617946;

    /** A citadel no SeAT character has docked in, so universe_structures has no row. */
    private const UNKNOWN_CITADEL = 1043661023026;

    private BuybackSetting $setting;

    protected function setUp(): void
    {
        Sqlite::migrate('000001', '000003', '000016', '000017', '000020');
        $this->setting = BuybackSetting::create(['corporation_id' => 98000001, 'enabled' => true, 'target_type' => BuybackSetting::TARGET_MY_CORP]);
    }

    protected function tearDown(): void
    {
        Sqlite::close();
    }

    private function sde(): void
    {
        Schema::create('mapDenormalize', function (Blueprint $table) {
            $table->unsignedBigInteger('itemID')->primary();
            $table->unsignedInteger('groupID');
            $table->unsignedInteger('solarSystemID')->nullable();
            $table->unsignedInteger('constellationID')->nullable();
            $table->unsignedInteger('regionID')->nullable();
        });
        DB::table('mapDenormalize')->insert([
            ['itemID' => self::JITA_44, 'groupID' => 15, 'solarSystemID' => self::JITA, 'constellationID' => self::KIMOTORO, 'regionID' => self::THE_FORGE],
            ['itemID' => self::JITA, 'groupID' => 5, 'solarSystemID' => null, 'constellationID' => self::KIMOTORO, 'regionID' => self::THE_FORGE],
            ['itemID' => self::AMARR_VIII, 'groupID' => 15, 'solarSystemID' => 30002187, 'constellationID' => 20000322, 'regionID' => self::DOMAIN],
        ]);

        Schema::create('universe_structures', function (Blueprint $table) {
            $table->unsignedBigInteger('structure_id')->primary();
            $table->string('name')->nullable();
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->unsignedInteger('solar_system_id')->nullable();
            $table->unsignedInteger('type_id')->nullable();
        });
        DB::table('universe_structures')->insert(['structure_id' => self::KNOWN_CITADEL, 'solar_system_id' => self::JITA]);

        Schema::create('corporation_structures', function (Blueprint $table) {
            $table->unsignedBigInteger('corporation_id');
            $table->unsignedBigInteger('structure_id');
            $table->unsignedInteger('system_id');
            $table->unsignedInteger('type_id');
            $table->primary(['corporation_id', 'structure_id']);
        });
    }

    private const MINC = 144534752;
    private const FART = 1344654522;
    private const COSIV = 98664079;

    private const THREE_AE = 30000798;
    // Stand-ins: only that 3AE-CP sits apart from Jita matters here.
    private const THREE_AE_CONSTELLATION = 20000117;
    private const THREE_AE_REGION = 10000010;

    /** MINC's, on its own list. The corporation list leaves the recorded owner empty. */
    private const BLEEDING_STAR = 1049895420453;
    /** MINC's, on its own list, with the same owner recorded. */
    private const T2_FUEL = 1050059395887;
    /** Named for MINC, owned by .FART, which has no list in SeAT. */
    private const FART_REPRO = 1050452802698;
    /** On MINC's list, never docked in, so SeAT cannot place it. */
    private const MINC_UNPLACED = 1050999999999;
    private const COSIV_CITADEL = 1040000000004;

    /**
     * 3AE-CP as dev has it: MINC's structures on MINC's own list, .FART's
     * known only from the owner a character's lookup recorded, and a COSIV
     * citadel on COSIV's list.
     */
    private function owners(): void
    {
        $this->sde();
        DB::table('mapDenormalize')->insert(['itemID' => self::THREE_AE, 'groupID' => 5, 'solarSystemID' => null, 'constellationID' => self::THREE_AE_CONSTELLATION, 'regionID' => self::THREE_AE_REGION]);

        DB::table('universe_structures')->insert([
            ['structure_id' => self::BLEEDING_STAR, 'name' => '3AE-CP - Bleeding Star Tea Society', 'owner_id' => null, 'solar_system_id' => self::THREE_AE, 'type_id' => 35834],
            ['structure_id' => self::T2_FUEL, 'name' => '3AE-CP - T2 Structure and Fuel Blocks', 'owner_id' => self::MINC, 'solar_system_id' => self::THREE_AE, 'type_id' => 35826],
            ['structure_id' => self::FART_REPRO, 'name' => '3AE-CP - T2 Reprocessing - MINC', 'owner_id' => self::FART, 'solar_system_id' => self::THREE_AE, 'type_id' => 35836],
            ['structure_id' => self::COSIV_CITADEL, 'name' => '3AE-CP - COSIV', 'owner_id' => null, 'solar_system_id' => self::THREE_AE, 'type_id' => 35832],
        ]);
        DB::table('corporation_structures')->insert([
            ['corporation_id' => self::MINC, 'structure_id' => self::BLEEDING_STAR, 'system_id' => self::THREE_AE, 'type_id' => 35834],
            ['corporation_id' => self::MINC, 'structure_id' => self::T2_FUEL, 'system_id' => self::THREE_AE, 'type_id' => 35826],
            ['corporation_id' => self::MINC, 'structure_id' => self::MINC_UNPLACED, 'system_id' => 30000799, 'type_id' => 35832],
            ['corporation_id' => self::MINC, 'structure_id' => self::KNOWN_CITADEL, 'system_id' => self::JITA, 'type_id' => 35832],
            ['corporation_id' => self::COSIV, 'structure_id' => self::COSIV_CITADEL, 'system_id' => self::THREE_AE, 'type_id' => 35832],
        ]);
    }

    private function allowOwned(string $type, int $id, int $owner, ?float $perM3 = null): void
    {
        BuybackLocationRule::create(['setting_id' => $this->setting->id, 'location_type' => $type, 'location_id' => $id, 'owner_corporation_id' => $owner, 'haul_fee_per_m3' => $perM3]);
    }

    private function allow(string $type, int $id): void
    {
        BuybackLocationRule::create(['setting_id' => $this->setting->id, 'location_type' => $type, 'location_id' => $id]);
    }

    private function allowed(int $locationId): bool
    {
        return (new LocationResolver())->isAllowed($locationId, $this->setting);
    }

    public function test_with_no_rules_anywhere_is_accepted(): void
    {
        $this->assertTrue($this->allowed(self::UNKNOWN_CITADEL));
    }

    public function test_a_region_or_system_rule_covers_the_stations_and_citadels_inside_it(): void
    {
        $this->sde();
        $this->allow(BuybackLocationRule::TYPE_REGION, self::THE_FORGE);

        $this->assertTrue($this->allowed(self::JITA_44));
        $this->assertTrue($this->allowed(self::KNOWN_CITADEL));
        $this->assertFalse($this->allowed(self::AMARR_VIII));
        $this->assertFalse($this->allowed(self::UNKNOWN_CITADEL), 'a citadel SeAT cannot place cannot be proven inside the region');
    }

    public function test_a_citadel_seat_has_no_record_of_matches_its_own_rule(): void
    {
        $this->sde();
        $this->allow(BuybackLocationRule::TYPE_STRUCTURE, self::UNKNOWN_CITADEL);

        $this->assertTrue($this->allowed(self::UNKNOWN_CITADEL));
        $this->assertFalse($this->allowed(self::KNOWN_CITADEL));
    }

    public function test_a_named_station_matches_even_without_the_sde_and_nothing_else_does(): void
    {
        // No mapDenormalize at all: every lookup fails.
        $this->allow(BuybackLocationRule::TYPE_STATION, self::JITA_44);
        $this->allow(BuybackLocationRule::TYPE_REGION, self::DOMAIN);

        $this->assertTrue($this->allowed(self::JITA_44));
        $this->assertFalse($this->allowed(self::AMARR_VIII));
    }

    public function test_a_station_rule_is_only_that_station(): void
    {
        $this->sde();
        $this->allow(BuybackLocationRule::TYPE_STATION, self::JITA_44);

        $this->assertFalse($this->allowed(self::KNOWN_CITADEL), 'a citadel in the same system');
        $this->assertFalse($this->allowed(self::JITA), 'the system itself');
    }

    private function fee(string $type, int $id, ?float $perM3): void
    {
        BuybackLocationRule::create(['setting_id' => $this->setting->id, 'location_type' => $type, 'location_id' => $id, 'haul_fee_per_m3' => $perM3]);
    }

    private function feeAt(int $locationId): float
    {
        return (new LocationResolver())->haulFeePerM3($locationId, $this->setting);
    }

    public function test_the_narrowest_rule_a_contract_falls_under_sets_its_haul_fee(): void
    {
        $this->sde();
        $this->fee(BuybackLocationRule::TYPE_REGION, self::THE_FORGE, 400);
        $this->fee(BuybackLocationRule::TYPE_SYSTEM, self::JITA, 150);
        $this->fee(BuybackLocationRule::TYPE_STATION, self::JITA_44, null);

        $this->assertSame(0.0, $this->feeAt(self::JITA_44), 'the station has no fee of its own');
        $this->assertSame(150.0, $this->feeAt(self::KNOWN_CITADEL), 'a citadel in Jita pays the system fee');
        $this->assertSame(0.0, $this->feeAt(self::AMARR_VIII), 'outside every rule');
    }

    public function test_a_region_fee_covers_everything_in_it_without_a_narrower_rule(): void
    {
        $this->sde();
        $this->fee(BuybackLocationRule::TYPE_REGION, self::THE_FORGE, 400);
        $this->fee(BuybackLocationRule::TYPE_REGION, self::DOMAIN, null);

        $this->assertSame(400.0, $this->feeAt(self::JITA_44));
        $this->assertSame(0.0, $this->feeAt(self::AMARR_VIII));
        $this->assertTrue($this->allowed(self::AMARR_VIII));
    }

    public function test_an_owners_system_rule_takes_only_that_corporations_structures_there(): void
    {
        $this->owners();
        $this->allowOwned(BuybackLocationRule::TYPE_SYSTEM, self::THREE_AE, self::MINC);

        $this->assertTrue($this->allowed(self::BLEEDING_STAR), 'on MINC\'s list, with no owner recorded');
        $this->assertTrue($this->allowed(self::T2_FUEL));
        $this->assertFalse($this->allowed(self::FART_REPRO), 'named for MINC, owned by .FART');
        $this->assertFalse($this->allowed(self::COSIV_CITADEL));
        $this->assertFalse($this->allowed(self::KNOWN_CITADEL), 'MINC\'s, but in Jita');
    }

    public function test_an_npc_station_never_matches_an_owner(): void
    {
        $this->owners();
        $this->allowOwned(BuybackLocationRule::TYPE_SYSTEM, self::JITA, self::MINC);
        $this->allowOwned(BuybackLocationRule::TYPE_ANYWHERE, 0, self::MINC);

        $this->assertFalse($this->allowed(self::JITA_44));
        $this->assertTrue($this->allowed(self::KNOWN_CITADEL));
    }

    public function test_a_corporations_own_list_beats_the_owner_a_lookup_recorded(): void
    {
        $this->owners();
        $taken = 1040000000001;
        $gone = 1040000000002;
        DB::table('universe_structures')->insert([
            ['structure_id' => $taken, 'owner_id' => self::MINC, 'solar_system_id' => self::THREE_AE],
            ['structure_id' => $gone, 'owner_id' => self::MINC, 'solar_system_id' => self::THREE_AE],
        ]);
        DB::table('corporation_structures')->insert(['corporation_id' => self::COSIV, 'structure_id' => $taken, 'system_id' => self::THREE_AE, 'type_id' => 35832]);

        $resolver = new LocationResolver();
        $this->assertFalse($resolver->ownedBy($taken, self::MINC), 'recorded as MINC\'s, on COSIV\'s list now');
        $this->assertTrue($resolver->ownedBy($taken, self::COSIV));
        $this->assertFalse($resolver->ownedBy($gone, self::MINC), 'recorded as MINC\'s, missing from MINC\'s list');

        $this->allowOwned(BuybackLocationRule::TYPE_SYSTEM, self::THREE_AE, self::MINC);
        $this->assertFalse($this->allowed($taken));
        $this->assertFalse($this->allowed($gone));
    }

    public function test_without_a_list_the_recorded_owner_decides_and_an_unknown_owner_is_outside(): void
    {
        $this->owners();
        $unknown = 1040000000003;
        DB::table('universe_structures')->insert(['structure_id' => $unknown, 'owner_id' => null, 'solar_system_id' => self::THREE_AE]);
        $this->allowOwned(BuybackLocationRule::TYPE_SYSTEM, self::THREE_AE, self::FART);

        $sold = 1040000000006;
        DB::table('universe_structures')->insert(['structure_id' => $sold, 'owner_id' => self::FART, 'solar_system_id' => self::THREE_AE]);
        DB::table('corporation_structures')->insert(['corporation_id' => self::COSIV, 'structure_id' => $sold, 'system_id' => self::THREE_AE, 'type_id' => 35832]);

        $this->assertTrue($this->allowed(self::FART_REPRO));
        $this->assertFalse($this->allowed($sold), 'recorded as .FART\'s, on COSIV\'s list now');
        $this->assertNull((new LocationResolver())->ownedBy($unknown, self::FART));
        $this->assertFalse($this->allowed($unknown), 'an owner SeAT cannot tell fails closed');
        $this->assertFalse($this->allowed(self::BLEEDING_STAR));
    }

    public function test_anywhere_takes_one_owners_structures_wherever_they_are(): void
    {
        $this->owners();
        $this->allowOwned(BuybackLocationRule::TYPE_ANYWHERE, 0, self::MINC);

        $this->assertTrue($this->allowed(self::BLEEDING_STAR));
        $this->assertTrue($this->allowed(self::KNOWN_CITADEL), 'in Jita');
        $this->assertTrue($this->allowed(self::MINC_UNPLACED), 'on MINC\'s list though SeAT cannot place it');
        $this->assertFalse($this->allowed(self::FART_REPRO));
        $this->assertFalse($this->allowed(self::JITA_44));
        $this->assertFalse($this->allowed(self::UNKNOWN_CITADEL));
    }

    public function test_an_owners_rule_sits_beside_the_plain_one_for_the_same_place_and_sets_the_fee_first(): void
    {
        $this->owners();
        $this->allowOwned(BuybackLocationRule::TYPE_SYSTEM, self::THREE_AE, self::MINC, 100);
        $this->fee(BuybackLocationRule::TYPE_SYSTEM, self::THREE_AE, 250);
        $this->allowOwned(BuybackLocationRule::TYPE_ANYWHERE, 0, self::MINC, 50);
        $this->fee(BuybackLocationRule::TYPE_STRUCTURE, self::FART_REPRO, 10);
        $this->fee(BuybackLocationRule::TYPE_REGION, self::THE_FORGE, 400);

        $this->assertSame(100.0, $this->feeAt(self::BLEEDING_STAR), 'MINC\'s in 3AE-CP');
        $this->assertSame(250.0, $this->feeAt(self::COSIV_CITADEL), 'someone else\'s in 3AE-CP');
        $this->assertSame(10.0, $this->feeAt(self::FART_REPRO), 'its own entry first');
        $this->assertSame(400.0, $this->feeAt(self::KNOWN_CITADEL), 'MINC\'s in The Forge: the region is narrower than anywhere');
        $this->assertSame(50.0, $this->feeAt(self::MINC_UNPLACED));
    }

    public function test_an_owners_rule_reads_as_that_corporations_structures(): void
    {
        BuybackLocationRule::create(['setting_id' => $this->setting->id, 'location_type' => 'system', 'location_id' => self::THREE_AE, 'location_name' => '3AE-CP', 'owner_corporation_id' => self::MINC, 'owner_name' => 'Mercurialis Inc.']);
        BuybackLocationRule::create(['setting_id' => $this->setting->id, 'location_type' => 'system', 'location_id' => self::THREE_AE, 'location_name' => '3AE-CP']);
        BuybackLocationRule::create(['setting_id' => $this->setting->id, 'location_type' => 'anywhere', 'location_id' => 0, 'owner_corporation_id' => self::FART, 'owner_name' => 'DJ\'s Retirement Fund', 'haul_fee_per_m3' => 75]);

        $this->assertSame([
            'any DJ\'s Retirement Fund structure, haul fee 75 ISK/m3',
            '3AE-CP (system)',
            'Mercurialis Inc. structures in 3AE-CP (system)',
        ], $this->setting->allowedLocationLabels());
    }

    public function test_structures_in_a_system_come_from_both_sources_with_the_listed_owner(): void
    {
        $this->owners();
        Schema::create('corporation_infos', function (Blueprint $table) {
            $table->unsignedBigInteger('corporation_id')->primary();
            $table->string('name');
            $table->string('ticker');
        });
        DB::table('corporation_infos')->insert([
            ['corporation_id' => self::MINC, 'name' => 'Mercurialis Inc.', 'ticker' => 'MINC'],
            ['corporation_id' => self::FART, 'name' => 'DJ\'s Retirement Fund', 'ticker' => '.FART'],
        ]);
        $listedOnly = 1040000000005;
        DB::table('corporation_structures')->insert(['corporation_id' => self::MINC, 'structure_id' => $listedOnly, 'system_id' => self::THREE_AE, 'type_id' => 35825]);

        $found = collect((new LocationResolver())->structuresInSystem(self::THREE_AE))->keyBy('id');

        $this->assertSame([self::BLEEDING_STAR, self::COSIV_CITADEL, self::FART_REPRO, self::T2_FUEL, $listedOnly], $found->keys()->all());
        $this->assertSame('MINC', $found[self::BLEEDING_STAR]['owner_ticker'], 'from MINC\'s list, nothing recorded');
        $this->assertSame('.FART', $found[self::FART_REPRO]['owner_ticker']);
        $this->assertSame(self::COSIV, $found[self::COSIV_CITADEL]['owner_id']);
        $this->assertNull($found[self::COSIV_CITADEL]['owner_name'], 'a corporation SeAT has no record of');
        $this->assertSame('Structure #' . $listedOnly, $found[$listedOnly]['name']);
        $this->assertNull($found[$listedOnly]['type'], 'no invTypes here');
    }
}
