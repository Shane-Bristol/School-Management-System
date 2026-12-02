<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTwoFactorForAdmins
{
    /**
     * Administrators must have confirmed two-factor authentication.
     * Until they do, they can only reach the pages needed to set it up.
     *
     * This is the friendly layer (it explains and redirects). The hard layer is
     * User::isAdmin(), which treats an admin without two-factor as having no
     * privileges at all, so nothing admin-only works even if a request gets past here.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user
            && $user->is_active
            && $user->hasAdminRole()
            && $user->two_factor_confirmed_at === null
            && ! $this->isAllowedWithoutTwoFactor($request)
        ) {
            // Flux toasts only work inside Livewire components, so a plain flash is used here.
            return redirect()
                ->route('security.edit')
                ->with('two_factor_required', true);
        }

        return $next($request);
    }

    /**
     * Pages and endpoints an admin needs in order to finish setting up two-factor.
     */
    protected function isAllowedWithoutTwoFactor(Request $request): bool
    {
        return $request->is(
            'settings/security',
            'settings/security/*',
            'user/*',
            'two-factor-challenge',
            'logout',
            'livewire*',
            'up',
            '.well-known/*',
        );
    }
}
