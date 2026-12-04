<?php

namespace BuybackManager\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Who a member is on Discord, read from the accounts SeAT Connector links.
 * Its table is detected rather than its classes, the same way the role
 * picker finds its sources, so nothing here needs SeAT Connector installed.
 *
 * Only mains are ever named. A seller is pinged when the contract came from
 * the main of an active SeAT account with a linked Discord account, and the
 * member picker lists mains: pinging someone for an alt's contract, or
 * listing alts beside Discord names, would tell a channel who flies what.
 */
class DiscordMemberResolver
{
    private const CONNECTOR_TABLE = 'seat_connector_users';

    public static function isAvailable(): bool
    {
        try {
            return Schema::hasTable(self::CONNECTOR_TABLE);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The Discord mention of the account whose main this character is, or
     * null: an alt, a character SeAT has no account for, an account that is
     * switched off or has no linked Discord account, or no SeAT Connector.
     */
    public static function mentionForMain(int $characterId): ?string
    {
        if ($characterId <= 0 || ! self::isAvailable()) {
            return null;
        }

        try {
            $discordId = DB::table('users as u')
                ->join(self::CONNECTOR_TABLE . ' as s', 's.user_id', '=', 'u.id')
                ->where('u.main_character_id', $characterId)
                ->where('u.active', true)
                ->where('s.connector_type', 'discord')
                ->value('s.connector_id');
        } catch (\Throwable $e) {
            Log::warning('[Buyback Manager] Could not look up the seller on Discord: ' . $e->getMessage());

            return null;
        }

        $discordId = trim((string) $discordId);

        return self::isSnowflake($discordId) ? '<@' . $discordId . '>' : null;
    }

    /**
     * Every active account with a linked Discord account, by its main, for
     * the member picker.
     *
     * @return array<int, array{id: string, main: ?string, nickname: ?string, discord: ?string, mention: string}>
     */
    public static function linkedMembers(): array
    {
        if (! self::isAvailable()) {
            return [];
        }

        // The nickname override arrived in SeAT Connector in 2025, so an older
        // install has no such column.
        $overrides = self::hasOverrides();
        $columns = ['s.connector_id', 's.connector_name', 'c.name as main', 'u.name as account'];
        if ($overrides) {
            $columns[] = 's.name_override as nickname';
        }

        try {
            $rows = DB::table(self::CONNECTOR_TABLE . ' as s')
                ->join('users as u', 'u.id', '=', 's.user_id')
                ->leftJoin('character_infos as c', 'c.character_id', '=', 'u.main_character_id')
                ->where('s.connector_type', 'discord')
                ->where('u.active', true)
                ->get($columns);
        } catch (\Throwable $e) {
            Log::warning('[Buyback Manager] Could not list the members linked to Discord: ' . $e->getMessage());

            return [];
        }

        $members = [];
        foreach ($rows as $row) {
            $id = trim((string) ($row->connector_id ?? ''));
            if (! self::isSnowflake($id) || isset($members[$id])) {
                continue;
            }

            // SeAT names an account after the main it was made with, which
            // stands in while that main's details are not loaded yet.
            $main = trim((string) ($row->main ?? '')) ?: trim((string) ($row->account ?? ''));
            $nickname = $overrides ? trim((string) ($row->nickname ?? '')) : '';
            $discord = trim((string) ($row->connector_name ?? ''));

            $members[$id] = [
                'id' => $id,
                'main' => $main !== '' ? $main : null,
                'nickname' => $nickname !== '' ? $nickname : null,
                'discord' => $discord !== '' ? $discord : null,
                'mention' => '<@' . $id . '>',
            ];
        }

        $members = array_values($members);
        usort($members, fn ($a, $b) => strcasecmp($a['main'] ?? $a['discord'] ?? '', $b['main'] ?? $b['discord'] ?? ''));

        return $members;
    }

    /**
     * The linked members by Discord id, for naming a member mention.
     *
     * @return array<string, array{id: string, main: ?string, nickname: ?string, discord: ?string, mention: string}>
     */
    public static function memberLookupMap(): array
    {
        $map = [];
        foreach (self::linkedMembers() as $member) {
            $map[$member['id']] = $member;
        }

        return $map;
    }

    private static function isSnowflake(string $id): bool
    {
        return preg_match('/^\d{15,25}$/', $id) === 1;
    }

    private static function hasOverrides(): bool
    {
        try {
            return Schema::hasColumn(self::CONNECTOR_TABLE, 'name_override');
        } catch (\Throwable $e) {
            return false;
        }
    }
}
