<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Location rules that ask who owns the structure. A region, constellation or
 * system rule with an owner covers only that corporation's structures inside
 * it, and the new `anywhere` type covers that corporation's structures
 * wherever they are. NPC stations never have an owner, so they never match.
 *
 * `owner_corporation_id` is 0 for no owner rather than NULL: MySQL treats
 * every NULL as distinct, which would let the unique index take the same
 * rule twice. Every rule saved before this keeps 0 and works as it did.
 */
class AddStructureOwnerToBuybackManagerLocationRules extends Migration
{
    private const TABLE = 'buyback_manager_location_rules';

    public function up(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        $addOwner = ! Schema::hasColumn(self::TABLE, 'owner_corporation_id');
        $addName = ! Schema::hasColumn(self::TABLE, 'owner_name');

        if ($addOwner || $addName) {
            Schema::table(self::TABLE, function (Blueprint $table) use ($addOwner, $addName) {
                if ($addOwner) {
                    $table->unsignedBigInteger('owner_corporation_id')->default(0)->after('location_id');
                }
                if ($addName) {
                    $table->string('owner_name')->nullable()->after('owner_corporation_id');
                }
            });
        }

        // The wider index goes on before the old one comes off, so the table
        // is never without one.
        if (! $this->hasIndex('bb_loc_rule_owner_unique')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->unique(['setting_id', 'location_type', 'location_id', 'owner_corporation_id'], 'bb_loc_rule_owner_unique');
            });
        }

        if ($this->hasIndex('bb_loc_rule_unique')) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropUnique('bb_loc_rule_unique'));
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::TABLE) || ! Schema::hasColumn(self::TABLE, 'owner_corporation_id')) {
            return;
        }

        // Without an owner these would be duplicates of a plain rule, or an
        // anywhere rule that covers everything.
        DB::table(self::TABLE)
            ->where('owner_corporation_id', '<>', 0)
            ->orWhere('location_type', 'anywhere')
            ->delete();

        if (! $this->hasIndex('bb_loc_rule_unique')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->unique(['setting_id', 'location_type', 'location_id'], 'bb_loc_rule_unique');
            });
        }

        if ($this->hasIndex('bb_loc_rule_owner_unique')) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropUnique('bb_loc_rule_owner_unique'));
        }

        foreach (['owner_name', 'owner_corporation_id'] as $column) {
            if (Schema::hasColumn(self::TABLE, $column)) {
                Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }

    private function hasIndex(string $index): bool
    {
        // The plugin's tests run these migrations on SQLite, which has no
        // information_schema.
        if (DB::getDriverName() === 'sqlite') {
            return collect(DB::select('PRAGMA index_list(' . self::TABLE . ')'))->contains('name', $index);
        }

        return DB::table('information_schema.STATISTICS')
            ->where('TABLE_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', self::TABLE)
            ->where('INDEX_NAME', $index)
            ->exists();
    }
}
