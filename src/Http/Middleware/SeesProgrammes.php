<?php

namespace BuybackManager\Http\Middleware;

use BuybackManager\Http\Controllers\Traits\ScopesCorporationAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Contracts, Statistics and Analytics: a programme's own pages. They open
 * for any of the three permissions, and each shows only the programmes its
 * reader is named on, a viewer's with view and a manager's with settings;
 * an admin sees them all. Someone named on none, as a line member is, has
 * nothing to see there and is sent to My Buybacks, which shows their own.
 */
class SeesProgrammes
{
    use ScopesCorporationAccess;

    public const PERMISSIONS = UsesBuyback::PERMISSIONS;

    public function handle(Request $request, Closure $next)
    {
        if (! UsesBuyback::allows($request->user())) {
            throw new AccessDeniedHttpException('Buyback Manager\'s contracts need the view, settings or admin permission.');
        }

        if ($this->allowedCorporationIds($request) === []) {
            return redirect()->route('buyback-manager.my-buybacks.index')->with('bb_not_named', true);
        }

        return $next($request);
    }
}
