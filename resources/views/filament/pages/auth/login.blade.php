<div class="min-h-screen grid grid-cols-1 lg:grid-cols-3 bg-[#EFF5F1] text-[#0F241C]">
    {{-- Left 1/3: Pearl-to-Emerald-Mist Luxury Panel --}}
    <div class="relative col-span-1 flex flex-col justify-center bg-gradient-to-b from-[#FFFFFF] via-[#FAFBF9] to-[#EFF5F1] px-6 py-12 sm:px-12 lg:px-14 border-r border-[#D4DDD7] shadow-sm">
        <div class="absolute inset-x-0 top-0 h-1.5 bg-gradient-to-r from-[#0D4230] via-[#D4A853] to-[#0D4230]"></div>

        <div class="mx-auto w-full max-w-sm">
            {{-- Brand Lockup matching loved legacy login --}}
            <div class="mb-7 flex flex-col items-center text-center">
                <div class="flex items-center justify-center gap-3 mb-3">
                    <img
                        src="/images/logo.PNG"
                        alt="Logo Al-Barkat"
                        class="h-14 w-auto object-contain"
                    />
                    <img
                        src="/images/logo_text.PNG"
                        alt="Al-Barkat Carpets"
                        class="h-9 w-auto object-contain"
                    />
                </div>
                <span class="inline-flex items-center rounded-full bg-gradient-to-r from-[#14634A]/10 to-[#D4A853]/15 px-3.5 py-1 text-[11px] font-bold tracking-[0.12em] uppercase text-[#0E4A36] border border-[#D4A853]/45">
                    ERP (Enterprise Resource Planning)
                </span>
                <div class="mt-5 h-px w-24 bg-gradient-to-r from-transparent via-[#D4A853] to-transparent"></div>
            </div>

            <div class="mb-6 text-center lg:text-left">
                <h1 class="albarkat-display text-2xl font-bold tracking-tight text-[#0F241C]">
                    Masuk ke Al-Barkat ERP
                </h1>
                <p class="mt-1.5 text-sm text-[#3B4D45]">
                    Masukkan detail akun Anda untuk mengakses sistem.
                </p>
            </div>

            <div class="albarkat-login-form">
                {{ $this->content }}
            </div>

            <p class="mt-8 text-center text-xs tracking-wide text-[#52635B]">
                &copy; {{ date('Y') }} Al-Barkat Oriental Carpets
            </p>
        </div>
    </div>

    {{-- Right 2/3: Mosque Carpet Visual with Velvet Emerald Gradient Scrim + Frosted Clock --}}
    <div
        class="hidden lg:flex lg:col-span-2 relative overflow-hidden bg-[#041A12]"
        style="background-image: url('/images/bg-login.png'); background-size: cover; background-position: center;"
    >
        <div class="absolute inset-0 bg-gradient-to-t from-[#041B13]/92 via-[#0B3B2B]/35 to-[#062218]/25"></div>

        <div class="relative z-10 flex w-full flex-col justify-between p-10 text-white">
            <div class="flex items-center justify-end">
                <span class="rounded-full bg-[#093224]/75 backdrop-blur-md px-4 py-1.5 text-[11px] font-semibold tracking-[0.14em] uppercase text-[#F4D58D] border border-[#E8C574]/45">
                    Sistem Manajemen Terpadu
                </span>
            </div>

            {{-- Bottom-Right Live Indonesian Clock & Date in Velvet Emerald Frosted Glass --}}
            <div class="flex justify-end">
                <div
                    class="flex items-stretch gap-5 rounded-2xl border border-[#E8C574]/35 bg-gradient-to-br from-[#0A3526]/80 to-[#041A12]/85 px-7 py-5 backdrop-blur-md shadow-2xl text-right select-none"
                    x-data="{
                        timeText: '',
                        dateText: '',
                        updateClock() {
                            const now = new Date();
                            this.timeText = now.toLocaleTimeString('id-ID', {
                                hour: '2-digit',
                                minute: '2-digit',
                                hour12: false,
                            }).replace('.', ':');
                            this.dateText = now.toLocaleDateString('id-ID', {
                                weekday: 'long',
                                day: 'numeric',
                                month: 'long',
                                year: 'numeric',
                            });
                        }
                    }"
                    x-init="updateClock(); setInterval(() => updateClock(), 1000)"
                >
                    <div class="flex flex-col items-end">
                        <div
                            class="text-6xl font-bold tracking-tight text-white tabular-nums drop-shadow-sm"
                            x-text="timeText"
                        >
                            {{ now()->format('H:i') }}
                        </div>
                        <div
                            class="mt-1.5 text-base font-medium text-[#DFF2E8]"
                            x-text="dateText"
                        >
                            {{ now()->translatedFormat('l, d F Y') }}
                        </div>
                    </div>
                    <div class="w-1 rounded-full bg-gradient-to-b from-[#F4D58D] to-[#BC8422]"></div>
                </div>
            </div>
        </div>
    </div>
</div>
