@php
    $announcements = $this->getAnnouncements();
@endphp

<x-filament-widgets::widget>
    @if ($announcements->isNotEmpty())
        <div class="rounded-2xl border border-[#D4A853]/65 bg-gradient-to-r from-[#FFF9EC] via-[#FFFDF8] to-[#F3F8F5] p-5 shadow-xs">
            <div class="flex items-start gap-3.5">
                <div class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-[#14634A] via-[#0E4A36] to-[#B87D14] text-white shadow-sm">
                    <x-filament::icon icon="heroicon-o-megaphone" class="h-5 w-5" />
                </div>
                <div class="flex-1 space-y-2">
                    <div class="text-xs font-bold uppercase tracking-wider text-[#925E0A]">
                        Pengumuman Aktif
                    </div>
                    <div class="divide-y divide-[#D4DDD7]">
                        @foreach ($announcements as $item)
                            <div class="py-1.5 first:pt-0 last:pb-0">
                                <div class="text-base font-bold text-[#0F241C]">
                                    {{ $item->title }}
                                </div>
                                <div class="mt-0.5 text-sm text-[#3B4D45] whitespace-pre-line">
                                    {{ $item->content }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    @endif
</x-filament-widgets::widget>
