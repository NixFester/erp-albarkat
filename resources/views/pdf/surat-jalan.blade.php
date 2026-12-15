@php
    $logoPath = public_path('images/logo.PNG');
    $logoTextPath = public_path('images/logo_text.PNG');
    $logoBase64 = file_exists($logoPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath)) : null;
    $logoTextBase64 = file_exists($logoTextPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoTextPath)) : null;

    $sender = $suratJalan['sender'] ?? [];
    $items = collect($suratJalan['items'] ?? []);
    $rowCount = max(7, $items->count());
    $totalQtySummary = \App\Filament\Support\QtyFormatter::summarizeUnits($items);
    $dateFormatted = !empty($suratJalan['date'])
        ? \Carbon\Carbon::parse($suratJalan['date'])->locale('id')->translatedFormat('d F Y')
        : '-';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Surat Jalan {{ $suratJalan['no_surat'] ?? '' }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 14mm;
        }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 11px;
            color: #111827;
            margin: 0;
            padding: 0;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        .kop-line-thick {
            height: 3px;
            background-color: #00A000;
            margin-top: 6px;
        }
        .kop-line-thin {
            height: 1px;
            background-color: #00A000;
            margin-top: 2px;
        }
        .text-green { color: #00A000; }
        .text-red { color: #dc2626; }
        .meta-table {
            margin-top: 12px;
            font-size: 11px;
        }
        .meta-table td {
            vertical-align: top;
            padding: 2px 0;
        }
        .title {
            margin: 16px 0 12px 0;
            text-align: center;
            font-size: 17px;
            font-weight: bold;
            text-decoration: underline;
            letter-spacing: 0.5px;
        }
        .items-table th {
            background-color: #1e3a8a;
            color: #ffffff;
            border: 1px solid #000000;
            padding: 7px 6px;
            text-align: center;
            font-size: 11px;
        }
        .items-table td {
            border: 1px solid #000000;
            padding: 7px 6px;
            vertical-align: top;
            font-size: 11px;
        }
        .items-table tfoot td {
            font-weight: bold;
        }
        .sig-table {
            margin-top: 32px;
            text-align: center;
            font-size: 11px;
        }
        .sig-space {
            height: 54px;
        }
    </style>
</head>
<body>
    <div>
        <table>
            <tr>
                <td style="width: 78px; text-align: center; padding-right: 10px; vertical-align: top;">
                    @if ($logoBase64)
                        <img src="{{ $logoBase64 }}" alt="Logo" style="width: 68px;">
                    @endif
                </td>
                <td style="vertical-align: top;">
                    @if ($logoTextBase64)
                        <img src="{{ $logoTextBase64 }}" alt="Al-Barkat Oriental Carpets" style="width: 220px; margin-bottom: 4px;"><br>
                    @else
                        <div style="font-size: 18px; font-weight: bold; color: #00A000;">AL-BARKAT ORIENTAL CARPETS</div>
                    @endif
                    <div style="font-size: 9.5px; line-height: 1.4;">
                        <span class="text-red" style="font-weight: bold;">Showroom :</span>
                        <span class="text-green" style="font-weight: bold;">{{ $sender['address'] ?? '' }}</span><br>
                        <span class="text-green" style="font-weight: bold;">
                            E-mail : {{ $sender['email'] ?? '' }}, Telp. {{ $sender['phone'] ?? '' }}
                        </span><br>
                        <span class="text-green" style="font-weight: bold;">
                            Fax. {{ $sender['fax'] ?? '(021) 7666 270' }} &nbsp;&nbsp;&nbsp; Website. {{ $sender['website'] ?? 'www.albarkat-carpets.com' }}
                        </span>
                    </div>
                </td>
            </tr>
        </table>
        <div class="kop-line-thick"></div>
        <div class="kop-line-thin"></div>
    </div>

    <table class="meta-table">
        <tr>
            <td style="width: 50%; padding-right: 16px;">
                <table>
                    <tr>
                        <td style="width: 78px; font-weight: bold;">Kepada</td>
                        <td style="width: 10px;">:</td>
                        <td>{{ $suratJalan['recipient'] ?: '........................' }}</td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold;">Alamat</td>
                        <td>:</td>
                        <td>{!! $suratJalan['address'] ? nl2br(e($suratJalan['address'])) : '........................' !!}</td>
                    </tr>
                </table>
            </td>
            <td style="width: 50%;">
                <table>
                    <tr>
                        <td style="width: 96px; font-weight: bold;">Tanggal</td>
                        <td style="width: 10px;">:</td>
                        <td>{{ $dateFormatted }}</td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold;">No. Surat</td>
                        <td>:</td>
                        <td>{{ $suratJalan['no_surat'] ?? '-' }}</td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold;">No. Kendaraan</td>
                        <td>:</td>
                        <td>........................................</td>
                    </tr>
                    <tr>
                        <td style="font-weight: bold;">Driver</td>
                        <td>:</td>
                        <td>........................................</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="title">SURAT JALAN</div>

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 8%;">No</th>
                <th style="width: 44%;">Nama Barang</th>
                <th style="width: 12%;">Qty</th>
                <th style="width: 36%;">Keterangan</th>
            </tr>
        </thead>
        <tbody>
            @for ($i = 0; $i < $rowCount; $i++)
                @php $item = $items->get($i); @endphp
                <tr>
                    <td style="text-align: center;">{{ $i + 1 }}</td>
                    <td>{{ $item['name'] ?? '' }}</td>
                    <td style="text-align: center;">{{ isset($item['qty']) ? \App\Filament\Support\QtyFormatter::formatWithUnit($item['qty'], $item['unit'] ?? 'Pcs') : '' }}</td>
                    <td>{!! !empty($item['notes']) ? nl2br(e($item['notes'])) : '' !!}</td>
                </tr>
            @endfor
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" style="text-align: center;">Total</td>
                <td style="text-align: center;">{{ $totalQtySummary }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>

    <table class="sig-table">
        <tr>
            <td style="width: 33%;">
                <div>Pengirim</div>
                <div class="sig-space"></div>
                <div>(&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)</div>
            </td>
            <td style="width: 34%;">
                <div>Driver</div>
                <div class="sig-space"></div>
                <div>(&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)</div>
            </td>
            <td style="width: 33%;">
                <div>Penerima</div>
                <div class="sig-space"></div>
                <div>(&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)</div>
            </td>
        </tr>
    </table>
</body>
</html>
