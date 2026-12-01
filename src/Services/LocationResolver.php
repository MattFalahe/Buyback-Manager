<?php

namespace BuybackManager\Services;

use BuybackManager\Models\BuybackLocationRule;
use BuybackManager\Models\BuybackSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Resolves an EVE location id (NPC station, citadel structure, or system)
 * to its {station/structure, system, constellation, region} hierarchy
 * using SeAT's SDE (mapDenormalize) + universe_structures, and decides
 * whether a contract location satisfies a corp's buyback location rules.
 *
 * mapDenormalize covers NPC stations (groupID 15), systems (5),
 * constellations (4) and regions (3) with their parent ids. Citadels are
 * not in the SDE, so they resolve via universe_structures -> solar system
 * -> mapDenormalize. Who owns a citadel comes from corporation_structures,
 * or failing that universe_structures.owner_id.
 */
class LocationResolver
{
    private const GROUP_REGION = 3;
    private const GROUP_CONSTELLATION = 4;
    private const GROUP_SYSTEM = 5;
    private const GROUP_STATION = 15;

    /**
     * @return array{station_id:?int, structure_id:?int, system_id:?int, constellation_id:?int, region_id:?int}|null
     */
    public function resolve(int $locationId): ?array
    {
        if ($locationId <= 0) {
            return null;
        }

        // NPC station / system / celestial: present in mapDenormalize.
        $row = DB::table('mapDenormalize')
            ->where('itemID', $locationId)
            ->first(['groupID', 'solarSystemID', 'constellationID', 'regionID']);

        if ($row) {
            $groupId = (int) $row->groupID;
            $systemId = $row->solarSystemID ? (int) $row->solarSystemID : ($groupId === self::GROUP_SYSTEM ? $locationId : null);

            return [
                'station_id' => $groupId === self::GROUP_STATION ? $locationId : null,
                'structure_id' => null,
                'system_id' => $systemId,
                'constellation_id' => $row->constellationID ? (int) $row->constellationID : null,
                'region_id' => $row->regionID ? (int) $row->regionID : null,
            ];
        }

        // Citadel / player structure: resolve via universe_structures.
        $struct = DB::table('universe_structures')
            ->where('structure_id', $locationId)
            ->first(['solar_system_id']);

        if ($struct && $struct->solar_system_id) {
            $sys = DB::table('mapDenormalize')
                ->where('itemID', (int) $struct->solar_system_id)
                ->first(['constellationID', 'regionID']);

            return [
                'station_id' => null,
                'structure_id' => $locationId,
                'system_id' => (int) $struct->solar_system_id,
                'constellation_id' => $sys && $sys->constellationID ? (int) $sys->constellationID : null,
                'region_id' => $sys && $sys->regionID ? (int) $sys->regionID : null,
            ];
        }

        return null;
    }

    /**
     * Is a contract at $locationId allowed under this setting's location
     * rules? No rules = unrestricted (true). A station or structure named in
     * the rules matches by its id alone. Anything else has to be placed from
     * SeAT's data, and a location it cannot place cannot be proven in-scope,
     * so it is rejected.
     */
    public function isAllowed(int $locationId, BuybackSetting $setting): bool
    {
        return ! $setting->locationRules()->exists() || $this->matchingRule($locationId, $setting) !== null;
    }

    /**
     * The haul fee a contract made at $locationId pays per m3: the fee of the
     * most specific rule it falls under, or 0 where none is charged.
     */
    public function haulFeePerM3(int $locationId, BuybackSetting $setting): float
    {
        return (float) ($this->matchingRule($locationId, $setting)?->haul_fee_per_m3 ?? 0);
    }

    /**
     * The most specific rule a location falls under: its own station or
     * structure, then its system, constellation and region, each with an
     * owner's rule before the plain one, then an owner's rule anywhere. Null
     * when it is under none, or cannot be placed.
     */
    public function matchingRule(int $locationId, BuybackSetting $setting): ?BuybackLocationRule
    {
        $rules = $setting->locationRules()->get(['location_type', 'location_id', 'owner_corporation_id', 'owner_name', 'location_name', 'haul_fee_per_m3']);
        if ($rules->isEmpty() || $locationId <= 0) {
            return null;
        }

        // Before the lookup, so a citadel SeAT has no record of still matches
        // its own rule.
        foreach ($rules as $rule) {
            if (in_array($rule->location_type, [BuybackLocationRule::TYPE_STATION, BuybackLocationRule::TYPE_STRUCTURE], true)
                && (int) $rule->location_id === $locationId) {
                return $rule;
            }
        }

        $owned = [];
        $owns = function (BuybackLocationRule $rule) use (&$owned, $locationId): bool {
            $corporationId = (int) $rule->owner_corporation_id;

            return $owned[$corporationId] ??= ($this->ownedBy($locationId, $corporationId) === true);
        };

        // Who owns a structure is asked of its id alone, so a structure SeAT
        // cannot place still matches its owner's rule here. It is the widest
        // rule, so it only wins when nothing narrower does.
        $anywhere = $rules->first(fn ($r) => $r->location_type === BuybackLocationRule::TYPE_ANYWHERE && $r->hasOwner() && $owns($r));

        try {
            $resolved = $this->resolve($locationId);
        } catch (\Throwable $e) {
            // Almost always a missing SDE (mapDenormalize / universe_structures
            // absent or not imported). Say so plainly: the symptom otherwise is
            // every contract silently failing its location check with no clue
            // why. Fail closed, since an unverifiable location cannot be proven
            // to be inside the allowed list.
            Log::error('[Buyback Manager] Location lookup failed for location ' . $locationId
                . '. Is the SDE imported? ' . $e->getMessage(), [
                    'location_id' => $locationId,
                    'corporation_id' => $setting->corporation_id,
                    'exception' => get_class($e),
                ]);

            return $anywhere;
        }

        if ($resolved === null) {
            if ($anywhere === null) {
                Log::info('[Buyback Manager] Location ' . $locationId . ' could not be resolved (unknown station or citadel); treating as outside the allowed locations', [
                    'location_id' => $locationId,
                    'corporation_id' => $setting->corporation_id,
                ]);
            }

            return $anywhere;
        }

        // Narrowest first. Stations and structures were matched by id above.
        // An NPC station has no owner to ask about.
        foreach ([
            BuybackLocationRule::TYPE_SYSTEM => $resolved['system_id'],
            BuybackLocationRule::TYPE_CONSTELLATION => $resolved['constellation_id'],
            BuybackLocationRule::TYPE_REGION => $resolved['region_id'],
        ] as $type => $id) {
            if ($id === null) {
                continue;
            }

            $here = $rules->filter(fn ($r) => $r->location_type === $type && (int) $r->location_id === $id);
            $rule = ($resolved['structure_id'] === null ? null : $here->first(fn ($r) => $r->hasOwner() && $owns($r)))
                ?? $here->first(fn ($r) => ! $r->hasOwner());
            if ($rule !== null) {
                return $rule;
            }
        }

        return $anywhere;
    }

    /**
     * Does this corporation own the structure? Null when SeAT cannot tell,
     * which an owner's rule treats as no.
     *
     * A corporation's own structure list is kept current from its director's
     * token, so it is believed first, and a corporation whose list SeAT reads
     * owns nothing missing from it. Without one there is only the owner a
     * character's lookup recorded, which SeAT never refreshes, and which it
     * leaves empty on every structure the corporation lists put there.
     */
    public function ownedBy(int $structureId, int $corporationId): ?bool
    {
        if ($structureId <= 0 || $corporationId <= 0) {
            return null;
        }

        try {
            if (DB::table('corporation_structures')->where('structure_id', $structureId)->where('corporation_id', $corporationId)->exists()) {
                return true;
            }

            // A structure has one owner. Listed by someone else, it is theirs.
            if (DB::table('corporation_structures')->where('structure_id', $structureId)->exists()
                || DB::table('corporation_structures')->where('corporation_id', $corporationId)->exists()) {
                return false;
            }

            $owner = DB::table('universe_structures')->where('structure_id', $structureId)->value('owner_id');
        } catch (\Throwable $e) {
            Log::error('[Buyback Manager] Structure owner lookup failed for structure ' . $structureId . ': ' . $e->getMessage(), [
                'structure_id' => $structureId,
                'owner_corporation_id' => $corporationId,
                'exception' => get_class($e),
            ]);

            return null;
        }

        return $owner !== null && (int) $owner > 0 ? (int) $owner === $corporationId : null;
    }

    /**
     * Where SeAT learns which structures a corporation owns: how many are on
     * its own structure list, and how many more only a character's lookup
     * recorded as its.
     *
     * @return array{listed: int, recorded: int}
     */
    public function knownStructures(int $corporationId): array
    {
        $listed = DB::table('corporation_structures')->where('corporation_id', $corporationId)->count();

        return [
            'listed' => $listed,
            // A listed corporation's recorded owners are never consulted.
            'recorded' => $listed > 0 ? 0 : DB::table('universe_structures')->where('owner_id', $corporationId)->count(),
        ];
    }

    /**
     * Display name for a single location id of a given type, for caching
     * when an operator adds a rule. Null when unknown.
     */
    public function nameFor(string $type, int $id): ?string
    {
        if ($type === BuybackLocationRule::TYPE_ANYWHERE) {
            return null;
        }

        if ($type === BuybackLocationRule::TYPE_STRUCTURE) {
            return DB::table('universe_structures')->where('structure_id', $id)->value('name');
        }

        return DB::table('mapDenormalize')->where('itemID', $id)->value('itemName');
    }

    /**
     * Name search for the location picker. Returns up to $limit
     * [['id'=>int,'name'=>string], ...] for the given type.
     */
    public function search(string $type, string $query, int $limit = 20): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return [];
        }

        if ($type === BuybackLocationRule::TYPE_STRUCTURE) {
            return DB::table('universe_structures')
                ->whereNotNull('name')
                ->where('name', 'like', '%' . $query . '%')
                ->orderBy('name')
                ->limit($limit)
                ->get(['structure_id as id', 'name'])
                ->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name])
                ->all();
        }

        $groupId = match ($type) {
            BuybackLocationRule::TYPE_REGION => self::GROUP_REGION,
            BuybackLocationRule::TYPE_CONSTELLATION => self::GROUP_CONSTELLATION,
            BuybackLocationRule::TYPE_SYSTEM => self::GROUP_SYSTEM,
            BuybackLocationRule::TYPE_STATION => self::GROUP_STATION,
            default => null,
        };
        if ($groupId === null) {
            return [];
        }

        return DB::table('mapDenormalize')
            ->where('groupID', $groupId)
            ->where('itemName', 'like', '%' . $query . '%')
            ->orderBy('itemName')
            ->limit($limit)
            ->get(['itemID as id', 'itemName as name'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'name' => (string) $r->name])
            ->all();
    }

    /**
     * Every structure SeAT knows in a system, for picking several at once:
     * the ones characters have docked in or looked up, and the ones on a
     * corporation's own list, with who owns each as far as SeAT can tell.
     *
     * @return array<int, array{id: int, name: string, type: ?string, owner_id: ?int, owner_name: ?string, owner_ticker: ?string}>
     */
    public function structuresInSystem(int $systemId): array
    {
        $found = [];
        foreach (DB::table('universe_structures')->where('solar_system_id', $systemId)->get(['structure_id', 'name', 'type_id', 'owner_id']) as $row) {
            $found[(int) $row->structure_id] = [
                'name' => $row->name,
                'type_id' => $row->type_id ? (int) $row->type_id : null,
                'owner_id' => $row->owner_id ? (int) $row->owner_id : null,
            ];
        }

        // The corporation's list says who owns it now; the recorded owner
        // may be years old.
        foreach (DB::table('corporation_structures')->where('system_id', $systemId)->get(['structure_id', 'corporation_id', 'type_id']) as $row) {
            $id = (int) $row->structure_id;
            $found[$id] = [
                'name' => $found[$id]['name'] ?? null,
                'type_id' => $found[$id]['type_id'] ?? ($row->type_id ? (int) $row->type_id : null),
                'owner_id' => (int) $row->corporation_id,
            ];
        }

        if ($found === []) {
            return [];
        }

        $owners = DB::table('corporation_infos')
            ->whereIn('corporation_id', array_values(array_unique(array_filter(array_column($found, 'owner_id')))))
            ->get(['corporation_id', 'name', 'ticker'])
            ->keyBy('corporation_id');

        try {
            $types = DB::table('invTypes')
                ->whereIn('typeID', array_values(array_unique(array_filter(array_column($found, 'type_id')))))
                ->pluck('typeName', 'typeID');
        } catch (\Throwable $e) {
            // Only the type's name is lost without the SDE.
            $types = collect();
        }

        $list = [];
        foreach ($found as $id => $s) {
            $owner = $s['owner_id'] !== null ? $owners->get($s['owner_id']) : null;
            $list[] = [
                'id' => $id,
                'name' => (string) ($s['name'] ?: ('Structure #' . $id)),
                'type' => $s['type_id'] !== null ? ($types[$s['type_id']] ?? null) : null,
                'owner_id' => $s['owner_id'],
                'owner_name' => $owner->name ?? null,
                'owner_ticker' => $owner->ticker ?? null,
            ];
        }

        usort($list, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $list;
    }

    /**
     * Corporations SeAT knows by name or ticker, for an owner's rule.
     *
     * @return array<int, array{id: int, name: string, ticker: ?string}>
     */
    public function searchCorporations(string $query, int $limit = 20): array
    {
        $query = trim($query);
        if (mb_strlen($query) < 2) {
            return [];
        }

        return DB::table('corporation_infos')
            ->where(fn ($q) => $q->where('name', 'like', '%' . $query . '%')->orWhere('ticker', 'like', '%' . $query . '%'))
            ->orderBy('name')
            ->limit($limit)
            ->get(['corporation_id', 'name', 'ticker'])
            ->map(fn ($r) => ['id' => (int) $r->corporation_id, 'name' => (string) $r->name, 'ticker' => $r->ticker])
            ->all();
    }

    public function corporationName(int $corporationId): ?string
    {
        return DB::table('corporation_infos')->where('corporation_id', $corporationId)->value('name');
    }
}
