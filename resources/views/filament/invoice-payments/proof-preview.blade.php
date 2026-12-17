@php
    $record = $getRecord();
    $proofUrl = \App\Filament\Support\BranchScope::attachmentUrl($record->attachment_path);
@endphp

@if ($proofUrl)
    <div class="pt-1">
        <a href="{{ $proofUrl }}" target="_blank" rel="noopener noreferrer" class="inline-flex flex-col items-start gap-2 text-xs font-semibold text-[#0E4A36] underline hover:text-[#14634A]">
            <img src="{{ $proofUrl }}" alt="Foto Bukti Pembayaran" class="max-h-64 w-auto rounded-xl border border-[#D4DDD7] object-contain bg-white shadow-xs" />
            <span>Buka Foto Bukti (Ukuran Penuh)</span>
        </a>
    </div>
@endif
