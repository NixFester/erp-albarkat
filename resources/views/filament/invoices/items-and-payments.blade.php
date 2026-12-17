@php
    use App\Filament\Resources\ProductResource;
    use App\Filament\Support\QtyFormatter;
    use App\Filament\Support\RupiahInput;
    use Illuminate\Support\Facades\Auth;

    $record = $getRecord();
    $isSuperAdmin = Auth::user()?->role === 'super_admin';
    $canViewCostPrice = ProductResource::canViewCostPrice();
@endphp

<div class="space-y-6">
    <div>
        <h3 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase tracking-wide text-[#0E3A2B]">
            <x-filament::icon icon="heroicon-o-shopping-bag" class="h-4 w-4 text-[#14634A]" />
            <span>Barang Terjual ({{ $record->items->count() }} item)</span>
        </h3>
        <div class="overflow-hidden rounded-xl border border-[#D4DDD7] bg-white">
            <table class="w-full divide-y divide-[#E4EBE6] text-sm">
                <thead class="bg-gradient-to-b from-[#EAF3EE] to-[#DFECE4] text-left text-xs font-bold uppercase text-[#0E3A2B] border-b border-[#C68B2C]/35">
                    <tr>
                        <th class="px-4 py-3">Karpet &amp; Ukuran</th>
                        <th class="px-4 py-3 text-right">Qty</th>
                        <th class="px-4 py-3 text-right">Harga Jual</th>
                        <th class="px-4 py-3 text-right">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E4EBE6]">
                    @foreach ($record->items as $item)
                        @php
                            $isDiscounted = $item->catalog_price !== null && (float) $item->catalog_price > 0 && (float) $item->price < (float) $item->catalog_price;
                        @endphp
                        <tr class="hover:bg-[#F2F8F4]">
                            <td class="px-4 py-3">
                                <span class="block font-semibold text-[#0F241C]">{{ $item->product?->name ?? '-' }}</span>
                                <span class="block text-xs text-[#3B4D45]">
                                    {{ $item->productVariant?->name ?? '-' }} ({{ $item->productVariantSize?->size ?? '-' }})
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums text-[#0F241C]">
                                {{ QtyFormatter::formatWithUnit($item->qty, $item->unit) }}
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums {{ $isSuperAdmin && $isDiscounted ? 'font-semibold text-[#925E0A]' : 'text-[#0F241C]' }}">
                                <span class="block">{{ RupiahInput::format($item->price) }}</span>
                                @if ($isSuperAdmin && $item->catalog_price !== null && (float) $item->catalog_price > 0)
                                    <span class="block text-xs text-[#3B4D45]">
                                        Katalog: {{ RupiahInput::format($item->catalog_price) }}
                                    </span>
                                @endif
                                @php
                                    $unitCost = \App\Filament\Support\SalesReportExcelBuilder::resolveUnitCost($item);
                                @endphp
                                @if ($canViewCostPrice && $unitCost > 0)
                                    <span class="block text-xs text-sky-800">
                                        Modal: {{ RupiahInput::format($unitCost) }}
                                    </span>
                                @endif
                                @if ($isSuperAdmin && $isDiscounted)
                                    <span class="mt-0.5 inline-flex rounded bg-amber-100 px-1.5 py-0.5 text-[11px] font-semibold text-amber-900">
                                        Di Bawah Katalog
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-semibold tabular-nums text-[#0F241C]">
                                {{ RupiahInput::format($item->subtotal) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div>
        <h3 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase tracking-wide text-[#0E3A2B]">
            <x-filament::icon icon="heroicon-o-banknotes" class="h-4 w-4 text-[#14634A]" />
            <span>Riwayat Pembayaran ({{ $record->payments->count() }})</span>
        </h3>
        <div class="overflow-hidden rounded-xl border border-[#D4DDD7] bg-white">
            <table class="w-full divide-y divide-[#E4EBE6] text-sm">
                <thead class="bg-gradient-to-b from-[#EAF3EE] to-[#DFECE4] text-left text-xs font-bold uppercase text-[#0E3A2B] border-b border-[#C68B2C]/35">
                    <tr>
                        <th class="px-4 py-3">Tanggal &amp; Metode</th>
                        <th class="px-4 py-3">Referensi &amp; Catatan</th>
                        <th class="px-4 py-3">Status Setor</th>
                        <th class="px-4 py-3 text-right">Nominal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E4EBE6]">
                    @forelse ($record->payments as $payment)
                        <tr class="hover:bg-[#F2F8F4]">
                            <td class="px-4 py-3">
                                <span class="block font-medium text-[#0F241C]">{{ $payment->paymentMethod?->name ?? '-' }}</span>
                                <span class="block text-xs tabular-nums text-[#3B4D45]">{{ $payment->created_at?->format('d/m/Y H:i') }}</span>
                            </td>
                            <td class="px-4 py-3 text-[#3B4D45]">
                                <span class="block">{{ $payment->reference_number ?: '-' }}</span>
                                @if ($payment->notes)
                                    <span class="block text-xs text-[#64746C]">{{ $payment->notes }}</span>
                                @endif
                                @if (filled($payment->attachment_path))
                                    @php
                                        $proofUrl = \App\Filament\Support\BranchScope::attachmentUrl($payment->attachment_path);
                                    @endphp
                                    @if ($proofUrl)
                                        <div class="mt-2">
                                            <a href="{{ $proofUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex flex-col items-start gap-1 text-xs font-semibold text-[#0E4A36] underline hover:text-[#14634A]">
                                                <img src="{{ $proofUrl }}" alt="Bukti Pembayaran" class="h-20 w-auto rounded-lg border border-[#D4DDD7] object-cover shadow-xs" />
                                                <span>Lihat Bukti Pembayaran</span>
                                            </a>
                                        </div>
                                    @endif
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($payment->is_stored)
                                    <span class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-900">
                                        Sudah Disetor
                                    </span>
                                @else
                                    <span class="inline-flex rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-900">
                                        Belum Disetor
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-semibold tabular-nums text-[#0F241C]">
                                {{ RupiahInput::format($payment->amount) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-6 text-center text-[#3B4D45]">
                                Belum ada pembayaran tercatat untuk invoice ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
