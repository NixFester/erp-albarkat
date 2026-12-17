<div
    x-data="{
        dateText: '{{ now('Asia/Jakarta')->locale('id')->translatedFormat('l, d M Y') }}',
        timeText: '{{ now('Asia/Jakarta')->format('H:i') }}',
        update() {
            const now = new Date();
            this.dateText = new Intl.DateTimeFormat('id-ID', {
                timeZone: 'Asia/Jakarta',
                weekday: 'long',
                day: '2-digit',
                month: 'short',
                year: 'numeric',
            }).format(now);
            this.timeText = new Intl.DateTimeFormat('id-ID', {
                timeZone: 'Asia/Jakarta',
                hour: '2-digit',
                minute: '2-digit',
                hour12: false,
            }).format(now);
        }
    }"
    x-init="update(); setInterval(() => update(), 30000)"
    class="hidden sm:inline-flex items-center gap-2 rounded-full border border-[#C68B2C]/45 bg-gradient-to-r from-[#EAF3EE] to-[#FBF6EC] px-3 py-1 text-xs font-semibold text-[#0E3A2B] shadow-2xs"
    title="Tanggal & Jam Wilayah Indonesia Barat (WIB)"
>
    <x-filament::icon icon="heroicon-o-calendar-days" class="h-4 w-4 text-[#14634A]" />
    <span x-text="dateText"></span>
    <span class="text-[#C68B2C]">•</span>
    <span class="tabular-nums font-bold text-[#0E4A36]"><span x-text="timeText"></span> WIB</span>
</div>
