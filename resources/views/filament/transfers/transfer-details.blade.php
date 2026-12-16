@php
    $record = $getRecord();
@endphp

<div class="space-y-6">
    <div>
        <h3 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase tracking-wide text-[#0E3A2B]">
            <x-filament::icon icon="heroicon-o-cube" class="h-4 w-4 text-[#14634A]" />
            <span>Daftar Karpet ({{ $record->items->count() }} item)</span>
        </h3>
        @php
            $showSupplierPrices = $record->type === 'in';
            $totalSupplierItems = 0.0;
            $hasSupplierPrices = false;
        @endphp
        <div class="overflow-x-auto rounded-xl border border-[#D4DDD7] bg-white">
            <table class="min-w-full divide-y divide-[#E4EBE6] text-sm">
                <thead class="bg-gradient-to-b from-[#EAF3EE] to-[#DFECE4] text-left text-xs font-bold uppercase text-[#0E3A2B] border-b border-[#C68B2C]/35">
                    <tr>
                        <th class="px-4 py-3">Nama Karpet</th>
                        <th class="px-4 py-3">Varian</th>
                        <th class="px-4 py-3">Ukuran</th>
                        <th class="px-4 py-3 text-right">Qty</th>
                        @if ($showSupplierPrices)
                            <th class="px-4 py-3 text-right">Harga Satuan</th>
                            <th class="px-4 py-3 text-right">Subtotal</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E4EBE6]">
                    @foreach ($record->items as $item)
                        @php
                            $unitPrice = $item->unit_price !== null ? (float) $item->unit_price : null;
                            $lineSubtotal = ($unitPrice !== null && $unitPrice > 0)
                                ? round((float) $item->qty * $unitPrice, 2)
                                : null;
                            if ($lineSubtotal !== null) {
                                $hasSupplierPrices = true;
                                $totalSupplierItems += $lineSubtotal;
                            }
                        @endphp
                        <tr class="hover:bg-[#F2F8F4]">
                            <td class="px-4 py-3 font-medium text-[#0F241C]">{{ $item->product?->name ?? '-' }}</td>
                            <td class="px-4 py-3 text-[#3B4D45]">{{ $item->productVariant?->name ?? '-' }}</td>
                            <td class="px-4 py-3 text-[#3B4D45]">{{ $item->productVariantSize?->size ?? '-' }}</td>
                            <td class="px-4 py-3 text-right font-semibold tabular-nums text-[#0F241C]">{{ \App\Filament\Support\QtyFormatter::formatWithUnit($item->qty, $item->unit) }}</td>
                            @if ($showSupplierPrices)
                                <td class="px-4 py-3 text-right tabular-nums text-[#3B4D45]">
                                    {{ ($unitPrice !== null && $unitPrice > 0) ? \App\Filament\Support\RupiahInput::format($unitPrice) : '-' }}
                                </td>
                                <td class="px-4 py-3 text-right font-semibold tabular-nums text-[#0F241C]">
                                    {{ $lineSubtotal !== null ? \App\Filament\Support\RupiahInput::format($lineSubtotal) : '-' }}
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
                @if ($showSupplierPrices && $hasSupplierPrices)
                    <tfoot class="border-t border-[#D4DDD7] bg-[#FAFDFB]">
                        <tr>
                            <td colspan="5" class="px-4 py-3 text-right text-xs font-bold uppercase tracking-wide text-[#0E3A2B]">
                                Total Harga Barang
                            </td>
                            <td class="px-4 py-3 text-right font-bold tabular-nums text-[#0E4A36]">
                                {{ \App\Filament\Support\RupiahInput::format($totalSupplierItems) }}
                            </td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
    </div>

    @if ($record->type === 'in')
        @php
            $totalRecordedPayment = (float) $record->payments->sum(fn ($p) => (float) ($p->amount ?? 0));
        @endphp
        <div>
            <h3 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase tracking-wide text-[#0E3A2B]">
                <x-filament::icon icon="heroicon-o-banknotes" class="h-4 w-4 text-[#14634A]" />
                <span>Catatan Pembayaran / Termin Supplier ({{ $record->payments->count() }})</span>
            </h3>
            <div class="rounded-xl border border-[#D4DDD7] bg-white p-4">
                @if ($record->payment_status === 'unpaid' && $record->pendingPayment)
                    <div class="mb-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-bold">
                                {{ $record->payments->isNotEmpty()
                                    ? 'Status: Belum Lunas (Cicilan) — Sisa Utang di Menu Keuangan → Utang'
                                    : 'Status: Belum Bayar — Tercatat di Menu Keuangan → Utang' }}
                            </span>
                            <span class="font-bold tabular-nums">{{ \App\Filament\Support\RupiahInput::format($record->pendingPayment->amount) }}</span>
                        </div>
                        @if (filled($record->pendingPayment->notes))
                            <p class="mt-1 text-xs text-amber-900">{{ $record->pendingPayment->notes }}</p>
                        @endif
                        @if (filled($record->pendingPayment->attachment_path))
                            @php
                                $utangPhotoUrl = \App\Filament\Support\BranchScope::attachmentUrl($record->pendingPayment->attachment_path);
                            @endphp
                            @if ($utangPhotoUrl)
                                <div class="mt-2">
                                    <a href="{{ $utangPhotoUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex flex-col items-start gap-1 text-xs font-semibold text-amber-900 underline">
                                        <img src="{{ $utangPhotoUrl }}" alt="Foto Nota Utang" class="h-24 w-auto rounded-lg border border-amber-300 object-cover shadow-xs" />
                                        <span>Lihat Foto Nota</span>
                                    </a>
                                </div>
                            @endif
                        @endif
                    </div>
                @endif

                @if ($record->payments->isEmpty())
                    @if ($record->payment_status !== 'unpaid')
                        <p class="text-sm text-[#3B4D45]">Belum ada catatan pembayaran tercatat.</p>
                    @endif
                @else
                    <ul class="space-y-3 text-sm">
                        @foreach ($record->payments as $idx => $payment)
                            <li class="rounded-lg border border-[#E4EBE6] bg-[#FAFDFB] p-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded bg-[#EAF3EE] px-2 py-0.5 text-xs font-semibold text-[#0E3A2B]">
                                            Termin #{{ $idx + 1 }}
                                        </span>
                                        @if ($payment->paymentMethod)
                                            <span class="rounded-full bg-[#FBF6EC] border border-[#C68B2C]/35 px-2.5 py-0.5 text-xs font-semibold text-[#925E0A]">
                                                {{ $payment->paymentMethod->name }}
                                            </span>
                                        @endif
                                    </div>
                                    @if ($payment->amount !== null && (float) $payment->amount > 0)
                                        <span class="font-bold tabular-nums text-[#0E4A36]">
                                            {{ \App\Filament\Support\RupiahInput::format($payment->amount) }}
                                        </span>
                                    @endif
                                </div>

                                @if (filled($payment->notes))
                                    <p class="mt-1.5 text-sm text-[#0F241C]">
                                        <span class="font-medium text-[#3B4D45]">Catatan:</span> {{ $payment->notes }}
                                    </p>
                                @endif

                                @if (filled($payment->link))
                                    @php
                                        $rawProof = trim((string) $payment->link);
                                        $proofUrl = \App\Filament\Support\BranchScope::attachmentUrl($rawProof);
                                        $isHttpUrl = str_starts_with($rawProof, 'http://') || str_starts_with($rawProof, 'https://');
                                        $isImageProof = ! $isHttpUrl
                                            || (bool) preg_match('/\.(jpe?g|png|webp|gif)(\?.*)?$/i', $rawProof);
                                    @endphp
                                    @if ($isImageProof && $proofUrl)
                                        <div class="mt-2">
                                            <a href="{{ $proofUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex flex-col items-start gap-1 text-xs font-semibold text-[#0E4A36] underline hover:text-[#14634A]">
                                                <img src="{{ $proofUrl }}" alt="Foto Bukti Pembayaran" class="h-24 w-auto rounded-lg border border-[#D4DDD7] object-cover shadow-xs" />
                                                <span>Buka Foto Bukti</span>
                                            </a>
                                        </div>
                                    @else
                                        <p class="mt-1 text-xs text-[#3B4D45]">
                                            <span class="font-medium">Link / Referensi:</span>
                                            @if ($isHttpUrl)
                                                <a href="{{ $rawProof }}" target="_blank" rel="noopener noreferrer" class="text-[#0E4A36] underline hover:text-[#14634A] break-all">
                                                    {{ $rawProof }}
                                                </a>
                                            @else
                                                <span class="text-[#0F241C]">{{ $rawProof }}</span>
                                            @endif
                                        </p>
                                    @endif
                                @endif
                            </li>
                        @endforeach
                    </ul>

                    @if ($totalRecordedPayment > 0)
                        <div class="mt-3 flex items-center justify-between border-t border-[#E4EBE6] pt-3 text-sm font-bold text-[#0E4A36]">
                            <span>Total Pembayaran Tercatat</span>
                            <span class="tabular-nums">{{ \App\Filament\Support\RupiahInput::format($totalRecordedPayment) }}</span>
                        </div>
                    @endif
                @endif
            </div>
        </div>
    @endif
</div>
