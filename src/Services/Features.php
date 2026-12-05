<?php

namespace BuybackManager\Services;

use BuybackManager\Models\BuybackFeature;
use Illuminate\Support\Facades\Schema;

/**
 * The master switches on the Features tab. Each one turns a whole feature
 * on or off for every programme, above the per-programme and per-webhook
 * settings, and only an admin may flip it.
 *
 * A feature that needs another plugin can be switched on only while that
 * plugin is there, and counts as off whenever it is gone, so removing a
 * plugin never leaves something half working.
 */
final class Features
{
    /** A direct message to the seller, through SeAT Connector's Discord bot. */
    public const SELLER_DMS = 'seller-dms';

    /** The seller's Discord mention on a webhook post. */
    public const SELLER_PINGS = 'seller-pings';

    /** The button that opens a contract in the EVE client. */
    public const OPEN_IN_GAME = 'open-in-game';

    /**
     * What each switch is before an admin sets it. Seller pings and Open in
     * game were on in 1.0.0, so a server that never opens the tab keeps
     * them. Direct messages reach people outside any channel, so they wait
     * until an admin asks for them.
     */
    public const DEFAULTS = [
        self::SELLER_DMS => false,
        self::SELLER_PINGS => true,
        self::OPEN_IN_GAME => true,
    ];

    /**
     * Queue workers live for hours, so a switch flipped on the web is read
     * again after this long rather than only on the worker's next restart.
     */
    private const MEMO_SECONDS = 30;

    /** @var array<string, bool>|null */
    private static ?array $switches = null;

    private static int $loadedAt = 0;

    public static function exists(string $feature): bool
    {
        return array_key_exists($feature, self::DEFAULTS);
    }

    /** Whether the feature can work here: the plugins it needs are installed. */
    public static function available(string $feature): bool
    {
        return match ($feature) {
            self::SELLER_DMS => DiscordMemberResolver::isAvailable() && SellerDirectMessages::botReady(),
            self::SELLER_PINGS => DiscordMemberResolver::isAvailable(),
            self::OPEN_IN_GAME => true,
            default => false,
        };
    }

    /** What the admin set, or the default. Says nothing about whether it can work. */
    public static function switchedOn(string $feature): bool
    {
        if (! self::exists($feature)) {
            return false;
        }

        return self::switches()[$feature] ?? self::DEFAULTS[$feature];
    }

    /** Switched on, and able to work. */
    public static function enabled(string $feature): bool
    {
        return self::switchedOn($feature) && self::available($feature);
    }

    /**
     * Flip a switch. Switching on a feature that cannot work here is
     * refused, so the tab never shows on what does nothing.
     */
    public static function set(string $feature, bool $on, ?int $userId = null): bool
    {
        if (! self::exists($feature) || ($on && ! self::available($feature))) {
            return false;
        }

        BuybackFeature::updateOrCreate(['feature' => $feature], ['enabled' => $on, 'updated_by' => $userId]);
        self::forget();

        return true;
    }

    /** Who last set each switch, and when, for the tab. */
    public static function rows(): array
    {
        if (! self::tableExists()) {
            return [];
        }

        try {
            return BuybackFeature::query()->get()->keyBy('feature')->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function forget(): void
    {
        self::$switches = null;
        self::$loadedAt = 0;
    }

    /** @return array<string, bool> */
    private static function switches(): array
    {
        if (self::$switches !== null && time() - self::$loadedAt < self::MEMO_SECONDS) {
            return self::$switches;
        }

        $switches = [];
        // Before migration 000022 has run there is no table, and every
        // feature keeps its default.
        if (self::tableExists()) {
            try {
                $switches = BuybackFeature::query()->pluck('enabled', 'feature')
                    ->map(fn ($enabled) => (bool) $enabled)
                    ->all();
            } catch (\Throwable $e) {
                $switches = [];
            }
        }

        self::$switches = $switches;
        self::$loadedAt = time();

        return $switches;
    }

    private static function tableExists(): bool
    {
        try {
            return Schema::hasTable('buyback_manager_features');
        } catch (\Throwable $e) {
            return false;
        }
    }
}
