<?php

namespace BuybackManager\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The pages every member uses: Appraisal, My Appraisals, My Buybacks and
 * Help. Any of the three permissions opens them, and View is the one a line
 * member holds. The public page needs no login and is not behind this.
 */
class UsesBuyback
{
    public const PERMISSIONS = ['buyback-manager.view', 'buyback-manager.settings', 'buyback-manager.admin'];

    public function handle(Request $request, Closure $next)
    {
        if (self::allows($request->user())) {
            return $next($request);
        }

        throw new AccessDeniedHttpException('Buyback Manager needs the View permission. A SeAT admin gives it through a role.');
    }

    public static function allows($user): bool
    {
        foreach (self::PERMISSIONS as $permission) {
            if ($user && $user->can($permission)) {
                return true;
            }
        }

        return false;
    }
}
