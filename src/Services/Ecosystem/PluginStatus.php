<?php

namespace BuybackManager\Services\Ecosystem;

use BuybackManager\Integrations\ManagerCoreIntegration;
use BuybackManager\Services\DiscordMemberResolver;
use BuybackManager\Services\DiscordRoleResolver;
use BuybackManager\Services\SellerDirectMessages;

/**
 * Which of the plugins Buyback Manager works with are on this server, and
 * what that leaves the features that need them. Help shows it, so an
 * operator sees what is missing before wondering why a feature is.
 *
 * Each plugin is found the way the feature that needs it finds it, so Help
 * never says a feature works when it does not.
 */
final class PluginStatus
{
    public const CRUCIAL = 'crucial';
    public const OPTIONAL = 'optional';

    /** The plugin that links the others. */
    public const HUB = 'manager-core';

    /**
     * The plugins Help lists. Crucial: full functionality needs it. Optional:
     * a feature needs it. ready is false while Buyback Manager does not
     * connect to it yet. via names the plugin it is reached through, which
     * then has to be there too.
     */
    public const PLUGINS = [
        'manager-core' => ['name' => 'Manager Core', 'role' => self::OPTIONAL, 'ready' => true, 'via' => null],
        'hr-manager' => ['name' => 'HR Manager', 'role' => self::OPTIONAL, 'ready' => true, 'via' => 'manager-core'],
        'seat-broadcast' => ['name' => 'SeAT Broadcast', 'role' => self::OPTIONAL, 'ready' => true, 'via' => null],
        'seat-connector' => ['name' => 'SeAT Connector', 'role' => self::OPTIONAL, 'ready' => true, 'via' => null],
    ];

    /**
     * Features that need another plugin. A group is met by any one plugin in
     * it. HR Manager hears of buybacks only through Manager Core, so that
     * feature needs both. Warlof's older Discord connector also feeds the
     * role picker, so it counts without being listed. Only SeAT Connector
     * knows whose Discord account is whose, so seller pings and the member
     * picker need it alone. A webhook cannot write to anyone in private, so
     * direct messages also need the Discord bot set up in SeAT Connector.
     */
    public const FEATURES = [
        'mc-pricing' => [['role' => self::OPTIONAL, 'any' => ['manager-core']]],
        'hr-credit' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['hr-manager']],
        ],
        'role-names' => [['role' => self::OPTIONAL, 'any' => ['seat-broadcast', 'seat-connector', 'warlof-discord']]],
        'seller-pings' => [['role' => self::OPTIONAL, 'any' => ['seat-connector']]],
        'seller-dms' => [
            ['role' => self::OPTIONAL, 'any' => ['seat-connector']],
            ['role' => self::OPTIONAL, 'any' => ['discord-bot']],
        ],
        'member-names' => [['role' => self::OPTIONAL, 'any' => ['seat-connector']]],
    ];

    /**
     * What a feature can need that Help does not list as a plugin. The bot
     * is part of SeAT Connector, so it is set up or not rather than installed.
     */
    private const UNLISTED = [
        'warlof-discord' => ['name' => 'Warlof Discord'],
        'discord-bot' => [
            'name' => 'Discord bot',
            'found' => 'set up',
            'missing' => 'not set up',
            'found_title' => 'SeAT Connector has a Discord bot set up on this server.',
            'missing_title' => 'SeAT Connector has no Discord bot set up on this server, so nothing can be sent in private.',
        ],
    ];

    public static function forHelp(): array
    {
        return self::withManagerCoreNote(self::resolve(self::detect()), ManagerCoreIntegration::isTooOld()
            ? ManagerCoreIntegration::unavailableReason()
            : null);
    }

    /**
     * A Manager Core too old to use counts as not installed, so Help says
     * why on its entry and on the hub box rather than only "not installed".
     */
    public static function withManagerCoreNote(array $status, ?string $note): array
    {
        if ($note === null) {
            return $status;
        }

        if (isset($status['plugins'][self::HUB])) {
            $status['plugins'][self::HUB]['note'] = $note;
        }
        if (is_array($status['hub'] ?? null)) {
            $status['hub']['note'] = $note;
        }

        return $status;
    }

    /**
     * The badges Settings puts beside each feature that needs another
     * plugin, so the setting says there and then whether it can work.
     */
    public static function forSettings(): array
    {
        return self::featureBadges(self::detect(), ManagerCoreIntegration::isTooOld() ? ManagerCoreIntegration::unavailableReason() : null);
    }

    /**
     * One field can rest on more than one feature, and a plugin both of them
     * need would otherwise get its badge twice.
     */
    public static function combine(?array ...$needs): array
    {
        $badges = [];
        foreach ($needs as $need) {
            foreach ($need['badges'] ?? [] as $badge) {
                $badges[$badge['label']] ??= $badge;
            }
        }

        return ['badges' => array_values($badges)];
    }

    /**
     * Per feature: one badge for each plugin it needs, named. A group any
     * one of several plugins meets shows the ones found, or all of them as
     * one "not detected" badge when none is. A Manager Core too old to use
     * says so instead of "not detected", since it is there.
     *
     * @param array<string, bool> $installed by plugin
     * @return array<string, array{state: string, badges: array}>
     */
    public static function featureBadges(array $installed, ?string $managerCoreTooOld = null, array $plugins = self::PLUGINS, array $features = self::FEATURES): array
    {
        $out = [];
        foreach ($features as $key => $needs) {
            $badges = [];
            foreach ($needs as $group) {
                $ready = array_values(array_filter($group['any'], fn (string $plugin) => $plugins[$plugin]['ready'] ?? true));
                if ($ready === []) {
                    $badges[] = self::badge(self::groupName($group['any'], $plugins) . ': coming soon', 'secondary')
                        + ['title' => 'Buyback Manager does not connect to it yet.'];
                    continue;
                }

                $found = array_values(array_filter($ready, fn (string $plugin) => $installed[$plugin] ?? false));
                foreach ($found as $plugin) {
                    $badges[] = self::badge(self::name($plugin, $plugins) . ': ' . (self::UNLISTED[$plugin]['found'] ?? 'detected'), 'success')
                        + ['title' => self::UNLISTED[$plugin]['found_title'] ?? (self::name($plugin, $plugins) . ' is installed on this server.')];
                }
                if ($found !== []) {
                    continue;
                }

                $tone = $group['role'] === self::CRUCIAL ? 'danger' : 'warning';
                if ($ready === [self::HUB] && $managerCoreTooOld !== null) {
                    $badges[] = self::badge('Manager Core: too old', $tone) + ['title' => $managerCoreTooOld];
                    continue;
                }

                $names = self::groupName($ready, $plugins);
                $only = count($ready) === 1 ? (self::UNLISTED[$ready[0]] ?? []) : [];
                $badges[] = self::badge($names . ': ' . ($only['missing'] ?? 'not detected'), $tone)
                    + ['title' => $only['missing_title'] ?? (count($ready) > 1
                        ? 'None of these is installed on this server. Any one of them is enough.'
                        : $names . ' is not installed on this server.')];
            }

            $out[$key] = ['state' => self::feature($needs, $plugins, $installed)['state'], 'badges' => $badges];
        }

        return $out;
    }

    /** "A or B", naming only the plugins Help lists when there are any. */
    private static function groupName(array $keys, array $plugins): string
    {
        $listed = array_values(array_filter($keys, fn (string $key) => isset($plugins[$key])));

        return implode(' or ', array_map(fn (string $key) => self::name($key, $plugins), $listed ?: $keys));
    }

    /** @return array<string, bool> by plugin */
    public static function detect(): array
    {
        // The role picker finds its sources by their tables, so these do too.
        // SeAT Connector is also found by the linked accounts the seller
        // pings and the member picker read.
        $providers = DiscordRoleResolver::detectAvailableProviders();

        return [
            'manager-core' => ManagerCoreIntegration::isAvailable(),
            'hr-manager' => class_exists('HrManager\HrManagerServiceProvider'),
            'seat-broadcast' => in_array(DiscordRoleResolver::PROVIDER_DISCORD_ROLES_TABLE, $providers, true),
            'seat-connector' => in_array(DiscordRoleResolver::PROVIDER_SEAT_CONNECTOR, $providers, true)
                || DiscordMemberResolver::isAvailable(),
            'warlof-discord' => in_array(DiscordRoleResolver::PROVIDER_WARLOF_DISCORD, $providers, true),
            'discord-bot' => SellerDirectMessages::botReady(),
        ];
    }

    /**
     * What Help shows for what is installed.
     *
     * @param array<string, bool> $installed by plugin
     */
    public static function resolve(array $installed, array $plugins = self::PLUGINS, array $features = self::FEATURES): array
    {
        $rows = [];
        foreach ($plugins as $key => $plugin) {
            $rows[$key] = $plugin + [
                'installed' => $installed[$key] ?? false,
                'badges' => self::badges($key, $plugins, $features, $installed),
            ];
        }

        $states = [];
        foreach ($features as $key => $needs) {
            $states[$key] = self::feature($needs, $plugins, $installed);
        }

        return [
            'hub' => isset($plugins[self::HUB]) ? self::hub($plugins[self::HUB], $installed[self::HUB] ?? false) : null,
            'plugins' => $rows,
            'features' => $states,
        ];
    }

    /** The Manager Core box stays red until this plugin connects and Manager Core is there. */
    private static function hub(array $plugin, bool $installed): array
    {
        if (! $plugin['ready']) {
            return ['state' => 'red', 'banner' => 'Coming soon', 'coming_soon' => true, 'installed' => $installed];
        }

        return $installed
            ? ['state' => 'on', 'banner' => null, 'coming_soon' => false, 'installed' => true]
            : ['state' => 'red', 'banner' => 'Not installed', 'coming_soon' => false, 'installed' => false];
    }

    /**
     * Red while a crucial plugin the feature needs is missing or not connected
     * yet, yellow while only an optional one is missing.
     */
    private static function feature(array $needs, array $plugins, array $installed): array
    {
        $missing = [self::CRUCIAL => [], self::OPTIONAL => []];
        $using = [];
        $comingSoon = false;

        foreach ($needs as $group) {
            $ready = array_filter($group['any'], fn (string $key) => $plugins[$key]['ready'] ?? true);
            if ($ready === []) {
                $comingSoon = true;
                continue;
            }

            $found = array_values(array_filter($ready, fn (string $key) => $installed[$key] ?? false));
            if ($found !== []) {
                $using[] = self::name($found[0], $plugins);
                continue;
            }

            $listed = array_filter($ready, fn (string $key) => isset($plugins[$key]));
            $missing[$group['role']][] = implode(' or ', array_map(fn (string $key) => self::name($key, $plugins), $listed ?: $ready));
        }

        $needed = implode(' and ', array_merge($missing[self::CRUCIAL], $missing[self::OPTIONAL]));
        $using = implode(' and ', $using);

        if ($comingSoon) {
            return ['state' => 'red', 'banner' => 'Coming soon', 'needs' => $needed, 'using' => $using];
        }
        if ($missing[self::CRUCIAL] !== []) {
            return ['state' => 'red', 'banner' => 'Plugin not installed', 'needs' => $needed, 'using' => $using];
        }
        if ($missing[self::OPTIONAL] !== []) {
            return ['state' => 'yellow', 'banner' => 'Plugin not installed', 'needs' => $needed, 'using' => $using];
        }

        return ['state' => 'on', 'banner' => null, 'needs' => '', 'using' => $using];
    }

    /**
     * The badges on a plugin's row. A missing crucial plugin pulses and is
     * recommended. A missing optional one is yellow, or grey when another
     * plugin already does its job, since nothing is lost without it. One
     * installed but cut off from the plugin it is reached through says which.
     */
    private static function badges(string $key, array $plugins, array $features, array $installed): array
    {
        $plugin = $plugins[$key];
        $has = $installed[$key] ?? false;

        if (! $plugin['ready']) {
            return [
                self::badge('Coming soon', 'danger', true),
                $has ? self::badge('Installed', 'success') : self::badge('Not installed', 'secondary'),
            ];
        }

        if (! $has) {
            if ($plugin['role'] === self::CRUCIAL) {
                return [self::badge('Not installed', 'danger', true), self::badge('Recommended', 'info')];
            }

            return [self::badge('Not installed', self::covered($key, $plugins, $features, $installed) ? 'secondary' : 'warning')];
        }

        $via = $plugin['via'];
        if ($via !== null && ! ($installed[$via] ?? false)) {
            return [self::badge('Installed', 'success'), self::badge('Needs ' . self::name($via, $plugins), 'danger')];
        }

        return [self::badge('Installed', 'success')];
    }

    /** Whether every feature this plugin could serve is already served by another one. */
    private static function covered(string $key, array $plugins, array $features, array $installed): bool
    {
        $serves = false;
        foreach ($features as $needs) {
            foreach ($needs as $group) {
                if (! in_array($key, $group['any'], true)) {
                    continue;
                }
                $serves = true;
                $others = array_filter(
                    $group['any'],
                    fn (string $other) => $other !== $key && ($plugins[$other]['ready'] ?? true) && ($installed[$other] ?? false)
                );
                if ($others === []) {
                    return false;
                }
            }
        }

        return $serves;
    }

    private static function badge(string $label, string $tone, bool $pulse = false): array
    {
        return ['label' => $label, 'tone' => $tone, 'pulse' => $pulse];
    }

    private static function name(string $key, array $plugins): string
    {
        return $plugins[$key]['name'] ?? self::UNLISTED[$key]['name'] ?? $key;
    }
}
