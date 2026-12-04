<?php

namespace BuybackManager\Services;

use BuybackManager\Models\BuybackContract;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A member's own buybacks, from every character on their SeAT account.
 * Read only from the contracts Buyback Manager already tracks.
 */
final class MyBuybacks
{
    /** Months in the by-month table, this one included. */
    public const MONTHS = 12;

    /**
     * Every character on the account. A character whose token has lapsed is
     * still on it, and what it sold is still this member's.
     *
     * @return int[]
     */
    public static function characterIds(int $userId): array
    {
        return DB::table('refresh_tokens')
            ->where('user_id', $userId)
            ->pluck('character_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * What the member sold and what is still waiting. A buyback counts as
     * sold once its contract is accepted, at what the contract paid them. A
     * contract whose key matched no quote is listed on the page but left out
     * of these figures, as it is out of every programme's.
     *
     * @param int[] $characterIds
     */
    public static function summary(array $characterIds, ?Carbon $now = null): array
    {
        $now = ($now ?? Carbon::now())->copy();
        $monthStart = $now->copy()->startOfMonth();
        $since = $monthStart->copy()->subMonths(self::MONTHS - 1);

        $months = [];
        for ($i = 0; $i < self::MONTHS; $i++) {
            $month = $since->copy()->addMonths($i);
            $months[$month->format('Y-m')] = ['label' => $month->format('M Y'), 'count' => 0, 'isk' => 0.0];
        }

        $summary = [
            'sold' => ['count' => 0, 'isk' => 0.0, 'volume' => 0.0],
            'this_month' => ['count' => 0, 'isk' => 0.0],
            'waiting' => ['count' => 0, 'isk' => 0.0],
            'months' => $months,
        ];

        if ($characterIds === []) {
            return $summary;
        }

        $sold = BuybackContract::query()
            ->whereIn('issuer_id', $characterIds)
            ->whereNotNull('appraisal_id')
            ->whereIn('status', BuybackContract::COMPLETED_STATES);

        $summary['sold'] = [
            'count' => (clone $sold)->count(),
            'isk' => (float) (clone $sold)->sum('asked_price'),
            'volume' => (float) (clone $sold)->sum('total_volume'),
        ];

        $thisMonth = (clone $sold)->where('completed_date', '>=', $monthStart);
        $summary['this_month'] = [
            'count' => (clone $thisMonth)->count(),
            'isk' => (float) (clone $thisMonth)->sum('asked_price'),
        ];

        $waiting = BuybackContract::query()
            ->whereIn('issuer_id', $characterIds)
            ->whereNotNull('appraisal_id')
            ->active();
        $summary['waiting'] = [
            'count' => (clone $waiting)->count(),
            'isk' => (float) (clone $waiting)->sum('asked_price'),
        ];

        // A member sells a handful of contracts a month, so the months are
        // counted here rather than by database-specific date functions.
        foreach ((clone $sold)->where('completed_date', '>=', $since)->get(['completed_date', 'asked_price']) as $row) {
            $key = $row->completed_date?->format('Y-m');
            if ($key !== null && isset($summary['months'][$key])) {
                $summary['months'][$key]['count']++;
                $summary['months'][$key]['isk'] += (float) $row->asked_price;
            }
        }

        return $summary;
    }
}
