<?php

namespace BuybackManager\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Local ledger of type IDs Buyback Manager has subscribed to Manager
 * Core's pricing service per market and provider.
 *
 * Powers the "lazy on encounter" subscription pattern: every time
 * PriceProviderService asks MC for prices on a list of type IDs, it
 * diffs against this ledger via missingFrom() and only subscribes the
 * genuinely new ones.
 *
 * The provider is '' for the market's own prices (pricing.subscribeTypes),
 * or the provider a corporation named for the market
 * (pricing.subscribeVariants). The two are separate subscriptions in
 * Manager Core, so they are separate rows here.
 *
 * The ledger is Buyback's own record of what it has asked Manager Core to
 * price. It does nothing while Manager Core is uninstalled, and after a
 * reinstall it is how every subscription is sent again.
 */
class BuybackSubscribedType extends Model
{
    protected $table = 'buyback_manager_subscribed_types';

    protected $fillable = [
        'type_id',
        'market',
        'provider',
        'subscribed_at',
    ];

    protected $casts = [
        'type_id' => 'integer',
        'subscribed_at' => 'datetime',
    ];

    /**
     * Return the subset of $typeIds that have NOT yet been subscribed to
     * MC for the given market and provider. Result is the input typeIds
     * (as ints), minus anything already in the ledger.
     *
     * Empty input returns empty output.
     *
     * @param int[]  $typeIds
     * @return int[]
     */
    public static function missingFrom(array $typeIds, string $market, string $provider = ''): array
    {
        if (empty($typeIds)) {
            return [];
        }

        $known = static::where('market', $market)
            ->where('provider', $provider)
            ->whereIn('type_id', $typeIds)
            ->pluck('type_id')
            ->map(fn($id) => (int) $id)
            ->all();

        $knownSet = array_flip($known);

        return array_values(array_filter(
            array_map('intval', $typeIds),
            fn($id) => !isset($knownSet[$id])
        ));
    }

    /**
     * Idempotently mark a list of type IDs as subscribed in the given
     * market through the given provider. Uses insertOrIgnore so concurrent
     * callers can't double-write the unique (type_id, market, provider) key.
     *
     * @param int[] $typeIds
     */
    public static function markSubscribed(array $typeIds, string $market, string $provider = ''): void
    {
        if (empty($typeIds)) {
            return;
        }

        $now = now();
        $rows = array_map(fn($id) => [
            'type_id' => (int) $id,
            'market' => $market,
            'provider' => $provider,
            'subscribed_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], $typeIds);

        DB::table('buyback_manager_subscribed_types')->insertOrIgnore($rows);
    }
}
