@php
    use App\Filament\Support\BranchScope;
    use App\Filament\Support\RupiahInput;

    $neraca = $this->getNeracaData();
    $canFilterStore = BranchScope::canViewAllStores();

    $visibleRows = collect($neraca['rows'])
        ->when($selectedFilter === 'masuk', fn ($c) => $c->filter(fn ($r) => $r['masuk'] > 0))
        ->when($selectedFilter === 'keluar', fn ($c) => $c->filter(fn ($r) => $r['keluar'] > 0))
        ->values();
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Filter Bar --}}
        <div class="rounded-2xl border border-[#D4DDD7] bg-gradient-to-b from-white to-[#FCFBF8] p-5 shadow-xs">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3 items-end">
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
                            @foreach ($neraca['stores'] as $store)
                                <option value="{{ $store->id }}">{{ $store->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
            </div>
        </div>

        {{-- 4 Clickable Summary Cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 2xl:grid-cols-4">
            <button
                type="button"
                wire:click="selectFilter('starting')"
                class="text-left relative overflow-hidden rounded-2xl border bg-gradient-to-br from-white via-[#F8FBF9] to-[#FBF6EC] p-4 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md cursor-pointer {{ $selectedFilter === 'starting' ? 'border-[#14634A] ring-2 ring-[#14634A]' : 'border-[#D4DDD7]' }}"
            >
                <div class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#14634A] to-[#D4A853]"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#3B4D45]">Sisa Saldo Bulan Lalu</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-amber-50 text-[#925E0A] border border-amber-200/80">
                        <x-filament::icon icon="heroicon-o-archive-box" class="h-4 w-4" />
                    </span>
                </div>
                <div class="mt-2 text-xl font-bold text-[#0F241C] tabular-nums">
                    {{ RupiahInput::format($neraca['starting_balance']) }}
                </div>
                <div class="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#14634A]">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5" />
                    <span>{{ $selectedFilter === 'starting' ? 'Detail terbuka' : 'Klik untuk rincian' }}</span>
                </div>
            </button>

            <button
                type="button"
                wire:click="selectFilter('masuk')"
                class="text-left relative overflow-hidden rounded-2xl border bg-gradient-to-br from-white via-[#F3FAF6] to-[#FBF6EC] p-4 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md cursor-pointer {{ $selectedFilter === 'masuk' ? 'border-[#14634A] ring-2 ring-[#14634A]' : 'border-[#D4DDD7]' }}"
            >
                <div class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#14634A] to-[#D4A853]"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#0E4A36]">Total Uang Masuk</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-50 text-[#14634A] border border-emerald-200/80">
                        <x-filament::icon icon="heroicon-o-arrow-down-circle" class="h-4 w-4" />
                    </span>
                </div>
                <div class="mt-2 text-xl font-bold text-[#0E4A36] tabular-nums">
                    {{ RupiahInput::format($neraca['total_masuk']) }}
                </div>
                <div class="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#14634A]">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5" />
                    <span>{{ $selectedFilter === 'masuk' ? 'Hanya Uang Masuk' : 'Klik untuk saring masuk' }}</span>
                </div>
            </button>

            <button
                type="button"
                wire:click="selectFilter('keluar')"
                class="text-left relative overflow-hidden rounded-2xl border bg-gradient-to-br from-rose-50 via-white to-[#FBF6EC] p-4 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md cursor-pointer {{ $selectedFilter === 'keluar' ? 'border-rose-500 ring-2 ring-rose-400' : 'border-rose-200' }}"
            >
                <div class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-rose-600 to-[#D4A853]"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-rose-800">Total Pengeluaran</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-rose-100 text-rose-700 border border-rose-200">
                        <x-filament::icon icon="heroicon-o-arrow-up-circle" class="h-4 w-4" />
                    </span>
                </div>
                <div class="mt-2 text-xl font-bold text-rose-700 tabular-nums">
                    {{ RupiahInput::format($neraca['total_keluar']) }}
                </div>
                <div class="mt-1.5 flex items-center gap-1 text-xs font-medium text-rose-800">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5" />
                    <span>{{ $selectedFilter === 'keluar' ? 'Hanya Pengeluaran' : 'Klik untuk saring keluar' }}</span>
                </div>
            </button>

            <button
                type="button"
                wire:click="selectFilter('all')"
                class="text-left rounded-2xl border bg-gradient-to-br from-[#0E4A36] via-[#146B4E] to-[#082F22] p-4 shadow-md text-white transition hover:-translate-y-0.5 hover:shadow-lg cursor-pointer {{ $selectedFilter === 'all' ? 'border-[#F4D58D] ring-2 ring-[#D4A853]' : 'border-[#E8C574]/50' }}"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#F4D58D]">Saldo Akhir Periode</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-white/10 text-[#F4D58D] border border-[#E8C574]/30">
                        <x-filament::icon icon="heroicon-o-scale" class="h-4 w-4" />
                    </span>
                </div>
                <div class="mt-2 text-2xl font-bold tabular-nums text-white">
                    {{ RupiahInput::format($neraca['ending_balance']) }}
                </div>
                <div class="mt-1.5 flex items-center gap-1 text-xs text-[#DFF2E8]">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5 text-[#F4D58D]" />
                    <span>{{ $selectedFilter === 'all' ? 'Semua mutasi ditampilkan' : 'Klik untuk tampilkan semua' }}</span>
                </div>
            </button>
        </div>

        {{-- Starting Balance Breakdown Panel --}}
        @if ($selectedFilter === 'starting')
            <div class="rounded-2xl border-2 border-[#C68B2C]/55 bg-gradient-to-b from-white to-[#FCFBF8] p-5 shadow-md">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#E4EBE6] pb-3 mb-4">
                    <div>
                        <h3 class="albarkat-display text-lg font-bold text-[#0F241C]">Rincian Sisa Saldo Bulan Lalu</h3>
                        <p class="text-xs text-[#3B4D45]">Akumulasi kas masuk dikurangi pengeluaran sebelum {{ $startDate }}</p>
                    </div>
                    <button
                        type="button"
                        wire:click="selectFilter('all')"
                        class="rounded-lg bg-[#0E4A36] px-3 py-1.5 text-xs font-semibold text-white"
                    >
                        Tampilkan Semua Mutasi
                    </button>
                </div>
                <div class="space-y-2 text-sm">
                    <div class="flex items-center justify-between rounded-lg bg-[#F2F8F4] px-4 py-2.5">
                        <span class="font-medium text-[#0F241C]">Total Uang Masuk Sebelum Periode Ini</span>
                        <span class="font-bold tabular-nums text-[#0E4A36]">{{ RupiahInput::format($neraca['prior_income']) }}</span>
                    </div>
                    <div class="flex items-center justify-between rounded-lg bg-rose-50 px-4 py-2.5">
                        <span class="font-medium text-[#0F241C]">Total Pengeluaran Sebelum Periode Ini</span>
                        <span class="font-bold tabular-nums text-rose-700">- {{ RupiahInput::format($neraca['prior_expense']) }}</span>
                    </div>
                    <div class="flex items-center justify-between rounded-lg border border-[#C68B2C]/45 bg-[#FBF6EC] px-4 py-3 font-bold">
                        <span class="text-[#0F241C]">Sisa Saldo Awal Periode</span>
                        <span class="tabular-nums text-[#0E4A36]">{{ RupiahInput::format($neraca['starting_balance']) }}</span>
                    </div>
                </div>
            </div>
        @endif

        {{-- Compact 5-column Ledger Table --}}
        <div class="rounded-2xl border border-[#D4DDD7] bg-gradient-to-b from-white to-[#FCFBF8] shadow-xs overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#C68B2C]/35 bg-gradient-to-r from-[#EAF3EE] via-[#F2F7F4] to-[#FBF6EC] px-5 py-3.5">
                <h3 class="albarkat-display flex items-center gap-2 text-lg font-bold text-[#0F241C]">
                    <x-filament::icon icon="heroicon-o-document-chart-bar" class="h-5 w-5 text-[#14634A]" />
                    <span>
                        Buku Kas Mutasi Harian
                        @if ($selectedFilter === 'masuk') — Hanya Uang Masuk @elseif ($selectedFilter === 'keluar') — Hanya Pengeluaran @endif
                    </span>
                </h3>
                @if (in_array($selectedFilter, ['masuk', 'keluar'], true))
                    <button
                        type="button"
                        wire:click="selectFilter('all')"
                        class="rounded-lg bg-[#0E4A36] px-3 py-1 text-xs font-semibold text-white"
                    >
                        Tampilkan Semua
                    </button>
                @endif
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[#E4EBE6] text-sm">
                    <thead class="bg-gradient-to-b from-[#EAF3EE] to-[#DFECE4] text-left text-xs font-bold uppercase text-[#0E3A2B] border-b border-[#C68B2C]/35">
                        <tr>
                            <th class="px-4 py-3">Tanggal &amp; No. Bukti</th>
                            <th class="px-4 py-3">Keterangan &amp; Catatan</th>
                            <th class="px-4 py-3 text-right">Uang Masuk</th>
                            <th class="px-4 py-3 text-right">Pengeluaran</th>
                            <th class="px-4 py-3 text-right">Saldo</th>
                        </tr>
                    </thead>
                    <tbody wire:key="neraca-body-{{ $storeId ?: 'all' }}-{{ $selectedFilter }}" class="divide-y divide-[#E4EBE6]">
                        <tr class="bg-[#F2F7F4] font-semibold text-[#0F241C]">
                            <td class="px-4 py-3">-</td>
                            <td class="px-4 py-3">SISA SALDO BULAN LALU</td>
                            <td class="px-4 py-3 text-right">-</td>
                            <td class="px-4 py-3 text-right">-</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ RupiahInput::format($neraca['starting_balance']) }}</td>
                        </tr>
                        @forelse ($visibleRows as $row)
                            <tr
                                wire:key="neraca-row-{{ $storeId ?: 'all' }}-{{ $loop->index }}-{{ $row['no_bukti'] }}"
                                class="hover:bg-gradient-to-r hover:from-[#F2F8F4] hover:to-[#FBF8F0]"
                            >
                                <td class="px-4 py-3">
                                    <span class="block tabular-nums font-medium text-[#0F241C]">{{ $row['tanggal'] }}</span>
                                    @if ($row['no_bukti'])
                                        <span class="block text-xs font-medium text-[#3B4D45]">{{ $row['no_bukti'] }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-medium text-[#0F241C]">{{ $row['deskripsi'] }}</span>
                                        @if (! empty($row['is_internal']))
                                            <span class="inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-900">
                                                Mutasi Internal ({{ RupiahInput::format($row['internal_amount']) }})
                                            </span>
                                        @elseif ($row['masuk'] > 0)
                                            <span class="inline-flex items-center rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-bold text-emerald-900">
                                                Masuk
                                            </span>
                                        @elseif ($row['keluar'] > 0)
                                            <span class="inline-flex items-center rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-bold text-rose-900">
                                                Keluar
                                            </span>
                                        @endif
                                    </div>
                                    @if ($row['keterangan'] && $row['keterangan'] !== '-')
                                        <span class="block text-xs {{ ! empty($row['is_internal']) ? 'italic text-[#64746C]' : 'text-[#3B4D45]' }}">{{ $row['keterangan'] }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums {{ $row['masuk'] > 0 ? 'font-semibold text-[#0E4A36]' : 'text-[#64746C]' }}">
                                    {{ $row['masuk'] > 0 ? '+ ' . RupiahInput::format($row['masuk']) : '-' }}
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums {{ $row['keluar'] > 0 ? 'font-semibold text-rose-700' : 'text-[#64746C]' }}">
                                    {{ $row['keluar'] > 0 ? '- ' . RupiahInput::format($row['keluar']) : '-' }}
                                </td>
                                <td class="px-4 py-3 text-right font-bold tabular-nums text-[#0F241C]">
                                    {{ RupiahInput::format($row['saldo']) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-[#3B4D45]">
                                    Belum ada mutasi kas pada pilihan filter ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
