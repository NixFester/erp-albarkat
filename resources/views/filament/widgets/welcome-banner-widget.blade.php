@php
    $banner = $this->getBannerData();
@endphp

<x-filament-widgets::widget>
    <div
        class="relative overflow-hidden rounded-2xl border border-[#D8B268]/50 bg-gradient-to-br from-[#0A3526] via-[#135A42] to-[#062218] p-7 text-white shadow-xl ring-1 ring-inset ring-[#E8C574]/25"
    >
        {{-- Royal emerald & champagne radial glows + woven diamond carpet motif --}}
        <div class="pointer-events-none absolute -top-24 -right-24 h-80 w-80 rounded-full bg-[#E8C574]/20 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-24 -left-24 h-72 w-72 rounded-full bg-[#249A71]/25 blur-3xl"></div>
        <svg
            aria-hidden="true"
            class="pointer-events-none absolute inset-0 h-full w-full opacity-[0.07]"
            xmlns="http://www.w3.org/2000/svg"
        >
            <defs>
                <pattern id="albarkat-motif" width="36" height="36" patternUnits="userSpaceOnUse">
                    <path d="M18 0 L36 18 L18 36 L0 18 Z" fill="none" stroke="#E8C574" stroke-width="1" />
                    <circle cx="18" cy="18" r="2" fill="#E8C574" />
                </pattern>
            </defs>
            <rect width="100%" height="100%" fill="url(#albarkat-motif)" />
        </svg>

        <div class="relative z-10 flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="inline-flex items-center gap-2 rounded-full border border-[#E8C574]/45 bg-[#E8C574]/12 px-3.5 py-1 text-[10px] font-bold tracking-[0.18em] uppercase text-[#F4D58D]">
                    <x-filament::icon icon="heroicon-m-sparkles" class="h-3.5 w-3.5 text-[#F4D58D]" />
                    <span>Al-Barkat Oriental Carpets</span>
                </div>

                <h2 class="albarkat-display mt-3.5 text-2xl font-bold tracking-tight text-white sm:text-3xl" style="color: #ffffff;">
                    Selamat Datang, {{ $banner['user_name'] }}
                </h2>

                <div class="mt-3 flex flex-wrap items-center gap-2.5 text-sm text-[#E5F0EA]">
                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-white/20 bg-white/10 px-3 py-1 font-medium text-white backdrop-blur-xs">
                        <x-filament::icon icon="heroicon-o-building-storefront" class="h-4 w-4 text-[#F4D58D]" />
                        {{ $banner['store_name'] }}
                    </span>
                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-white/20 bg-white/10 px-3 py-1 font-medium text-white backdrop-blur-xs">
                        <x-filament::icon icon="heroicon-o-identification" class="h-4 w-4 text-[#F4D58D]" />
                        {{ $banner['role_label'] }}
                    </span>
                    <span class="h-4 w-px bg-[#E8C574]/45 hidden sm:inline-block"></span>
                    <span class="text-[#F4D58D] font-medium">
                        {{ $banner['today_date'] }}
                    </span>
                </div>
            </div>

            <div class="shrink-0">
                <a
                    href="{{ $banner['cta_url'] }}"
                    class="inline-flex items-center justify-center gap-2 rounded-xl border border-[#F6DF9C]/60 bg-gradient-to-b from-[#F2D384] via-[#DCA843] to-[#BC8422] px-5 py-3 text-sm font-bold text-[#0F241C] shadow-lg transition hover:brightness-105"
                >
                    <span>{{ $banner['cta_label'] }}</span>
                    <x-filament::icon icon="heroicon-o-arrow-right" class="h-4 w-4" />
                </a>
            </div>
        </div>
    </div>
</x-filament-widgets::widget>
