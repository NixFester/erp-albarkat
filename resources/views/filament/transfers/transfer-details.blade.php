@php
    $record = $getRecord();
@endphp

<div class="space-y-6">
    <div>
        <h3 class="mb-3 flex items-center gap-2 text-sm font-bold uppercase tracking-wide text-[#0E3A2B]">
            <x-filament::icon icon="heroicon-o-cube" class="h-4 w-4 text-[#14634A]" />
            <span>Daftar Karpet ({{ $record->items->count() }} item)</span>
        </h3>
        <div class="overflow-x-auto rounded-xl border border-[#D4DDD7] bg-white">
            <table class="min-w-full divide-y divide-[#E4EBE6] text-sm">
                <thead class="bg-gradient-to-b from-[#EAF3EE] to-[#DFECE4] text-left text-xs font-bold uppercase text-[#0E3A2B] border-b border-[#C68B2C]/35">
                    <tr>
                        <th class="px-4 py-3">Nama Karpet</th>
                        <th class="px-4 py-3">Varian</th>
                        <th class="px-4 py-3">Ukuran</th>
                        <th class="px-4 py-3 text-right">Qty</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E4EBE6]">
                    @foreach ($record->items as $item)
                        <tr class="hover:bg-[#F2F8F4]">
                            <td class="px-4 py-3 font-medium text-[#0F241C]">{{ $item->product?->name ?? '-' }}</td>
                            <td class="px-4 py-3 text-[#3B4D45]">{{ $item->productVariant?->name ?? '-' }}</td>
                            <td class="px-4 py-3 text-[#3B4D45]">{{ $item->productVariantSize?->size ?? '-' }}</td>
                            <td class="px-4 py-3 text-right font-semibold tabular-nums text-[#0F241C]">{{ \App\Filament\Support\QtyFormatter::formatWithUnit($item->qty, $item->unit) }}</td>
                        </tr>
                    @endforeach
                </tbody>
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
                            <span class="font-bold">Status: Belum Bayar — Tercatat di Menu Keuangan → Utang</span>
                            <span class="font-bold tabular-nums">{{ \App\Filament\Support\RupiahInput::format($record->pendingPayment->amount) }}</span>
                        </div>
                        @if (filled($record->pendingPayment->notes))
                            <p class="mt-1 text-xs text-amber-900">{{ $record->pendingPayment->notes }}</p>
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
                                    <p class="mt-1 text-xs text-[#3B4D45]">
                                        <span class="font-medium">Link / Referensi:</span>
                                        @if (str_starts_with($payment->link, 'http://') || str_starts_with($payment->link, 'https://'))
                                            <a href="{{ $payment->link }}" target="_blank" rel="noopener noreferrer" class="text-[#0E4A36] underline hover:text-[#14634A] break-all">
                                                {{ $payment->link }}
                                            </a>
                                        @else
                                            <span class="text-[#0F241C]">{{ $payment->link }}</span>
                                        @endif
                                    </p>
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
