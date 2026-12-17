<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

class SetIndonesianLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        date_default_timezone_set('Asia/Jakarta');
        app()->setLocale('id');
        Carbon::setLocale('id');

        return $next($request);
    }
}
