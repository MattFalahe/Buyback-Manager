<?php

namespace BuybackManager\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Detects Discord role providers on a SeAT install and surfaces role lists
 * for the webhook role_mention picker.
 *
 * The same resolver as Structure Manager's. Each plugin keeps its own copy
 * rather than asking Manager Core, so the picker works on a standalone
 * install too.
 *
 * Detection is TABLE-based (not class_exists) because SeAT plugins ship
 * differently (composer, tarball, manual), and a package may be installed
 * without all its classes being autoloadable under our namespace resolution.
 * If the table is present, its roles contribute to the picker.
 *
 * Known providers and the packages that own them:
 *   - discord_roles table            -> mattfalahe/seat-discord-pings
 *     Curated role registry with mention_format, color, is_active.
 *     Richest UX; treat as the "curated" source.
 *
 *   - seat_connector_sets            -> warlof/seat-connector (framework)
 *     + warlof/seat-discord-connector (Discord driver)
 *     Rows with connector_type='discord' are Discord roles synced from
 *     the guild. No color, but covers the full live guild.
 *
 *   - warlof_discord_connector_roles -> older warlof-only install (legacy)
 *
 * UNION BEHAVIOR: When multiple providers are installed (common on larger
 * SeAT installs), we query all of them and merge. Roles that appear in
 * multiple sources are DEDUPED by Discord snowflake, keeping the entry
 * from the richest source (curated > synced > legacy) but recording
 * every source the role appeared in for UI display.
 *
 * Returns [] from listRoles() when no provider is detected, so the UI falls
 * back to a plain text input.
 */
class DiscordRoleResolver
{
    public const PROVIDER_DISCORD_ROLES_TABLE = 'discord-roles-table';
    public const PROVIDER_SEAT_CONNECTOR      = 'seat-connector';
    public const PROVIDER_WARLOF_DISCORD      = 'warlof-discord';

    /**
     * Source priority when deduping: richer first.
     * Lower index wins when the same Discord snowflake appears in multiple sources.
     */
    private const SOURCE_PRIORITY = [
        self::PROVIDER_DISCORD_ROLES_TABLE, // curated, has color, has mention_format
        self::PROVIDER_SEAT_CONNECTOR,      // synced from live guild
        self::PROVIDER_WARLOF_DISCORD,      // legacy
    ];

    /**
     * Return every provider whose table is present. Order matches SOURCE_PRIORITY.
     *
     * @return array<int, string>
     */
    public static function detectAvailableProviders(): array
    {
        $providers = [];

        if (Schema::hasTable('discord_roles') && Schema::hasColumn('discord_roles', 'role_id')) {
            $providers[] = self::PROVIDER_DISCORD_ROLES_TABLE;
        }

        if (Schema::hasTable('seat_connector_sets')) {
            $providers[] = self::PROVIDER_SEAT_CONNECTOR;
        }

        foreach (['warlof_discord_connector_roles', 'discord_connector_roles'] as $t) {
            if (Schema::hasTable($t)) {
                $providers[] = self::PROVIDER_WARLOF_DISCORD;
                break;
            }
        }

        return $providers;
    }

    /**
     * Backward-compat: return the top-priority provider, or null if none.
     */
    public static function detectProvider(): ?string
    {
        $all = self::detectAvailableProviders();
        return $all[0] ?? null;
    }

    public static function isAvailable(): bool
    {
        return !empty(self::detectAvailableProviders());
    }

    /**
     * Return Discord roles from ALL installed providers, merged and deduped.
     */
    public static function listRoles(): array
    {
        $providers = self::detectAvailableProviders();
        if (empty($providers)) {
            return [];
        }

        $merged = [];

        foreach ($providers as $provider) {
            try {
                $rows = match ($provider) {
                    self::PROVIDER_DISCORD_ROLES_TABLE => self::rolesFromDiscordRolesTable(),
                    self::PROVIDER_SEAT_CONNECTOR      => self::rolesFromSeatConnector(),
                    self::PROVIDER_WARLOF_DISCORD      => self::rolesFromWarlof(),
                    default                            => [],
                };
            } catch (\Throwable $e) {
                Log::warning('[Buyback Manager] DiscordRoleResolver: failed listing roles from ' . $provider . ': ' . $e->getMessage());
                continue;
            }

            foreach ($rows as $row) {
                $id = $row['id'];
                if (!$id) {
                    continue;
                }

                if (!isset($merged[$id])) {
                    $row['source']  = $provider;
                    $row['sources'] = [$provider];
                    $merged[$id] = $row;
                } else {
                    $merged[$id]['sources'][] = $provider;

                    if (empty($merged[$id]['color']) && !empty($row['color'])) {
                        $merged[$id]['color'] = $row['color'];
                    }
                }
            }
        }

        $result = array_values($merged);
        usort($result, fn($a, $b) => strcasecmp($a['name'] ?? '', $b['name'] ?? ''));

        return $result;
    }

    public static function providerLabel(): string
    {
        $providers = self::detectAvailableProviders();
        if (empty($providers)) {
            return 'Manual input only';
        }

        $labels = array_map(fn($p) => self::providerShortLabel($p), $providers);
        return implode(' + ', $labels);
    }

    public static function providerShortLabel(string $provider): string
    {
        return match ($provider) {
            self::PROVIDER_DISCORD_ROLES_TABLE => 'SeAT Broadcast (curated)',
            self::PROVIDER_SEAT_CONNECTOR      => 'SeAT Connector (warlof)',
            self::PROVIDER_WARLOF_DISCORD      => 'Warlof Discord (legacy)',
            default                            => $provider,
        };
    }

    public static function roleLookupMap(): array
    {
        $map = [];
        foreach (self::listRoles() as $role) {
            if (!empty($role['id'])) {
                $map[(string) $role['id']] = $role;
            }
        }

        return $map;
    }

    /**
     * Pull the Discord snowflake out of a stored mention value.
     */
    public static function extractSnowflake(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }

        if (preg_match('/(\d{2,})/', $raw, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * A mention field as typed, made ready to send: a bare id becomes a role
     * mention, anything else is kept as typed, and a mention given twice is
     * kept once. Null when nothing is left.
     */
    public static function normaliseMentions(?string $raw): ?string
    {
        $tokens = preg_split('/\s+/', trim((string) $raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $mentions = [];
        foreach ($tokens as $token) {
            if (preg_match('/^\d{15,25}$/', $token)) {
                $token = '<@&' . $token . '>';
            }
            $mentions[$token] = true;
        }

        return $mentions === [] ? null : implode(' ', array_keys($mentions));
    }

    /**
     * Every mention in a stored field, described for display. A member is
     * named after their main when SeAT Connector knows them.
     *
     * @param array<string, array> $memberMap DiscordMemberResolver::memberLookupMap()
     * @return array<int, array>
     */
    public static function describeMentions(?string $raw, ?array $roleMap = null, array $memberMap = []): array
    {
        $tokens = preg_split('/\s+/', trim((string) $raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($tokens === []) {
            return [];
        }

        $roleMap = $roleMap ?? self::roleLookupMap();

        $described = [];
        foreach ($tokens as $token) {
            $desc = self::describeRoleMention($token, $roleMap);
            if ($desc['kind'] === 'user' && $desc['id'] !== null && isset($memberMap[$desc['id']])) {
                $member = $memberMap[$desc['id']];
                $desc['name'] = $member['main'] ?? $member['nickname'] ?? $member['discord'];
                $desc['known'] = $desc['name'] !== null;
            }
            $described[] = $desc;
        }

        return $described;
    }

    /**
     * Describe a stored role-mention value for display.
     */
    public static function describeRoleMention(?string $raw, ?array $map = null): ?array
    {
        $raw = $raw === null ? '' : trim($raw);
        if ($raw === '') {
            return null;
        }

        $kind = 'unknown';
        if (preg_match('/^<@&\d+>$/', $raw) || preg_match('/^\d+$/', $raw)) {
            $kind = 'role';
        } elseif (preg_match('/^<@!?\d+>$/', $raw)) {
            $kind = 'user';
        }

        $id  = self::extractSnowflake($raw);
        $map = $map ?? self::roleLookupMap();

        if ($kind === 'role' && $id !== null && isset($map[$id])) {
            return [
                'id'     => $id,
                'raw'    => $raw,
                'kind'   => 'role',
                'name'   => $map[$id]['name'] ?? null,
                'color'  => $map[$id]['color'] ?? null,
                'source' => $map[$id]['source'] ?? null,
                'known'  => true,
            ];
        }

        return [
            'id'     => $id,
            'raw'    => $raw,
            'kind'   => $kind,
            'name'   => null,
            'color'  => null,
            'source' => null,
            'known'  => false,
        ];
    }

    // ---- Provider-specific queries ----

    private static function rolesFromDiscordRolesTable(): array
    {
        $rows = DB::table('discord_roles')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'role_id', 'mention_format', 'color']);

        return $rows->map(function ($r) {
            return [
                'id'             => (string) $r->role_id,
                'name'           => (string) $r->name,
                'mention_format' => (string) ($r->mention_format ?: '<@&' . $r->role_id . '>'),
                'color'          => $r->color ?: null,
            ];
        })->all();
    }

    private static function rolesFromSeatConnector(): array
    {
        $rows = DB::table('seat_connector_sets')
            ->where('connector_type', 'discord')
            ->orderBy('name')
            ->get(['id', 'connector_id', 'name']);

        return $rows->map(function ($r) {
            return [
                'id'             => (string) $r->connector_id,
                'name'           => (string) $r->name,
                'mention_format' => '<@&' . $r->connector_id . '>',
                'color'          => null,
            ];
        })->all();
    }

    private static function rolesFromWarlof(): array
    {
        foreach (['warlof_discord_connector_roles', 'discord_connector_roles'] as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            $columns = Schema::getColumnListing($table);
            $idCol = in_array('discord_id', $columns) ? 'discord_id' : 'id';
            $nameCol = in_array('name', $columns) ? 'name' : $idCol;

            $rows = DB::table($table)
                ->orderBy($nameCol)
                ->get([$idCol . ' as role_id', $nameCol . ' as name']);

            return $rows->map(function ($r) {
                return [
                    'id'             => (string) $r->role_id,
                    'name'           => (string) $r->name,
                    'mention_format' => '<@&' . $r->role_id . '>',
                    'color'          => null,
                ];
            })->all();
        }

        return [];
    }
}
