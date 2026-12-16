<?php

namespace BuybackManager\Services;

use BuybackManager\Models\BuybackContract;
use Seat\Eveapi\Models\Contracts\ContractDetail;
use Seat\Eveapi\Models\Sde\InvType;

/**
 * What a contract holds against what its quote priced, item by item. The
 * review flag only says the two differ, and the contract's own item list
 * shows the quote, since that is the payout record, so without this nothing
 * on screen says where they differ.
 */
final class ContractItemCheck
{
    public const AS_QUOTED = 'as_quoted';
    public const MORE = 'more';
    public const FEWER = 'fewer';
    public const MISSING = 'missing';
    public const NOT_QUOTED = 'not_quoted';
    public const NOT_BOUGHT = 'not_bought';

    /**
     * What the issuer hands over, summed per type because EVE splits stacks
     * across contract lines. Lines with is_included false are items asked
     * for in return, not offered.
     *
     * @param  iterable<object>  $lines  SeAT's contract_items rows
     * @return array<int, int>  type_id => quantity
     */
    public static function includedItems(iterable $lines): array
    {
        $items = [];
        foreach ($lines as $line) {
            if (! (bool) ($line->is_included ?? true)) {
                continue;
            }
            $typeId = (int) $line->type_id;
            $items[$typeId] = ($items[$typeId] ?? 0) + (int) $line->quantity;
        }

        return $items;
    }

    /**
     * The quote's lines against SeAT's copy of the contract, or null when
     * there is no quote to hold it against.
     *
     * A difference is valued at the quote's own price for that item, worked
     * out from the line's total because the stored unit price is rounded to
     * the cent and a big stack would carry the rounding. An item the quote
     * never priced has no value here. One the appraisal turned away is listed
     * but is no difference, as the review flag ignores it too.
     *
     * @return array{read: bool, differs: bool, rows: list<array{type_id: int, name: string, quoted: int, held: int, difference: int, value_difference: ?float, state: string}>, quoted_value: float, held_value: float, value_difference: float, not_quoted: int}|null
     */
    public static function forContract(BuybackContract $contract, ?ContractDetail $detail = null): ?array
    {
        if (! $contract->isMatched() || $contract->items->isEmpty()) {
            return null;
        }

        $quoted = [];
        $names = [];
        foreach ($contract->items as $item) {
            $typeId = (int) $item->type_id;
            $quoted[$typeId]['quantity'] = ($quoted[$typeId]['quantity'] ?? 0) + (int) $item->quantity;
            $quoted[$typeId]['total'] = ($quoted[$typeId]['total'] ?? 0.0) + (float) $item->total_value;
            if ($item->relationLoaded('type') && $item->type) {
                $names[$typeId] = (string) $item->type->typeName;
            }
        }

        $held = self::includedItems(self::lines($contract, $detail));

        $turnedAway = [];
        foreach (($contract->appraisal->excluded_json ?? []) as $excluded) {
            $turnedAway[(int) ($excluded['type_id'] ?? 0)] = true;
        }

        $names += self::names(array_diff(array_keys($quoted + $held), array_keys($names)));

        $rows = [];
        $quotedValue = 0.0;
        $heldValue = 0.0;
        $notQuoted = 0;
        $differs = false;

        foreach (array_keys($quoted + $held) as $typeId) {
            $quantity = $quoted[$typeId]['quantity'] ?? 0;
            $inContract = $held[$typeId] ?? 0;
            $unitValue = $quantity > 0 ? $quoted[$typeId]['total'] / $quantity : null;

            if ($quantity === 0) {
                $state = isset($turnedAway[$typeId]) ? self::NOT_BOUGHT : self::NOT_QUOTED;
            } elseif ($inContract === $quantity) {
                $state = self::AS_QUOTED;
            } elseif ($inContract === 0) {
                $state = self::MISSING;
            } else {
                $state = $inContract > $quantity ? self::MORE : self::FEWER;
            }

            if ($unitValue !== null) {
                $quotedValue += $quoted[$typeId]['total'];
                $heldValue += $inContract * $unitValue;
            }
            if ($state === self::NOT_QUOTED) {
                $notQuoted++;
            }
            if (! in_array($state, [self::AS_QUOTED, self::NOT_BOUGHT], true)) {
                $differs = true;
            }

            $rows[] = [
                'type_id' => $typeId,
                'name' => $names[$typeId] ?? ('Type #' . $typeId),
                'quoted' => $quantity,
                'held' => $inContract,
                'difference' => $inContract - $quantity,
                'value_difference' => $unitValue !== null ? ($inContract - $quantity) * $unitValue : null,
                'state' => $state,
            ];
        }

        // Differences first, largest by value, so the one that matters is on
        // top; then what matches; then what the programme does not buy.
        $rank = fn (array $row) => match ($row['state']) {
            self::AS_QUOTED => 1,
            self::NOT_BOUGHT => 2,
            default => 0,
        };
        usort($rows, fn (array $a, array $b) => $rank($a) <=> $rank($b)
            ?: abs($b['value_difference'] ?? 0.0) <=> abs($a['value_difference'] ?? 0.0)
            ?: strcmp($a['name'], $b['name']));

        if ($held === []) {
            $differs = false;
        }

        return [
            'read' => $held !== [],
            'differs' => $differs,
            'rows' => $rows,
            'quoted_value' => $quotedValue,
            'held_value' => $heldValue,
            'value_difference' => $heldValue - $quotedValue,
            'not_quoted' => $notQuoted,
        ];
    }

    /** SeAT's lines for the contract, or none when SeAT has not read it or cannot be reached. */
    private static function lines(BuybackContract $contract, ?ContractDetail $detail): iterable
    {
        try {
            $detail ??= ContractDetail::with('lines')->find($contract->contract_id);
        } catch (\Throwable $e) {
            return [];
        }

        return $detail ? $detail->lines : [];
    }

    /** @return array<int, string> */
    private static function names(array $typeIds): array
    {
        if ($typeIds === []) {
            return [];
        }

        try {
            return InvType::whereIn('typeID', array_values($typeIds))->pluck('typeName', 'typeID')
                ->mapWithKeys(fn ($name, $id) => [(int) $id => (string) $name])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }
}
