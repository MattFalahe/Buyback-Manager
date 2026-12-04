<?php

namespace BuybackManager\Http\Controllers;

use BuybackManager\Models\BuybackContract;
use BuybackManager\Services\MyBuybacks;
use Illuminate\Http\Request;
use Seat\Web\Http\Controllers\Controller;

/**
 * A member's own buybacks: the contracts their characters made to any
 * programme, with what they sold and what is waiting. Nobody sees anyone
 * else's here, whatever they are named on.
 */
class MyBuybacksController extends Controller
{
    public function index(Request $request)
    {
        $characterIds = MyBuybacks::characterIds((int) $request->user()->id);
        $summary = MyBuybacks::summary($characterIds);

        $contracts = BuybackContract::with([
            'corporation',
            'issuer',
            'appraisal.setting.corporation',
            'appraisal.setting.targetCorporation',
            'appraisal.setting.character',
        ])
            ->whereIn('issuer_id', $characterIds)
            ->orderByDesc('issued_date')
            ->orderByDesc('id')
            ->paginate(25);

        return view('buyback-manager::my-buybacks.index', compact('summary', 'contracts'));
    }
}
