<?php

namespace BuybackManager\Models;

use BuybackManager\Models\Casts\EncryptedSecret;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Seat\Eveapi\Models\Corporation\CorporationInfo;

/**
 * Discord webhook configured for buyback event notifications.
 *
 * Scoped per corporation: a null corporation_id is a global webhook that
 * fires for every corporation's events. categories is a JSON array of
 * category keys, the ones listed below.
 *
 * role_mention is stored as the Discord-ready string ('<@&123>' for a
 * role, '<@456>' for a member, or one of each separated by a space).
 * WebhookDispatcher sends it exactly as stored. The one mention built at
 * send time is the seller's, on the categories in seller_mention_categories.
 * hidden_details lists the parts of a post the webhook leaves out. A
 * webhook always posts to its channel, never to anyone's direct messages.
 */
class BuybackWebhook extends Model
{
    /** A contract matched its appraisal key cleanly. */
    public const CATEGORY_CONTRACT_MATCHED = 'contract_matched';
    /** A contract matched but needs review (price drift, stale quote, wrong location...). */
    public const CATEGORY_CONTRACT_FLAGGED = 'contract_flagged';
    /** A contract quoted an appraisal key that did not resolve. */
    public const CATEGORY_CONTRACT_UNMATCHED = 'contract_unmatched';
    public const CATEGORY_CONTRACT_COMPLETED = 'contract_completed';
    public const CATEGORY_CONTRACT_CANCELLED = 'contract_cancelled';
    /** A matched contract has sat unaccepted past the auto-nudge window. */
    public const CATEGORY_CONTRACT_NUDGE = 'contract_nudge';
    /** The price provider stopped answering, or answers again. */
    public const CATEGORY_PRICE_PROVIDER = 'price_provider';
    /** SeAT stopped giving the programme its contracts, or gives them again. */
    public const CATEGORY_CONTRACT_FEED = 'contract_feed';

    /** Parts of a post a webhook can leave out. */
    public const DETAIL_PRICES = 'prices';
    public const DETAIL_FLAGS = 'flags';
    public const DETAIL_SELLER = 'seller';
    public const DETAIL_KEY_MARKET = 'key_market';

    public const ALL_DETAILS = [
        self::DETAIL_PRICES,
        self::DETAIL_FLAGS,
        self::DETAIL_SELLER,
        self::DETAIL_KEY_MARKET,
    ];

    /**
     * The categories about one contract. Only these have a seller who can
     * be pinged; a pricing or feed alert is about the whole programme.
     */
    public const SELLER_CATEGORIES = [
        self::CATEGORY_CONTRACT_MATCHED,
        self::CATEGORY_CONTRACT_COMPLETED,
        self::CATEGORY_CONTRACT_FLAGGED,
        self::CATEGORY_CONTRACT_UNMATCHED,
        self::CATEGORY_CONTRACT_CANCELLED,
        self::CATEGORY_CONTRACT_NUDGE,
    ];

    public const ALL_CATEGORIES = [
        self::CATEGORY_CONTRACT_MATCHED,
        self::CATEGORY_CONTRACT_FLAGGED,
        self::CATEGORY_CONTRACT_UNMATCHED,
        self::CATEGORY_CONTRACT_COMPLETED,
        self::CATEGORY_CONTRACT_CANCELLED,
        self::CATEGORY_CONTRACT_NUDGE,
        self::CATEGORY_PRICE_PROVIDER,
        self::CATEGORY_CONTRACT_FEED,
    ];

    /**
     * Human-facing description of every category: the label an operator
     * reads, a one-line explanation, and the buyback.* events that route to
     * it. Single source of truth for the webhook form, the routing map and
     * anywhere else a category needs a name rather than a key.
     *
     * @return array<string, array{label: string, help: string, events: array}>
     */
    public static function categoryMeta(): array
    {
        return [
            self::CATEGORY_CONTRACT_MATCHED => [
                'label' => 'Contract matched',
                'help' => 'A contract matched its appraisal key cleanly, with nothing to review.',
                'events' => ['buyback.contract.matched'],
                'color' => '#6366f1',
            ],
            self::CATEGORY_CONTRACT_COMPLETED => [
                'label' => 'Buyback completed',
                'help' => 'The contract was accepted in game and the buyback is done.',
                'events' => ['buyback.contract.completed'],
                'color' => '#22c55e',
            ],
            self::CATEGORY_CONTRACT_FLAGGED => [
                'label' => 'Needs review',
                'help' => 'Matched, but something is off: price drift, a stale quote, the wrong location, a reused key or mismatched items.',
                'events' => ['buyback.contract.flagged'],
                'color' => '#ef4444',
            ],
            self::CATEGORY_CONTRACT_UNMATCHED => [
                'label' => 'Key did not resolve',
                'help' => 'Someone quoted an appraisal key that does not exist, has expired, or belongs to another corporation.',
                'events' => ['buyback.contract.unmatched'],
                'color' => '#eab308',
            ],
            self::CATEGORY_CONTRACT_CANCELLED => [
                'label' => 'Cancelled or expired',
                'help' => 'The contract was cancelled, rejected or deleted, or passed its expiry date without being accepted.',
                'events' => ['buyback.contract.cancelled', 'buyback.contract.expired'],
                'color' => '#eab308',
            ],
            self::CATEGORY_CONTRACT_NUDGE => [
                'label' => 'Waiting too long',
                'help' => 'A matched contract is still sitting unaccepted past the auto-nudge window.',
                'events' => ['buyback.contract.nudge'],
                'color' => '#eab308',
            ],
            self::CATEGORY_PRICE_PROVIDER => [
                'label' => 'Pricing problems',
                'help' => 'The price provider stopped answering, and again when it answers. Meanwhile quotes use the fallback provider or the last cached prices.',
                'events' => ['buyback.pricing.failing', 'buyback.pricing.recovered'],
                'color' => '#ef4444',
            ],
            self::CATEGORY_CONTRACT_FEED => [
                'label' => 'Contract feed',
                'help' => 'SeAT can no longer read the contracts made to your target (no token with the contracts scope, or the sync keeps failing), and again when it can. Until then new contracts go unseen.',
                'events' => ['buyback.feed.failing', 'buyback.feed.recovered'],
                'color' => '#ef4444',
            ],
        ];
    }

    /**
     * The categories arranged into labelled boxes, so the form reads by
     * concern instead of as one flat list of keys.
     *
     * @return array<int, array{title: string, icon: string, keys: array}>
     */
    public static function categoryGroups(): array
    {
        return [
            [
                'title' => 'Normal buyback flow',
                'icon' => 'fa-exchange-alt',
                'keys' => [self::CATEGORY_CONTRACT_MATCHED, self::CATEGORY_CONTRACT_COMPLETED],
            ],
            [
                'title' => 'Needs a director',
                'icon' => 'fa-exclamation-triangle',
                'keys' => [self::CATEGORY_CONTRACT_FLAGGED, self::CATEGORY_CONTRACT_UNMATCHED],
            ],
            [
                'title' => 'Stalled and cancelled',
                'icon' => 'fa-clock',
                'keys' => [self::CATEGORY_CONTRACT_CANCELLED, self::CATEGORY_CONTRACT_NUDGE],
            ],
            [
                'title' => 'Prices and contracts not coming in',
                'icon' => 'fa-plug',
                'keys' => [self::CATEGORY_PRICE_PROVIDER, self::CATEGORY_CONTRACT_FEED],
            ],
        ];
    }

    /**
     * What each detail a webhook can leave out covers, for the form and the
     * webhook list.
     *
     * @return array<string, array{label: string, help: string}>
     */
    public static function detailMeta(): array
    {
        return [
            self::DETAIL_PRICES => [
                'label' => 'Prices',
                'help' => 'The quote, the asked price and the haul fee, in the title and the fields.',
            ],
            self::DETAIL_FLAGS => [
                'label' => 'Review flags',
                'help' => 'Why a contract needs review.',
            ],
            self::DETAIL_SELLER => [
                'label' => 'Seller\'s character',
                'help' => 'Who made the contract, and the member named on a member\'s alt flag.',
            ],
            self::DETAIL_KEY_MARKET => [
                'label' => 'Key, market and send-to',
                'help' => 'The appraisal key, the market it was priced at, and who the contract goes to.',
            ],
        ];
    }

    public static function detailLabel(string $detail): string
    {
        return self::detailMeta()[$detail]['label'] ?? $detail;
    }

    /**
     * Readable label for a category key, falling back to the raw key.
     */
    public static function categoryLabel(string $category): string
    {
        return self::categoryMeta()[$category]['label'] ?? $category;
    }

    /**
     * Badge colour for a category. Deliberately the same palette the Discord
     * embeds use, so a category recognised by its colour in the settings UI
     * arrives in Discord wearing the same one.
     */
    public static function categoryColor(string $category): string
    {
        return self::categoryMeta()[$category]['color'] ?? '#6366f1';
    }

    /**
     * Readable label for a fully qualified event name (buyback.contract.*),
     * resolved through whichever category routes it. Falls back to the last
     * segment of the event name so nothing ever renders as a bare key.
     */
    public static function eventLabel(string $eventName): string
    {
        foreach (self::categoryMeta() as $meta) {
            if (in_array($eventName, $meta['events'], true)) {
                return $meta['label'];
            }
        }

        $tail = substr($eventName, strrpos($eventName, '.') + 1);

        return ucfirst(str_replace('_', ' ', $tail));
    }

    /**
     * Badge colour for a fully qualified event name, resolved through the
     * category that routes it.
     */
    public static function eventColor(string $eventName): string
    {
        foreach (self::categoryMeta() as $meta) {
            if (in_array($eventName, $meta['events'], true)) {
                return $meta['color'];
            }
        }

        return '#6366f1';
    }

    protected $table = 'buyback_manager_webhooks';

    protected $fillable = [
        'corporation_id',
        'name',
        'url',
        'enabled',
        'role_mention',
        'categories',
        'seller_mention_categories',
        'hidden_details',
    ];

    protected $casts = [
        'corporation_id' => 'integer',
        'url' => EncryptedSecret::class,
        'enabled' => 'boolean',
        'categories' => 'array',
        'seller_mention_categories' => 'array',
        'hidden_details' => 'array',
    ];

    /**
     * Whether a post on this category also pings the seller. A category
     * that is not about one contract never does, whatever is stored.
     */
    public function pingsSellerFor(string $category): bool
    {
        return in_array($category, self::SELLER_CATEGORIES, true)
            && in_array($category, $this->seller_mention_categories ?? [], true);
    }

    /** Whether this webhook leaves this detail out of its posts. */
    public function hides(string $detail): bool
    {
        return in_array($detail, $this->hidden_details ?? [], true);
    }

    public function corporation(): BelongsTo
    {
        return $this->belongsTo(CorporationInfo::class, 'corporation_id', 'corporation_id');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(BuybackNotificationLog::class, 'webhook_id');
    }

    public function scopeEnabled($query)
    {
        return $query->where('enabled', true);
    }

    public function scopeForCategory($query, string $category)
    {
        // JSON array contains check, which works on MySQL 5.7+ / MariaDB 10.2+.
        // The categories column is cast to array on read; this scope
        // uses JSON_CONTAINS for DB-level filtering rather than a
        // PHP-side post-filter.
        return $query->whereJsonContains('categories', $category);
    }

    public function scopeMatchingCorp($query, int $corporationId)
    {
        return $query->where(function ($q) use ($corporationId) {
            $q->whereNull('corporation_id')
              ->orWhere('corporation_id', $corporationId);
        });
    }
}
