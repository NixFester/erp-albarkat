<?php

namespace App\Http\Responses;

use App\Filament\Pages\Dashboard;
use App\Filament\Resources\InvoicePaymentResource;
use App\Filament\Resources\ProductResource;
use Filament\Auth\Http\Responses\Contracts\LoginResponse as LoginResponseContract;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportRedirects\Redirector;

class BaruLoginResponse implements LoginResponseContract
{
    public function toResponse($request): RedirectResponse | Redirector
    {
        $role = Auth::user()?->role;

        $target = match ($role) {
            'admin_acc' => InvoicePaymentResource::getUrl(),
            'admin_gudang' => ProductResource::getUrl(),
            default => Dashboard::getUrl(),
        };

        return redirect()->intended($target ?? Filament::getUrl());
    }
}
