@php
    use App\Filament\Support\RupiahInput;

    $data = $this->getStatsData();
    $detail = $data['detail'];
@endphp

<x-filament-widgets::widget>
    <div class="space-y-4">
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <button
                type="button"
                wire:click="selectMetric('total_cash')"
                class="text-left rounded-2xl border bg-gradient-to-br from-[#0E4A36] via-[#146B4E] to-[#082F22] p-5 shadow-md text-white transition hover:-translate-y-0.5 hover:shadow-lg cursor-pointer {{ $selectedMetric === 'total_cash' ? 'border-[#F4D58D] ring-2 ring-[#D4A853]' : 'border-[#E8C574]/45' }}"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#F4D58D]">Total Tunai</span>
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-white/10 text-[#F4D58D] border border-[#E8C574]/30">
                        <x-filament::icon icon="heroicon-o-banknotes" class="h-5 w-5" />
                    </span>
                </div>
                <div class="mt-2.5 text-2xl font-bold text-white tabular-nums">
                    {{ RupiahInput::format($data['total_cash']) }}
                </div>
                <div class="mt-2 flex items-center gap-1 text-xs text-[#DFF2E8]">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5 text-[#F4D58D]" />
                    <span>{{ $selectedMetric === 'total_cash' ? 'Detail terbuka' : 'Klik untuk lihat detail' }}</span>
                </div>
            </button>

            <button
                type="button"
                wire:click="selectMetric('total_non_cash')"
                class="text-left relative overflow-hidden rounded-2xl border bg-gradient-to-br from-white via-[#F8FBF9] to-[#FBF6EC] p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md cursor-pointer {{ $selectedMetric === 'total_non_cash' ? 'border-[#14634A] ring-2 ring-[#14634A]' : 'border-[#D4DDD7]' }}"
            >
                <div class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#14634A] to-[#D4A853]"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#3B4D45]">Total Non-Tunai</span>
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-teal-50 text-teal-700 border border-teal-200/80">
                        <x-filament::icon icon="heroicon-o-credit-card" class="h-5 w-5" />
                    </span>
                </div>
                <div class="mt-2.5 text-2xl font-bold text-[#0F241C] tabular-nums">
                    {{ RupiahInput::format($data['total_non_cash']) }}
                </div>
                <div class="mt-2 flex items-center gap-1 text-xs font-medium text-[#14634A]">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5" />
                    <span>{{ $selectedMetric === 'total_non_cash' ? 'Detail terbuka' : 'Klik untuk lihat detail' }}</span>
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
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-amber-50 text-[#925E0A] border border-amber-200/80">
                        <x-filament::icon icon="heroicon-o-clock" class="h-5 w-5" />
                    </span>
                </div>
                <div class="mt-2.5 text-2xl font-bold text-[#0F241C] tabular-nums">
                    {{ RupiahInput::format($data['unbanked_cash']) }}
                </div>
                <div class="mt-2 flex items-center gap-1 text-xs font-medium text-[#14634A]">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5" />
                    <span>{{ $selectedMetric === 'unbanked_cash' ? 'Detail terbuka' : 'Klik untuk lihat detail' }}</span>
                </div>
            </button>

            <button
                type="button"
                wire:click="selectMetric('banked_cash')"
                class="text-left relative overflow-hidden rounded-2xl border bg-gradient-to-br from-white via-[#F8FBF9] to-[#FBF6EC] p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md cursor-pointer {{ $selectedMetric === 'banked_cash' ? 'border-[#14634A] ring-2 ring-[#14634A]' : 'border-[#D4DDD7]' }}"
            >
                <div class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#14634A] to-[#D4A853]"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#3B4D45]">Kas Tunai Sudah Disetor</span>
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-emerald-50 text-[#14634A] border border-emerald-200/80">
                        <x-filament::icon icon="heroicon-o-check-badge" class="h-5 w-5" />
                    </span>
                </div>
                <div class="mt-2.5 text-2xl font-bold text-[#0E4A36] tabular-nums">
                    {{ RupiahInput::format($data['banked_cash']) }}
                </div>
                <div class="mt-2 flex items-center gap-1 text-xs font-medium text-[#14634A]">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5" />
                    <span>{{ $selectedMetric === 'banked_cash' ? 'Detail terbuka' : 'Klik untuk lihat detail' }}</span>
                </div>
            </button>

            <button
                type="button"
                wire:click="selectMetric('cash_transfers_in')"
                class="sm:col-span-2 text-left relative overflow-hidden rounded-2xl border bg-gradient-to-br from-white via-[#F3FAF6] to-[#FBF6EC] p-5 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md cursor-pointer {{ $selectedMetric === 'cash_transfers_in' ? 'border-[#14634A] ring-2 ring-[#14634A]' : 'border-[#D4DDD7]' }}"
            >
                <div class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#14634A] to-[#D4A853]"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#0E4A36]">Terima Cash Cabang ({{ $data['cash_transfers_in_count'] }} Kiriman Diterima)</span>
                    <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-emerald-50 text-[#14634A] border border-emerald-200/80">
                        <x-filament::icon icon="heroicon-o-arrows-right-left" class="h-5 w-5" />
                    </span>
                </div>
                <div class="mt-2.5 text-2xl font-bold text-[#0E4A36] tabular-nums">
                    {{ RupiahInput::format($data['total_cash_transfers_in']) }}
                </div>
                <div class="mt-2 flex items-center gap-1 text-xs font-medium text-[#14634A]">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5" />
                    <span>{{ $selectedMetric === 'cash_transfers_in' ? 'Detail terbuka' : 'Klik untuk lihat kiriman cash yang sudah diterima' }}</span>
                </div>
            </button>
        </div>

        @if ($detail)
            <div class="rounded-2xl border-2 border-[#C68B2C]/55 bg-gradient-to-b from-white to-[#FCFBF8] shadow-md overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#C68B2C]/35 bg-gradient-to-r from-[#0E4A36] to-[#146B4E] px-5 py-3.5 text-white">
                    <div>
                        <h3 class="albarkat-display flex items-center gap-2 text-lg font-bold text-white">
                            <x-filament::icon icon="heroicon-o-magnifying-glass-circle" class="h-5 w-5 text-[#F4D58D]" />
                            <span>{{ $detail['title'] }}</span>
                        </h3>
                        <p class="text-xs text-[#DFF2E8] mt-0.5">
                            {{ $detail['subtitle'] }} · Total: {{ RupiahInput::format($detail['total']) }}
                        </p>
                    </div>
                    <button
                        type="button"
                        wire:click="clearMetric"
                        class="inline-flex items-center gap-1 rounded-lg border border-white/25 bg-white/10 px-3 py-1.5 text-xs font-semibold text-white hover:bg-white/20"
                    >
                        <x-filament::icon icon="heroicon-o-x-mark" class="h-4 w-4" />
                        <span>Tutup Detail</span>
                    </button>
                </div>

                <div class="divide-y divide-[#E4EBE6]">
                    @forelse ($detail['rows'] as $row)
                        <a
                            href="{{ $row['url'] }}"
                            class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm transition hover:bg-[#F2F8F4]"
                        >
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="font-bold text-[#0E4A36]">{{ $row['invoice_number'] }}</span>
                                    <span class="rounded-full bg-[#EAF3EE] px-2 py-0.5 text-xs font-semibold text-[#0E3A2B]">{{ $row['method'] }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $row['is_stored'] ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-100 text-amber-900' }}">
                                        {{ $row['status_label'] ?? ($row['is_stored'] ? 'Sudah Disetor' : 'Belum Disetor') }}
                                    </span>
                                </div>
                                <div class="text-xs text-[#3B4D45] mt-0.5">
                                    {{ $row['date'] }} · {{ $row['customer'] }} · {{ $row['store'] }}
                                </div>
                            </div>
                            <span class="font-bold tabular-nums text-[#0F241C]">{{ RupiahInput::format($row['amount']) }}</span>
                        </a>
                    @empty
                        <div class="px-5 py-6 text-center text-sm text-[#3B4D45]">
                            Belum ada transaksi pembayaran pada kategori ini.
                        </div>
                    @endforelse
                </div>
            </div>
        @endif
    </div>
</x-filament-widgets::widget>
