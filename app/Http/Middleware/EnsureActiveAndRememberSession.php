<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAndRememberSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $panel = Filament::getCurrentOrDefaultPanel();
        $guardName = $panel?->getAuthGuard() ?? config('auth.defaults.guard', 'web');
        $guard = Auth::guard($guardName);
        $user = $guard->user();

        if ($user instanceof User && ! ($user->is_active ?? true)) {
            $guard->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            Notification::make()
                ->danger()
                ->title('Akun Dinonaktifkan')
                ->body('Akun Anda sedang dinonaktifkan. Hubungi Super Admin.')
                ->send();

            return redirect()->to(Filament::getLoginUrl() ?? '/baru/login');
        }

        if ($user && method_exists($guard, 'getRecallerName')) {
            $recallerName = $guard->getRecallerName();
            $rawCookie = $request->cookies->get($recallerName);

            if (is_string($rawCookie) && $rawCookie !== '' && $request->hasSession()) {
                $lastRefreshed = (int) $request->session()->get('remember_cookie_refreshed_at', 0);

                if ($lastRefreshed === 0 || $lastRefreshed < now()->subDay()->timestamp) {
                    Cookie::queue(
                        name: $recallerName,
                        value: $rawCookie,
                        minutes: 576000,
                        path: config('session.path', '/'),
                        domain: config('session.domain'),
                        secure: config('session.secure'),
                        httpOnly: true,
                        raw: false,
                        sameSite: config('session.same_site', 'lax'),
                    );

                    $request->session()->put('remember_cookie_refreshed_at', now()->timestamp);
                }
            }
        }

        return $next($request);
    }
}
