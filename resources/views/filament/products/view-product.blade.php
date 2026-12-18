@php
    use App\Filament\Resources\ProductResource;
    use App\Filament\Support\QtyFormatter;
    use App\Filament\Support\RupiahInput;

    $canViewAllStores = ProductResource::canViewAllStoreStocks();
    $canViewCostPrice = ProductResource::canViewCostPrice();
    $variants = $this->getVariantCards();
    $availability = $this->getAvailabilityData();
    $stockScopeLabel = $canViewAllStores ? 'Semua Cabang' : (auth()->user()?->store?->name ?? 'Cabang Ini');
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        <div class="grid grid-cols-1 gap-6 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($variants as $variant)
                <div class="flex flex-col overflow-hidden rounded-2xl border border-[#D4DDD7] bg-gradient-to-b from-white to-[#FCFBF8] shadow-xs">
                    {{-- Carpet Visual --}}
                    <div class="aspect-[4/3] w-full bg-[#EAF3EE] overflow-hidden">
                        @if ($variant['image_url'])
                            <img
                                src="{{ $variant['image_url'] }}"
                                alt="{{ $variant['name'] }}"
                                class="h-full w-full object-cover"
                            />
                        @else
                            <div class="flex h-full w-full flex-col items-center justify-center text-[#3B4D45]">
                                <x-filament::icon icon="heroicon-o-photo" class="h-12 w-12 text-[#14634A]/60" />
                                <span class="mt-2 text-xs font-medium">Belum ada foto karpet</span>
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-1 flex-col justify-between p-5">
                        <div>
                            <div class="flex items-start justify-between gap-2">
                                <h3 class="albarkat-display text-lg font-bold text-[#0F241C]">
                                    {{ $variant['name'] }}
                                </h3>
                                @if ($variant['ketebalan'])
                                    <span class="shrink-0 rounded-full bg-gradient-to-r from-[#EAF3EE] to-[#FBF6EC] px-2.5 py-0.5 text-xs font-semibold text-[#0E4A36] border border-[#C68B2C]/35">
                                        Ketebalan: {{ $variant['ketebalan'] }}
                                    </span>
                                @endif
                            </div>

                            <div class="mt-4">
                                <div class="text-xs font-bold uppercase tracking-wide text-[#3B4D45] mb-2">
                                    Ukuran &amp; Stok ({{ $stockScopeLabel }})
                                </div>
                                <div class="space-y-2">
                                    @forelse ($variant['sizes'] as $size)
                                        <div class="flex items-start justify-between gap-2 rounded-lg border border-[#D4DDD7] bg-gradient-to-r from-[#F4F8F5] to-[#FBF8F0] px-3 py-2 text-sm">
                                            <div class="flex flex-col gap-1.5">
                                                <div class="flex flex-wrap items-center gap-2">
                                                    <span class="font-semibold text-[#0F241C]">{{ $size['size'] }}</span>
                                                    <span class="rounded bg-[#EAF3EE] px-1.5 py-0.5 text-[11px] font-semibold text-[#0E4A36]">{{ $size['unit'] }}</span>
                                                </div>
                                                @if (($size['original_price'] ?? null) !== null)
                                                    <span class="inline-flex w-fit items-center gap-1 rounded bg-amber-50 px-1.5 py-0.5 text-[11px] font-semibold text-amber-800 border border-amber-200 tabular-nums">
                                                        <x-filament::icon icon="heroicon-m-tag" class="h-3 w-3 text-amber-700" />
                                                        Harga Original: {{ RupiahInput::format($size['original_price']) }}
                                                    </span>
                                                @endif
                                                @if ($canViewCostPrice && ($size['cost_price'] ?? null) !== null)
                                                    <span class="inline-flex w-fit items-center gap-1 rounded bg-sky-50 px-1.5 py-0.5 text-[11px] font-semibold text-sky-800 border border-sky-200 tabular-nums">
                                                        <x-filament::icon icon="heroicon-m-banknotes" class="h-3 w-3 text-sky-700" />
                                                        Harga Pokok / Modal: {{ RupiahInput::format($size['cost_price']) }}
                                                    </span>
                                                @endif
                                            </div>
                                            <span class="shrink-0 rounded-md px-2 py-0.5 text-xs font-bold tabular-nums {{ $size['qty'] > 0 ? 'bg-[#0E4A36]/12 text-[#0E4A36]' : 'bg-stone-200 text-stone-700' }}">
                                                Stok: {{ QtyFormatter::format($size['qty']) }} {{ $size['unit'] }}
                                            </span>
                                        </div>
                                    @empty
                                        <p class="text-sm text-[#3B4D45]">Belum ada ukuran terdaftar.</p>
                                    @endforelse
                                </div>
                            </div>
                        </div>

                        @if ($canViewAllStores)
                            <div class="mt-5 pt-4 border-t border-[#E4EBE6]">
                                <button
                                    type="button"
                                    wire:click="openAvailability({{ $variant['id'] }})"
                                    class="w-full inline-flex items-center justify-center gap-2 rounded-xl border border-[#C68B2C]/55 bg-gradient-to-r from-[#F2F8F4] to-[#FFF8E7] px-4 py-2.5 text-sm font-bold text-[#0E4A36] hover:brightness-98 transition"
                                >
                                    <x-filament::icon icon="heroicon-o-building-storefront" class="h-4 w-4 text-[#B87D14]" />
                                    Cek Ketersediaan Cabang
                                </button>
                            </div>
                        @endif
                    </div>
                </div>
            @empty
                <div class="col-span-full rounded-2xl border border-[#D4DDD7] bg-white p-10 text-center text-[#3B4D45]">
                    Belum ada varian untuk karpet ini.
                </div>
            @endforelse
        </div>
    </div>

    {{-- Cross-branch Stock Availability Modal (Vertical Layout, Super Admin Only) --}}
    @if ($canViewAllStores && $showAvailabilityModal && $availability)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-[#041A12]/65 p-4 backdrop-blur-xs">
            <div class="w-full max-w-xl rounded-2xl border border-[#D4DDD7] bg-gradient-to-b from-white to-[#FCFBF8] p-6 shadow-2xl">
                <div class="flex items-start justify-between border-b border-[#E4EBE6] pb-4">
                    <div>
                        <h3 class="albarkat-display text-lg font-bold text-[#0F241C]">
                            Ketersediaan Stok: {{ $availability['product_name'] }} — {{ $availability['variant_name'] }}
                        </h3>
                        @if ($availability['ketebalan'])
                            <p class="text-sm text-[#3B4D45] mt-0.5">Ketebalan: {{ $availability['ketebalan'] }}</p>
                        @endif
                    </div>
                    <button
                        type="button"
                        wire:click="closeAvailability"
                        class="rounded-lg p-1.5 text-[#3B4D45] hover:bg-[#EAF3EE]"
                    >
                        <x-filament::icon icon="heroicon-o-x-mark" class="h-5 w-5" />
                    </button>
                </div>

                <div class="mt-4 max-h-[65vh] overflow-y-auto space-y-4 pr-1">
                    @forelse ($availability['sizes'] as $size)
                        <div class="overflow-hidden rounded-xl border border-[#D4DDD7] bg-white">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#C68B2C]/35 bg-gradient-to-r from-[#EAF3EE] via-[#F2F7F4] to-[#FBF6EC] px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <x-filament::icon icon="heroicon-o-arrows-pointing-out" class="h-4 w-4 text-[#14634A]" />
                                    <span class="font-bold text-[#0F241C]">Ukuran {{ $size['size'] }}</span>
                                    <span class="rounded bg-white/80 px-2 py-0.5 text-xs font-semibold text-[#0E4A36] border border-[#D4DDD7]">{{ $size['unit'] }}</span>
                                </div>
                                <span class="rounded-full bg-[#0E4A36] px-2.5 py-0.5 text-xs font-bold text-white tabular-nums">
                                    Total: {{ QtyFormatter::format($size['total']) }} {{ $size['unit'] }}
                                </span>
                            </div>

                            <div class="divide-y divide-[#E4EBE6]">
                                @foreach ($availability['stores'] as $store)
                                    @php $qty = (float) ($size['by_store'][$store->id] ?? 0); @endphp
                                    <div class="flex items-center justify-between px-4 py-2.5 text-sm hover:bg-[#F2F8F4]">
                                        <span class="flex items-center gap-2 font-medium text-[#0F241C]">
                                            <x-filament::icon icon="heroicon-o-building-storefront" class="h-4 w-4 text-[#14634A]" />
                                            <span>{{ $store->name }}</span>
                                        </span>
                                        <span class="rounded-md px-2.5 py-0.5 text-xs font-bold tabular-nums {{ $qty > 0 ? 'bg-emerald-100 text-[#0E4A36]' : 'bg-stone-100 text-[#64746C]' }}">
                                            {{ QtyFormatter::format($qty) }} {{ $size['unit'] }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <div class="rounded-xl border border-[#D4DDD7] bg-white p-6 text-center text-sm text-[#3B4D45]">
                            Belum ada ukuran terdaftar untuk varian ini.
                        </div>
                    @endforelse
                </div>

                <div class="mt-5 flex justify-end border-t border-[#E4EBE6] pt-4">
                    <button
                        type="button"
                        wire:click="closeAvailability"
                        class="rounded-xl bg-gradient-to-r from-[#167355] to-[#0D4B37] px-4 py-2 text-sm font-semibold text-white shadow-xs hover:brightness-105"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </div>
    @endif
</x-filament-panels::page>
