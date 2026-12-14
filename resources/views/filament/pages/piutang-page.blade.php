@php
    use App\Filament\Resources\InvoiceResource;
    use App\Filament\Support\BranchScope;
    use App\Filament\Support\RupiahInput;
    use Illuminate\Support\Facades\Gate;

    $data = $this->getPiutangData();
    $canFilterStore = BranchScope::canViewAllStores();
@endphp

<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Filter & Clickable Summary --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 2xl:grid-cols-4 items-stretch">
            @if ($canFilterStore)
                <div class="rounded-2xl border border-[#D4DDD7] bg-gradient-to-b from-white to-[#FCFBF8] p-4 shadow-xs flex flex-col justify-center">
                    <label class="flex items-center gap-1.5 text-sm font-semibold text-[#0F241C] mb-1.5">
                        <x-filament::icon icon="heroicon-o-building-storefront" class="h-4 w-4 text-[#14634A]" />
                        <span>Filter Cabang</span>
                    </label>
                    <select
                        wire:model.live="storeId"
                        class="w-full rounded-lg border border-[#C2CFC7] bg-white px-3 py-2 text-sm text-[#0F241C]"
                    >
                        <option value="">Semua Cabang</option>
                        @foreach ($data['stores'] as $store)
                            <option value="{{ $store->id }}">{{ $store->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <button
                type="button"
                wire:click="selectSummary('invoice')"
                class="text-left rounded-2xl border bg-gradient-to-br from-[#0E4A36] via-[#146B4E] to-[#082F22] p-4 shadow-md text-white transition hover:-translate-y-0.5 hover:shadow-lg cursor-pointer {{ $selectedSummary === 'invoice' ? 'border-[#F4D58D] ring-2 ring-[#D4A853]' : 'border-[#E8C574]/45' }}"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#F4D58D]">Piutang Invoice Pelanggan</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-white/10 text-[#F4D58D] border border-[#E8C574]/30">
                        <x-filament::icon icon="heroicon-o-document-text" class="h-4 w-4" />
                    </span>
                </div>
                <div class="mt-2 text-xl font-bold text-white tabular-nums">
                    {{ RupiahInput::format($data['total_invoice_remaining']) }}
                </div>
                <div class="mt-1.5 flex items-center gap-1 text-xs text-[#DFF2E8]">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5 text-[#F4D58D]" />
                    <span>{{ $selectedSummary === 'invoice' ? 'Menampilkan detail ini' : 'Klik untuk lihat detail' }}</span>
                </div>
            </button>

            <button
                type="button"
                wire:click="selectSummary('manual')"
                class="text-left relative overflow-hidden rounded-2xl border bg-gradient-to-br from-white via-[#F8FBF9] to-[#FBF6EC] p-4 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md cursor-pointer {{ $selectedSummary === 'manual' ? 'border-[#14634A] ring-2 ring-[#14634A]' : 'border-[#D4DDD7]' }}"
            >
                <div class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-[#14634A] to-[#D4A853]"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-[#3B4D45]">Piutang Manual</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-amber-50 text-[#925E0A] border border-amber-200/80">
                        <x-filament::icon icon="heroicon-o-pencil-square" class="h-4 w-4" />
                    </span>
                </div>
                <div class="mt-2 text-xl font-bold text-[#0F241C] tabular-nums">
                    {{ RupiahInput::format($data['total_manual']) }}
                </div>
                <div class="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#14634A]">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5" />
                    <span>{{ $selectedSummary === 'manual' ? 'Menampilkan detail ini' : 'Klik untuk lihat detail' }}</span>
                </div>
            </button>

            <button
                type="button"
                wire:click="selectSummary('all')"
                class="text-left relative overflow-hidden rounded-2xl border bg-gradient-to-br from-rose-50 via-white to-[#FBF6EC] p-4 shadow-xs transition hover:-translate-y-0.5 hover:shadow-md cursor-pointer {{ $selectedSummary === 'all' ? 'border-rose-400 ring-2 ring-rose-300' : 'border-rose-200' }}"
            >
                <div class="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-rose-600 to-[#D4A853]"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-rose-900">Total Semua Piutang</span>
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-rose-100 text-rose-700 border border-rose-200">
                        <x-filament::icon icon="heroicon-o-clock" class="h-4 w-4" />
                    </span>
                </div>
                <div class="mt-2 text-2xl font-bold text-rose-700 tabular-nums">
                    {{ RupiahInput::format($data['grand_total']) }}
                </div>
                <div class="mt-1.5 flex items-center gap-1 text-xs font-medium text-rose-800">
                    <x-filament::icon icon="heroicon-m-cursor-arrow-rays" class="h-3.5 w-3.5" />
                    <span>{{ $selectedSummary === 'all' ? 'Menampilkan semua detail' : 'Klik untuk tampilkan semua' }}</span>
                </div>
            </button>
        </div>

        @if ($selectedSummary !== 'all')
            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-[#C68B2C]/45 bg-[#FBF6EC] px-4 py-2.5 text-sm text-[#0F241C]">
                <span class="font-semibold">
                    Menampilkan: {{ $selectedSummary === 'invoice' ? 'Piutang Invoice Pelanggan' : 'Piutang Manual' }}
                </span>
                <button
                    type="button"
                    wire:click="selectSummary('all')"
                    class="inline-flex items-center gap-1 rounded-lg bg-[#0E4A36] px-3 py-1 text-xs font-semibold text-white hover:brightness-110"
                >
                    <span>Tampilkan Semua</span>
                </button>
            </div>
        @endif

        {{-- Section 1: Invoice Piutang --}}
        @if ($selectedSummary === 'all' || $selectedSummary === 'invoice')
        <div class="rounded-2xl border border-[#D4DDD7] bg-gradient-to-b from-white to-[#FCFBF8] shadow-xs overflow-hidden">
            <div class="border-b border-[#C68B2C]/35 bg-gradient-to-r from-[#EAF3EE] via-[#F2F7F4] to-[#FBF6EC] px-5 py-3.5">
                <h3 class="albarkat-display flex items-center gap-2 text-lg font-bold text-[#0F241C]">
                    <x-filament::icon icon="heroicon-o-document-text" class="h-5 w-5 text-[#14634A]" />
                    <span>1. Piutang Invoice Pelanggan ({{ $data['invoice_piutang']->count() }})</span>
                </h3>
                <p class="text-xs text-[#3B4D45] mt-0.5">
                    Klik baris invoice untuk melihat detail dan mencatat pembayaran.
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[#E4EBE6] text-sm">
                    <thead class="bg-gradient-to-b from-[#EAF3EE] to-[#DFECE4] text-left text-xs font-bold uppercase text-[#0E3A2B] border-b border-[#C68B2C]/35">
                        <tr>
                            <th class="px-4 py-3">Tanggal &amp; Invoice</th>
                            <th class="px-4 py-3">Pelanggan &amp; Cabang</th>
                            <th class="px-4 py-3 text-right">Total &amp; Dibayar</th>
                            <th class="px-4 py-3 text-right">Sisa Piutang</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E4EBE6]">
                        @forelse ($data['invoice_piutang'] as $inv)
                            @php
                                $sisa = max(0, (float) $inv->total_amount - (float) $inv->paid_amount);
                                $invUrl = InvoiceResource::getUrl('view', ['record' => $inv->id]);
                            @endphp
                            <tr
                                onclick="window.location='{{ $invUrl }}'"
                                class="cursor-pointer transition hover:bg-gradient-to-r hover:from-[#F2F8F4] hover:to-[#FBF8F0]"
                            >
                                <td class="px-4 py-3">
                                    <a href="{{ $invUrl }}" class="font-bold text-[#0E4A36] hover:underline">
                                        {{ $inv->invoice_number }}
                                    </a>
                                    <span class="block text-xs tabular-nums text-[#3B4D45]">
                                        {{ ($inv->transaction_date ?? $inv->created_at)?->format('d/m/Y') }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-[#0F241C]">
                                    <span class="font-medium">{{ $inv->customer_name ?: '-' }}</span>
                                    <span class="block text-xs text-[#3B4D45]">
                                        {{ trim(implode(' · ', array_filter([$inv->customer_phone, $inv->fromStore?->name]))) ?: '-' }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right tabular-nums">
                                    <span class="block font-medium text-[#0F241C]">{{ RupiahInput::format($inv->total_amount) }}</span>
                                    <span class="block text-xs text-[#14634A]">Dibayar: {{ RupiahInput::format($inv->paid_amount) }}</span>
                                </td>
                                <td class="px-4 py-3 text-right font-bold tabular-nums text-rose-700">
                                    {{ RupiahInput::format($sisa) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-[#3B4D45]">
                                    Tidak ada tagihan invoice pelanggan yang belum lunas.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @endif

        {{-- Section 2: Manual Piutang --}}
        @if ($selectedSummary === 'all' || $selectedSummary === 'manual')
        <div class="rounded-2xl border border-[#D4DDD7] bg-gradient-to-b from-white to-[#FCFBF8] shadow-xs overflow-hidden">
            <div class="border-b border-[#C68B2C]/35 bg-gradient-to-r from-[#EAF3EE] via-[#F2F7F4] to-[#FBF6EC] px-5 py-3.5">
                <h3 class="albarkat-display flex items-center gap-2 text-lg font-bold text-[#0F241C]">
                    <x-filament::icon icon="heroicon-o-clipboard-document-list" class="h-5 w-5 text-[#925E0A]" />
                    <span>2. Catatan Piutang Manual ({{ $data['manual_piutang']->count() }})</span>
                </h3>
                <p class="text-xs text-[#3B4D45] mt-0.5">
                    Klik baris untuk mengubah atau menghapus catatan piutang manual.
                </p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[#E4EBE6] text-sm">
                    <thead class="bg-gradient-to-b from-[#EAF3EE] to-[#DFECE4] text-left text-xs font-bold uppercase text-[#0E3A2B] border-b border-[#C68B2C]/35">
                        <tr>
                            <th class="px-4 py-3">Tanggal &amp; Cabang</th>
                            <th class="px-4 py-3">Deskripsi &amp; Catatan</th>
                            <th class="px-4 py-3">Nota</th>
                            <th class="px-4 py-3 text-right">Nominal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E4EBE6]">
                        @forelse ($data['manual_piutang'] as $row)
                            @php $canUpdate = Gate::allows('update', $row); @endphp
                            <tr
                                @if ($canUpdate)
                                    wire:click="mountAction('editManual', {{ Js::from(['id' => $row->id]) }})"
                                    class="cursor-pointer transition hover:bg-gradient-to-r hover:from-[#F2F8F4] hover:to-[#FBF8F0]"
                                @endif
                            >
                                <td class="px-4 py-3">
                                    <span class="font-medium tabular-nums text-[#0F241C]">
                                        {{ ($row->transaction_date ?? $row->created_at)?->format('d/m/Y') }}
                                    </span>
                                    <span class="block text-xs text-[#3B4D45]">{{ $row->store?->name ?? '-' }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="font-semibold text-[#0F241C]">{{ $row->description }}</span>
                                    @if ($row->notes)
                                        <span class="block text-xs text-[#3B4D45]">{{ $row->notes }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3" onclick="event.stopPropagation()">
                                    @if (filled($row->attachment_path))
                                        <a
                                            href="{{ BranchScope::attachmentUrl($row->attachment_path) }}"
                                            target="_blank"
                                            class="inline-flex items-center gap-1 text-[#0E4A36] underline"
                                        >
                                            <x-filament::icon icon="heroicon-o-paper-clip" class="h-3.5 w-3.5" />
                                            <span>Lihat Nota</span>
                                        </a>
                                    @else
                                        <span class="text-[#64746C]">-</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right font-bold tabular-nums text-[#0F241C]">
                                    {{ RupiahInput::format($row->amount) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-[#3B4D45]">
                                    Belum ada catatan piutang manual.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @endif
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
