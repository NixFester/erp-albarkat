@php
    use App\Filament\Support\RupiahInput;

    $data = $this->getOverviewData();
    $detail = $data['detail'];
@endphp

<x-filament-widgets::widget>
    <div class="space-y-4">
        {{-- 2x2 Transparent-Canvas Clickable KPI Cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            {{-- Featured Velvet Emerald Hero Card --}}
            <button
                type="button"
                wire:click="selectMetric('sales_today')"
                class="text-left rounded-2xl border bg-gradient-to-br from-[#0E4A36] via-[#146B4E] to-[#082F22] p-5 shadow-md text-white transition hover:-translate-y-0.5 hover:shadow-lg cursor-pointer {{ $selectedMetric === 'sales_today' ? 'border-[#F4D58D] ring-2 ring-[#D4A853]' : 'border-[#E8C574]/45' }}"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#F4D58D]">Penjualan Hari Ini</span>
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-white/10 text-[#F4D58D] border border-[#E8C574]/30">
                        <x-filament::icon icon="heroicon-o-banknotes" class="h-5 w-5" />
                    </span>
                </div>
                <div class="mt-2.5 text-2xl font-bold text-white tabular-nums">
                    {{ RupiahInput::format($data['sales_today']) }}
                </div>
                <div class="mt-2 flex items-center gap-1.5 text-xs text-[#DFF2E8]">
                    <x-filament::icon icon="heroicon-m-arrow-trending-up" class="h-4 w-4 text-[#F4D58D]" />
                    <span>Invoice aktif hari ini · {{ $selectedMetric === 'sales_today' ? 'Detail terbuka' : 'Klik untuk detail' }}</span>
                </div>
            </button>

            <button
                type="button"
                wire:click="selectMetric('expenses_today')"
                class="text-left relative overflow-hidden rounded-2xl border bg-gradient-to-br from-white via-[#F8FBF9] to-[#FBF6EC] p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md cursor-pointer {{ $selectedMetric === 'expenses_today' ? 'border-[#14634A] ring-2 ring-[#14634A]' : 'border-[#D4DDD7]' }}"
            >
                <div class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#14634A] to-[#D4A853]"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#3B4D45]">Pengeluaran Hari Ini</span>
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-amber-50 text-[#925E0A] border border-amber-200/80">
                        <x-filament::icon icon="heroicon-o-arrow-up-circle" class="h-5 w-5" />
                    </span>
                </div>
                <div class="mt-2.5 text-2xl font-bold text-[#0F241C] tabular-nums">
                    {{ RupiahInput::format($data['expenses_today']) }}
                </div>
                <div class="mt-2 flex items-center gap-1.5 text-xs text-[#3B4D45]">
                    <x-filament::icon icon="heroicon-m-receipt-percent" class="h-4 w-4 text-[#925E0A]" />
                    <span>Total biaya keluar hari ini · {{ $selectedMetric === 'expenses_today' ? 'Detail terbuka' : 'Klik untuk detail' }}</span>
                </div>
            </button>

            <button
                type="button"
                wire:click="selectMetric('unbanked_cash')"
                class="text-left relative overflow-hidden rounded-2xl border bg-gradient-to-br from-white via-[#F8FBF9] to-[#FBF6EC] p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md cursor-pointer {{ $selectedMetric === 'unbanked_cash' ? 'border-[#14634A] ring-2 ring-[#14634A]' : 'border-[#D4DDD7]' }}"
            >
                <div class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#14634A] to-[#D4A853]"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#3B4D45]">Kas Tunai Belum Disetor</span>
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-emerald-50 text-[#14634A] border border-emerald-200/80">
                        <x-filament::icon icon="heroicon-o-building-library" class="h-5 w-5" />
                    </span>
                </div>
                <div class="mt-2.5 text-2xl font-bold text-[#0F241C] tabular-nums">
                    {{ RupiahInput::format($data['unbanked_cash']) }}
                </div>
                <div class="mt-2 flex items-center gap-1.5 text-xs text-[#3B4D45]">
                    <x-filament::icon icon="heroicon-m-clock" class="h-4 w-4 text-[#925E0A]" />
                    <span>Menunggu setor bank · {{ $selectedMetric === 'unbanked_cash' ? 'Detail terbuka' : 'Klik untuk detail' }}</span>
                </div>
            </button>

            <button
                type="button"
                wire:click="selectMetric('total_piutang')"
                class="text-left relative overflow-hidden rounded-2xl border bg-gradient-to-br from-white via-[#F8FBF9] to-[#FBF6EC] p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md cursor-pointer {{ $selectedMetric === 'total_piutang' ? 'border-[#14634A] ring-2 ring-[#14634A]' : 'border-[#D4DDD7]' }}"
            >
                <div class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#14634A] to-[#D4A853]"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#3B4D45]">Total Piutang Belum Lunas</span>
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-rose-50 text-rose-700 border border-rose-200/80">
                        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-5 w-5" />
                    </span>
                </div>
                <div class="mt-2.5 text-2xl font-bold {{ $data['total_piutang'] > 0 ? 'text-rose-700' : 'text-[#0E4A36]' }} tabular-nums">
                    {{ RupiahInput::format($data['total_piutang']) }}
                </div>
                <div class="mt-2 flex items-center gap-1.5 text-xs text-[#3B4D45]">
                    <x-filament::icon icon="heroicon-m-document-text" class="h-4 w-4 text-[#14634A]" />
                    <span>Tagihan pelanggan &amp; piutang manual · {{ $selectedMetric === 'total_piutang' ? 'Detail terbuka' : 'Klik untuk detail' }}</span>
                </div>
            </button>
        </div>

        {{-- Drill-Down Detail Panel --}}
        @if ($detail)
            <div class="rounded-2xl border-2 border-[#C68B2C]/55 bg-gradient-to-b from-white to-[#FCFBF8] shadow-md overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#C68B2C]/35 bg-gradient-to-r from-[#0E4A36] to-[#146B4E] px-5 py-3.5 text-white">
                    <div>
                        <h3 class="albarkat-display flex items-center gap-2 text-lg font-bold text-white">
                            <x-filament::icon icon="heroicon-o-magnifying-glass-circle" class="h-5 w-5 text-[#F4D58D]" />
                            <span>{{ $detail['title'] }}</span>
                        </h3>
                        <p class="text-xs text-[#DFF2E8] mt-0.5">{{ $detail['subtitle'] }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <a
                            href="{{ $detail['all_url'] }}"
                            class="inline-flex items-center gap-1 rounded-lg border border-[#E8C574]/55 bg-white/10 px-3 py-1.5 text-xs font-semibold text-[#F4D58D] hover:bg-white/20"
                        >
                            <span>{{ $detail['all_label'] }}</span>
                            <x-filament::icon icon="heroicon-m-arrow-right" class="h-3.5 w-3.5" />
                        </a>
                        <button
                            type="button"
                            wire:click="clearMetric"
                            class="inline-flex items-center gap-1 rounded-lg border border-white/25 bg-white/10 px-3 py-1.5 text-xs font-semibold text-white hover:bg-white/20"
                        >
                            <x-filament::icon icon="heroicon-o-x-mark" class="h-4 w-4" />
                            <span>Tutup Detail</span>
                        </button>
                    </div>
                </div>

                <div class="divide-y divide-[#E4EBE6]">
                    @forelse ($detail['rows'] as $row)
                        <a
                            href="{{ $row['url'] }}"
                            class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm transition hover:bg-[#F2F8F4]"
                        >
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-[#0E4A36]">{{ $row['title'] }}</span>
                                    <span class="rounded-full bg-[#EAF3EE] px-2 py-0.5 text-xs font-semibold text-[#0E3A2B]">{{ $row['badge'] }}</span>
                                </div>
                                <div class="text-xs text-[#3B4D45] mt-0.5">{{ $row['meta'] }}</div>
                            </div>
                            <span class="font-bold tabular-nums text-[#0F241C]">{{ RupiahInput::format($row['amount']) }}</span>
                        </a>
                    @empty
                        <div class="px-5 py-6 text-center text-sm text-[#3B4D45]">
                            Belum ada data pada kategori ini.
                        </div>
                    @endforelse
                </div>
            </div>
        @endif
    </div>
</x-filament-widgets::widget>
