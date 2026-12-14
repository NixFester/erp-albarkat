@if (filament()->auth()->check())
    <div class="albarkat-sidebar-logout mt-auto px-3 pb-4 pt-3 border-t border-[#DAB362]/25">
        <form method="POST" action="{{ filament()->getLogoutUrl() }}">
            @csrf
            <button
                type="submit"
                title="Keluar"
                class="albarkat-sidebar-logout-btn flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-semibold transition"
            >
                <x-filament::icon
                    icon="heroicon-o-arrow-left-start-on-rectangle"
                    class="h-5 w-5 shrink-0 text-[#F4D58D]"
                />
                <span x-show="$store.sidebar.isOpen" class="truncate">Keluar</span>
            </button>
        </form>
    </div>
@endif
