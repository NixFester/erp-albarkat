@php
    use App\Filament\Support\BranchScope;
    use App\Filament\Support\QtyFormatter;
    use App\Filament\Support\RupiahInput;

    $stats = $this->getStatsData();
    $detail = $this->getSelectedDetailData();
    $canFilterStore = BranchScope::canViewAllStores();
    $commission = $stats['commission_summary'];
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Filter Bar --}}
        <div class="rounded-2xl border border-[#D4DDD7] bg-gradient-to-b from-white to-[#FCFBF8] p-5 shadow-xs">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-4 items-end">
                <div>
                    <label class="flex items-center gap-1.5 text-sm font-semibold text-[#0F241C] mb-1.5">
                        <x-filament::icon icon="heroicon-o-calendar-days" class="h-4 w-4 text-[#14634A]" />
                        <span>Dari Tanggal</span>
                    </label>
                    <div class="relative">
                        <div class="flex items-center justify-between rounded-lg border border-[#C2CFC7] bg-white px-3 py-2 text-sm font-medium text-[#0F241C]">
                            <span class="tabular-nums">
                                {{ $startDate ? \Carbon\Carbon::parse($startDate)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d/m/Y (d M Y)') : '-' }}
                            </span>
                            <x-filament::icon icon="heroicon-o-calendar" class="h-4 w-4 text-[#14634A]" />
                        </div>
                        <input
                            type="date"
                            wire:model.live="startDate"
                            onclick="this.showPicker && this.showPicker()"
                            aria-label="Dari Tanggal"
                            class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                        />
                    </div>
                </div>
                <div>
                    <label class="flex items-center gap-1.5 text-sm font-semibold text-[#0F241C] mb-1.5">
                        <x-filament::icon icon="heroicon-o-calendar-days" class="h-4 w-4 text-[#14634A]" />
                        <span>Sampai Tanggal</span>
                    </label>
                    <div class="relative">
                        <div class="flex items-center justify-between rounded-lg border border-[#C2CFC7] bg-white px-3 py-2 text-sm font-medium text-[#0F241C]">
                            <span class="tabular-nums">
                                {{ $endDate ? \Carbon\Carbon::parse($endDate)->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d/m/Y (d M Y)') : '-' }}
                            </span>
                            <x-filament::icon icon="heroicon-o-calendar" class="h-4 w-4 text-[#14634A]" />
                        </div>
                        <input
                            type="date"
                            wire:model.live="endDate"
                            onclick="this.showPicker && this.showPicker()"
                            aria-label="Sampai Tanggal"
                            class="absolute inset-0 h-full w-full cursor-pointer opacity-0"
                        />
                    </div>
                </div>
                @if ($canFilterStore)
                    <div>
                        <label class="flex items-center gap-1.5 text-sm font-semibold text-[#0F241C] mb-1.5">
                            <x-filament::icon icon="heroicon-o-building-storefront" class="h-4 w-4 text-[#14634A]" />
                            <span>Cabang</span>
                        </label>
                        <select
                            wire:model.live="storeId"
                            class="w-full rounded-lg border border-[#C2CFC7] bg-white px-3 py-2 text-sm text-[#0F241C]"
                        >
                            <option value="">Semua Cabang</option>
                            @foreach ($stats['stores'] as $store)
                                <option value="{{ $store->id }}">{{ $store->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div>
                    <label class="flex items-center gap-1.5 text-sm font-semibold text-[#0F241C] mb-1.5">
                        <x-filament::icon icon="heroicon-o-presentation-chart-bar" class="h-4 w-4 text-[#14634A]" />
                        <span>Tampilan Grafik</span>
                    </label>
                    <div class="inline-flex rounded-lg border border-[#C2CFC7] bg-[#EEF4F0] p-1 w-full">
                        <button
                            type="button"
                            wire:click="$set('metric', 'revenue')"
                            class="flex-1 inline-flex items-center justify-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-semibold transition {{ $metric === 'revenue' ? 'bg-gradient-to-r from-[#0E4A36] to-[#146B4E] text-white shadow-xs' : 'text-[#0F241C] hover:bg-white' }}"
                        >
                            <x-filament::icon icon="heroicon-o-banknotes" class="h-4 w-4" />
                            <span>Nilai (Rp)</span>
                        </button>
                        <button
                            type="button"
                            wire:click="$set('metric', 'qty')"
                            class="flex-1 inline-flex items-center justify-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-semibold transition {{ $metric === 'qty' ? 'bg-gradient-to-r from-[#0E4A36] to-[#146B4E] text-white shadow-xs' : 'text-[#0F241C] hover:bg-white' }}"
                        >
                            <x-filament::icon icon="heroicon-o-cube" class="h-4 w-4" />
                            <span>Qty</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        {{-- 4 Clickable KPI Cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 2xl:grid-cols-4">
            <button
                type="button"
                wire:click="selectDetail('revenue')"
                class="text-left rounded-2xl border bg-gradient-to-br from-[#0E4A36] via-[#146B4E] to-[#082F22] p-5 shadow-md text-white transition hover:-translate-y-0.5 hover:shadow-lg cursor-pointer {{ $selectedDetailType === 'revenue' ? 'border-[#F4D58D] ring-2 ring-[#D4A853]' : 'border-[#E8C574]/45' }}"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#F4D58D]">Total Penjualan</span>
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-white/10 text-[#F4D58D] border border-[#E8C574]/30">
                        <x-filament::icon icon="heroicon-o-banknotes" class="h-5 w-5" />
                    </span>
                </div>
                <div class="mt-2.5 text-2xl font-bold text-white tabular-nums">
                    {{ RupiahInput::format($stats['total_revenue']) }}
                </div>
                <div class="mt-2 flex items-center gap-1 text-xs font-medium text-[#DFF2E8]">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5 text-[#F4D58D]" />
                    <span>{{ $selectedDetailType === 'revenue' ? 'Detail ditampilkan di bawah' : 'Klik untuk lihat detail' }}</span>
                </div>
            </button>

            <button
                type="button"
                wire:click="selectDetail('items')"
                class="text-left relative overflow-hidden rounded-2xl border bg-gradient-to-br from-white via-[#F8FBF9] to-[#FBF6EC] p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md cursor-pointer {{ $selectedDetailType === 'items' ? 'border-[#14634A] ring-2 ring-[#14634A]' : 'border-[#D4DDD7]' }}"
            >
                <div class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#14634A] to-[#D4A853]"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#3B4D45]">Total Karpet Terjual</span>
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-amber-50 text-[#925E0A] border border-amber-200/80">
                        <x-filament::icon icon="heroicon-o-cube" class="h-5 w-5" />
                    </span>
                </div>
                <div class="mt-2.5 text-2xl font-bold text-[#0F241C] tabular-nums">
                    {{ $stats['items_sold_summary'] }}
                </div>
                <div class="mt-2 flex items-center gap-1 text-xs font-medium text-[#14634A]">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5" />
                    <span>{{ $selectedDetailType === 'items' ? 'Detail ditampilkan di bawah' : 'Klik untuk lihat detail' }}</span>
                </div>
            </button>

            <button
                type="button"
                wire:click="selectDetail('invoices')"
                class="text-left relative overflow-hidden rounded-2xl border bg-gradient-to-br from-white via-[#F8FBF9] to-[#FBF6EC] p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md cursor-pointer {{ $selectedDetailType === 'invoices' ? 'border-[#14634A] ring-2 ring-[#14634A]' : 'border-[#D4DDD7]' }}"
            >
                <div class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#14634A] to-[#D4A853]"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#3B4D45]">Jumlah Invoice</span>
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-emerald-50 text-[#14634A] border border-emerald-200/80">
                        <x-filament::icon icon="heroicon-o-document-text" class="h-5 w-5" />
                    </span>
                </div>
                <div class="mt-2.5 text-2xl font-bold text-[#0F241C] tabular-nums">
                    {{ number_format($stats['total_invoices'], 0, ',', '.') }}
                </div>
                <div class="mt-2 flex items-center gap-1 text-xs font-medium text-[#14634A]">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5" />
                    <span>{{ $selectedDetailType === 'invoices' ? 'Detail ditampilkan di bawah' : 'Klik untuk lihat detail' }}</span>
                </div>
            </button>

            <button
                type="button"
                wire:click="selectDetail('average')"
                class="text-left relative overflow-hidden rounded-2xl border bg-gradient-to-br from-white via-[#F8FBF9] to-[#FBF6EC] p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md cursor-pointer {{ $selectedDetailType === 'average' ? 'border-[#14634A] ring-2 ring-[#14634A]' : 'border-[#D4DDD7]' }}"
            >
                <div class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#14634A] to-[#D4A853]"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#3B4D45]">Rata-Rata / Invoice</span>
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-emerald-50 text-[#14634A] border border-emerald-200/80">
                        <x-filament::icon icon="heroicon-o-calculator" class="h-5 w-5" />
                    </span>
                </div>
                <div class="mt-2.5 text-2xl font-bold text-[#0E4A36] tabular-nums">
                    {{ RupiahInput::format($stats['average_order_value']) }}
                </div>
                <div class="mt-2 flex items-center gap-1 text-xs font-medium text-[#14634A]">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5" />
                    <span>{{ $selectedDetailType === 'average' ? 'Detail ditampilkan di bawah' : 'Klik untuk lihat detail' }}</span>
                </div>
            </button>
        </div>

        {{-- Ringkasan Komisi Penjualan (5% vs 10%) --}}
        <div class="rounded-2xl border border-[#D4DDD7] bg-gradient-to-b from-white to-[#FCFBF8] p-5 shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <h3 class="albarkat-display flex items-center gap-2 text-lg font-bold text-[#0F241C]">
                    <x-filament::icon icon="heroicon-o-calculator" class="h-5 w-5 text-[#14634A]" />
                    <span>Ringkasan Komisi Penjualan (5% vs 10%)</span>
                </h3>
                <span class="text-xs text-[#3B4D45]">Jual &lt; 2× modal masuk 5% · Jual ≥ 2× modal masuk 10%</span>
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div class="rounded-xl border border-[#D4DDD7] bg-[#F4F8F5] p-4">
                    <div class="text-xs font-bold uppercase tracking-wide text-[#3B4D45]">
                        Kategori 5% ({{ $commission['count_5'] }} invoice)
                    </div>
                    <div class="mt-1.5 text-lg font-bold text-[#0F241C] tabular-nums">
                        {{ RupiahInput::format($commission['total_5']) }}
                    </div>
                    <div class="mt-1 text-xs font-semibold text-[#14634A] tabular-nums">
                        Komisi 5%: {{ RupiahInput::format($commission['commission_5']) }}
                    </div>
                </div>
                <div class="rounded-xl border border-[#C68B2C]/35 bg-[#FBF6EC] p-4">
                    <div class="text-xs font-bold uppercase tracking-wide text-[#925E0A]">
                        Kategori 10% ({{ $commission['count_10'] }} invoice)
                    </div>
                    <div class="mt-1.5 text-lg font-bold text-[#0F241C] tabular-nums">
                        {{ RupiahInput::format($commission['total_10']) }}
                    </div>
                    <div class="mt-1 text-xs font-semibold text-[#925E0A] tabular-nums">
                        Komisi 10%: {{ RupiahInput::format($commission['commission_10']) }}
                    </div>
                </div>
                <div class="rounded-xl border border-[#0E4A36]/25 bg-gradient-to-br from-[#0E4A36] to-[#146B4E] p-4 text-white">
                    <div class="text-xs font-bold uppercase tracking-wide text-[#F4D58D]">
                        Total Estimasi Komisi
                    </div>
                    <div class="mt-1.5 text-lg font-bold text-white tabular-nums">
                        {{ RupiahInput::format($commission['total_commission']) }}
                    </div>
                    <div class="mt-1 text-xs text-[#DFF2E8] tabular-nums">
                        Dari Total Keseluruhan: {{ RupiahInput::format($commission['grand_total']) }}
                    </div>
                </div>
            </div>
        </div>

        {{-- Interactive Drill-Down Detail Panel --}}
        @if ($detail)
            <div class="rounded-2xl border-2 border-[#C68B2C]/55 bg-gradient-to-b from-white to-[#FCFBF8] shadow-md overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#C68B2C]/35 bg-gradient-to-r from-[#0E4A36] to-[#146B4E] px-5 py-3.5 text-white">
                    <div>
                        <h3 class="albarkat-display flex items-center gap-2 text-lg font-bold text-white">
                            <x-filament::icon icon="heroicon-o-magnifying-glass-circle" class="h-5 w-5 text-[#F4D58D]" />
                            <span>{{ $detail['title'] }}</span>
                        </h3>
                        <p class="text-xs text-[#DFF2E8] mt-0.5">
                            {{ $detail['subtitle'] }} · Total: {{ RupiahInput::format($detail['total_amount']) }}
                        </p>
                    </div>
                    <button
                        type="button"
                        wire:click="clearDetail"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-white/25 bg-white/10 px-3 py-1.5 text-xs font-semibold text-white hover:bg-white/20"
                    >
                        <x-filament::icon icon="heroicon-o-x-mark" class="h-4 w-4" />
                        <span>Tutup Detail</span>
                    </button>
                </div>

                @if ($detail['mode'] === 'items')
                    <div class="overflow-x-auto">
                        <table class="w-full divide-y divide-[#E4EBE6] text-sm">
                            <thead class="bg-[#EAF3EE] text-left text-xs font-bold uppercase text-[#0E3A2B]">
                                <tr>
                                    <th class="px-4 py-3">Karpet &amp; Ukuran</th>
                                    <th class="px-4 py-3">No. Invoice</th>
                                    <th class="px-4 py-3 text-right">Qty</th>
                                    <th class="px-4 py-3 text-right">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E4EBE6]">
                                @forelse ($detail['rows'] as $row)
                                    <tr class="hover:bg-[#F2F8F4]">
                                        <td class="px-4 py-3">
                                            <span class="block font-semibold text-[#0F241C]">{{ $row['product'] }}</span>
                                            <span class="block text-xs text-[#3B4D45]">{{ $row['variant_size'] }}</span>
                                        </td>
                                        <td class="px-4 py-3">
                                            @if ($row['invoice_url'])
                                                <a href="{{ $row['invoice_url'] }}" class="font-semibold text-[#0E4A36] hover:underline">{{ $row['invoice_number'] }}</a>
                                            @else
                                                <span>{{ $row['invoice_number'] }}</span>
                                            @endif
                                            <span class="block text-xs text-[#3B4D45] tabular-nums">{{ $row['date'] }}</span>
                                        </td>
                                        <td class="px-4 py-3 text-right font-semibold tabular-nums text-[#0F241C]">{{ QtyFormatter::formatWithUnit($row['qty'], $row['unit'] ?? 'Pcs') }}</td>
                                        <td class="px-4 py-3 text-right font-bold tabular-nums text-[#0E4A36]">{{ RupiahInput::format($row['subtotal']) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-4 py-6 text-center text-[#3B4D45]">Tidak ada item karpet pada pilihan ini.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @elseif ($detail['mode'] === 'payments')
                    <div class="overflow-x-auto">
                        <table class="w-full divide-y divide-[#E4EBE6] text-sm">
                            <thead class="bg-[#EAF3EE] text-left text-xs font-bold uppercase text-[#0E3A2B]">
                                <tr>
                                    <th class="px-4 py-3">Tanggal &amp; Invoice</th>
                                    <th class="px-4 py-3">Pelanggan &amp; Cabang</th>
                                    <th class="px-4 py-3">Status Setor</th>
                                    <th class="px-4 py-3 text-right">Nominal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E4EBE6]">
                                @forelse ($detail['rows'] as $row)
                                    <tr class="hover:bg-[#F2F8F4]">
                                        <td class="px-4 py-3">
                                            @if ($row['invoice_url'])
                                                <a href="{{ $row['invoice_url'] }}" class="font-semibold text-[#0E4A36] hover:underline">{{ $row['invoice_number'] }}</a>
                                            @else
                                                <span>{{ $row['invoice_number'] }}</span>
                                            @endif
                                            <span class="block text-xs text-[#3B4D45] tabular-nums">{{ $row['date'] }}</span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="block font-medium text-[#0F241C]">{{ $row['customer'] }}</span>
                                            <span class="block text-xs text-[#3B4D45]">{{ $row['store'] }}</span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $row['is_stored'] ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900' }}">
                                                {{ $row['is_stored'] ? 'Sudah Disetor' : 'Belum Disetor' }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-right font-bold tabular-nums text-[#0E4A36]">{{ RupiahInput::format($row['amount']) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-4 py-6 text-center text-[#3B4D45]">Tidak ada pembayaran pada pilihan ini.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full divide-y divide-[#E4EBE6] text-sm">
                            <thead class="bg-[#EAF3EE] text-left text-xs font-bold uppercase text-[#0E3A2B]">
                                <tr>
                                    <th class="px-4 py-3">Invoice &amp; Tanggal</th>
                                    <th class="px-4 py-3">Pelanggan &amp; Cabang</th>
                                    <th class="px-4 py-3">Status</th>
                                    <th class="px-4 py-3 text-right">Total Tagihan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#E4EBE6]">
                                @forelse ($detail['rows'] as $row)
                                    <tr onclick="window.location='{{ $row['url'] }}'" class="cursor-pointer hover:bg-[#F2F8F4]">
                                        <td class="px-4 py-3">
                                            <a href="{{ $row['url'] }}" class="font-bold text-[#0E4A36] hover:underline">{{ $row['invoice_number'] }}</a>
                                            <span class="block text-xs text-[#3B4D45] tabular-nums">{{ $row['date'] }}</span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="block font-medium text-[#0F241C]">{{ $row['customer'] }}</span>
                                            <span class="block text-xs text-[#3B4D45]">{{ $row['store'] }}</span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $row['status'] === 'paid' ? 'bg-emerald-100 text-emerald-900' : ($row['status'] === 'partial' ? 'bg-amber-100 text-amber-900' : 'bg-rose-100 text-rose-900') }}">
                                                {{ $row['status_label'] }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-right tabular-nums">
                                            <span class="block font-bold text-[#0F241C]">{{ RupiahInput::format($row['total_amount']) }}</span>
                                            @if ($row['balance_due'] > 0)
                                                <span class="block text-xs text-rose-700">Sisa: {{ RupiahInput::format($row['balance_due']) }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="px-4 py-6 text-center text-[#3B4D45]">Tidak ada invoice pada pilihan ini.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif

        {{-- Clickable Daily Chart --}}
        <div class="rounded-2xl border border-[#D4DDD7] bg-gradient-to-b from-white to-[#FCFBF8] p-5 shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                <h3 class="albarkat-display flex items-center gap-2 text-lg font-bold text-[#0F241C]">
                    <x-filament::icon icon="heroicon-o-chart-bar" class="h-5 w-5 text-[#14634A]" />
                    <span>Penjualan Harian ({{ $metric === 'qty' ? 'Unit Terjual' : 'Nominal Rupiah' }})</span>
                </h3>
                <span class="text-xs text-[#3B4D45]">Klik batang hari untuk melihat daftar invoice pada hari tersebut</span>
            </div>

            @if (empty($stats['daily']))
                <div class="py-8 text-center text-sm text-[#3B4D45]">
                    Belum ada transaksi penjualan pada rentang tanggal yang dipilih.
                </div>
            @else
                <div class="space-y-2 mb-2">
                    @foreach ($stats['daily'] as $day)
                        @php
                            $val = $metric === 'qty' ? $day['qty'] : $day['revenue'];
                            $pct = $stats['max_chart_val'] > 0 ? min(100, round(($val / $stats['max_chart_val']) * 100, 1)) : 0;
                            $isSelectedDay = $selectedDetailType === 'date' && $selectedDetailValue === $day['date'];
                        @endphp
                        <button
                            type="button"
                            wire:click="selectDetail('date', '{{ $day['date'] }}')"
                            class="w-full flex items-center gap-3 rounded-xl px-2.5 py-2 text-sm text-left transition cursor-pointer {{ $isSelectedDay ? 'bg-[#EAF3EE] ring-1 ring-[#14634A]' : 'hover:bg-[#F2F8F4]' }}"
                        >
                            <div class="w-20 shrink-0 font-semibold text-[#0F241C] tabular-nums">{{ $day['label'] }}</div>
                            <div class="flex-1 h-6 rounded-md bg-[#E7EFEA] overflow-hidden">
                                <div class="h-full bg-gradient-to-r from-[#0E4A36] via-[#167355] to-[#D4A853] rounded-md" style="width: {{ $pct }}%"></div>
                            </div>
                            <div class="w-40 shrink-0 text-right font-bold text-[#0F241C] tabular-nums">
                                {{ $metric === 'qty' ? ($day['qty_summary'] ?? QtyFormatter::format($day['qty'])) : RupiahInput::format($day['revenue']) }}
                            </div>
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Clickable Breakdown Cards --}}
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <div class="rounded-2xl border border-[#D4DDD7] bg-gradient-to-b from-white to-[#FCFBF8] p-5 shadow-xs">
                <h3 class="albarkat-display flex items-center gap-2 text-lg font-bold text-[#0F241C] mb-1">
                    <x-filament::icon icon="heroicon-o-check-badge" class="h-5 w-5 text-[#14634A]" />
                    <span>Ringkasan Status Pembayaran Invoice</span>
                </h3>
                <p class="text-xs text-[#3B4D45] mb-3">Klik baris status untuk melihat detail invoice.</p>
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-[#C68B2C]/35 bg-gradient-to-b from-[#EAF3EE] to-[#DFECE4] text-left text-xs font-bold uppercase text-[#0E3A2B]">
                            <th class="px-3 py-2.5 rounded-l-md">Status</th>
                            <th class="px-3 py-2.5 text-right">Jumlah Invoice</th>
                            <th class="px-3 py-2.5 text-right rounded-r-md">Total Nilai</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E4EBE6]">
                        @foreach ($stats['status_breakdown'] as $statusKey => $row)
                            @php $isSelectedStatus = $selectedDetailType === 'status' && $selectedDetailValue === $statusKey; @endphp
                            <tr
                                wire:click="selectDetail('status', '{{ $statusKey }}')"
                                class="cursor-pointer transition {{ $isSelectedStatus ? 'bg-[#EAF3EE] font-semibold' : 'hover:bg-[#F2F8F4]' }}"
                            >
                                <td class="px-3 py-2.5 font-medium text-[#0F241C]">{{ $row['label'] }}</td>
                                <td class="px-3 py-2.5 text-right tabular-nums text-[#3B4D45]">{{ $row['count'] }}</td>
                                <td class="px-3 py-2.5 text-right font-semibold tabular-nums text-[#0F241C]">{{ RupiahInput::format($row['total']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="rounded-2xl border border-[#D4DDD7] bg-gradient-to-b from-white to-[#FCFBF8] p-5 shadow-xs">
                <h3 class="albarkat-display flex items-center gap-2 text-lg font-bold text-[#0F241C] mb-1">
                    <x-filament::icon icon="heroicon-o-credit-card" class="h-5 w-5 text-[#925E0A]" />
                    <span>Ringkasan Metode Pembayaran Masuk</span>
                </h3>
                <p class="text-xs text-[#3B4D45] mb-3">Klik baris metode untuk melihat detail transaksi pembayaran.</p>
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-[#C68B2C]/35 bg-gradient-to-b from-[#EAF3EE] to-[#DFECE4] text-left text-xs font-bold uppercase text-[#0E3A2B]">
                            <th class="px-3 py-2.5 rounded-l-md">Metode</th>
                            <th class="px-3 py-2.5 text-right">Transaksi</th>
                            <th class="px-3 py-2.5 text-right rounded-r-md">Total Diterima</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E4EBE6]">
                        @forelse ($stats['method_breakdown'] as $methodName => $row)
                            @php $isSelectedMethod = $selectedDetailType === 'method' && $selectedDetailValue === $methodName; @endphp
                            <tr
                                wire:click="selectDetail('method', {{ Js::from($methodName) }})"
                                class="cursor-pointer transition {{ $isSelectedMethod ? 'bg-[#EAF3EE] font-semibold' : 'hover:bg-[#F2F8F4]' }}"
                            >
                                <td class="px-3 py-2.5 font-medium text-[#0F241C]">{{ $methodName }}</td>
                                <td class="px-3 py-2.5 text-right tabular-nums text-[#3B4D45]">{{ $row['count'] }}</td>
                                <td class="px-3 py-2.5 text-right font-semibold tabular-nums text-[#0F241C]">{{ RupiahInput::format($row['total']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="py-4 text-center text-[#3B4D45]">Belum ada pembayaran pada periode ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
