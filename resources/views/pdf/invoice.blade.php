@php
    $logoPath = public_path('images/logo.PNG');
    $logoTextPath = public_path('images/logo_text.PNG');
    $logoBase64 = file_exists($logoPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath)) : null;
    $logoTextBase64 = file_exists($logoTextPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoTextPath)) : null;

    $dateFormatted = $invoice->created_at
        ? \Carbon\Carbon::parse($invoice->created_at)->locale('id')->translatedFormat('l, d F Y')
        : '-';
    $balanceDue = max(0, (float) $invoice->total_amount - (float) $invoice->paid_amount);
    $lastPayment = $invoice->payments->last();
    $lastPaymentMethod = $lastPayment?->paymentMethod?->name ?? 'Transfer BCA';

    $storeAddress = $invoice->store_address
        ?: ($invoice->fromStore?->address ?: 'Jl. RS. Fatmawati No. 28 AA - Jakarta Selatan');
    $storeEmail = $invoice->store_email
        ?: ($invoice->fromStore?->email ?: 'al_barkat0007@yahoo.com');
    $storePhone = $invoice->store_phone_number
        ?: ($invoice->fromStore?->phone_number ?: '(021) 7666 269');
    $storeFax = $invoice->store_fax
        ?: ($invoice->fromStore?->fax ?: '(021) 7666 270');
    $storeWebsite = $invoice->store_website
        ?: ($invoice->fromStore?->website ?: 'www.albarkat-carpets.com');

    $fmtRp = fn ($amount): string => 'Rp ' . number_format((float) $amount, 0, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Invoice {{ $invoice->invoice_number }}</title>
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
        .kop-wrap {
            margin-bottom: 8px;
        }
        .kop-table td {
            vertical-align: top;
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
        .text-muted { color: #4b5563; }
        .header-meta {
            margin-top: 10px;
            margin-bottom: 14px;
        }
        .invoice-title {
            font-size: 26px;
            font-weight: bold;
            color: #00A000;
            line-height: 1.1;
        }
        .items-table th {
            background-color: #081F2D;
            color: #ffffff;
            padding: 8px 8px;
            font-size: 10.5px;
            text-align: left;
        }
        .items-table td {
            padding: 8px 8px;
            border-bottom: 1px solid #d1d5db;
            vertical-align: top;
            font-size: 10.5px;
        }
        .items-table {
            border: 1px solid #d1d5db;
            margin-bottom: 14px;
        }
        .text-right { text-align: right !important; }
        .text-center { text-align: center !important; }
        .totals-box {
            padding: 7px 10px;
            border-radius: 3px;
            font-weight: bold;
            margin-bottom: 6px;
        }
        .box-black {
            background-color: #000000;
            color: #ffffff;
        }
        .box-gold {
            background-color: #facc15;
            color: #000000;
        }
        .box-green {
            background-color: #00A000;
            color: #ffffff;
        }
        .signature-block {
            margin-top: 24px;
            width: 200px;
            margin-left: auto;
            text-align: center;
        }
        .signature-line {
            margin-top: 56px;
            border-top: 1px solid #000000;
            padding-top: 4px;
        }
        .footer {
            margin-top: 24px;
            border-top: 1px solid #d1d5db;
            padding-top: 10px;
            font-size: 10px;
            color: #374151;
        }
    </style>
</head>
<body>
    <div class="kop-wrap">
        <table class="kop-table">
            <tr>
                <td style="width: 78px; text-align: center; padding-right: 10px;">
                    @if ($logoBase64)
                        <img src="{{ $logoBase64 }}" alt="Logo" style="width: 68px;">
                    @endif
                </td>
                <td>
                    @if ($logoTextBase64)
                        <img src="{{ $logoTextBase64 }}" alt="Al-Barkat Oriental Carpets" style="width: 220px; margin-bottom: 4px;"><br>
                    @else
                        <div style="font-size: 18px; font-weight: bold; color: #00A000;">AL-BARKAT ORIENTAL CARPETS</div>
                    @endif
                    <div style="font-size: 9.5px; line-height: 1.4;">
                        <span class="text-red" style="font-weight: bold;">Showroom :</span>
                        <span class="text-green" style="font-weight: bold;">{{ $storeAddress }}</span><br>
                        <span class="text-green" style="font-weight: bold;">
                            E-mail : {{ $storeEmail }}, Telp. {{ $storePhone }}
                        </span><br>
                        <span class="text-green" style="font-weight: bold;">
                            Fax. {{ $storeFax }} &nbsp;&nbsp;&nbsp; Website. {{ $storeWebsite }}
                        </span>
                    </div>
                </td>
            </tr>
        </table>
        <div class="kop-line-thick"></div>
        <div class="kop-line-thin"></div>
    </div>

    <table class="header-meta">
        <tr>
            <td style="width: 55%; vertical-align: top;">
                <div style="font-size: 14px; font-weight: bold; color: #00A000; margin-bottom: 6px;">INVOICE TO:</div>
                <div style="font-size: 13px; font-weight: bold;">{{ $invoice->customer_name ?: '-' }}</div>
                @if ($invoice->customer_phone)
                    <div style="font-size: 11px; margin-top: 2px;">{{ $invoice->customer_phone }}</div>
                @endif
                @if ($invoice->customer_address)
                    <div style="font-size: 11px; margin-top: 3px;">{!! nl2br(e($invoice->customer_address)) !!}</div>
                @endif
            </td>
            <td style="width: 45%; vertical-align: top; text-align: right;">
                <div class="invoice-title">INVOICE</div>
                <div style="font-size: 13px; font-weight: bold; margin-top: 4px;">{{ $invoice->invoice_number }}</div>
                <div class="text-muted" style="margin-top: 2px;">{{ $dateFormatted }}</div>
            </td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 34%;">Deskripsi Barang</th>
                <th style="width: 18%;">Catatan</th>
                <th class="text-right" style="width: 16%;">Harga (Rp)</th>
                <th class="text-center" style="width: 12%;">JML</th>
                <th class="text-right" style="width: 20%;">Total (Rp)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items as $item)
                @php
                    $size = $item->productVariantSize?->size;
                    $ketebalan = $item->productVariant?->ketebalan;
                    $sizePart = $size
                        ? ($ketebalan ? "{$size} ({$ketebalan})" : $size)
                        : ($ketebalan ? "({$ketebalan})" : null);
                    $desc = implode(', ', array_filter([
                        $item->product?->name,
                        $item->productVariant?->name,
                        $sizePart,
                    ]));
                @endphp
                <tr>
                    <td style="font-weight: bold;">{{ $desc ?: '—' }}</td>
                    <td class="text-muted">{{ $item->notes ?: '-' }}</td>
                    <td class="text-right">{{ $fmtRp($item->price) }}</td>
                    <td class="text-center">{{ \App\Filament\Support\QtyFormatter::formatWithUnit($item->qty, $item->unit) }}</td>
                    <td class="text-right" style="font-weight: bold;">{{ $fmtRp($item->subtotal) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table>
        <tr>
            <td style="width: 52%; vertical-align: top; padding-right: 16px;">
                <div style="font-weight: bold; margin-bottom: 4px;">Metode Pembayaran:</div>
                <div class="text-muted">{{ $lastPaymentMethod }}</div>
            </td>
            <td style="width: 48%; vertical-align: top;">
                <div class="totals-box box-black">
                    <table>
                        <tr>
                            <td style="color: #ffffff; font-weight: bold;">TOTAL</td>
                            <td class="text-right" style="color: #ffffff; font-weight: bold;">{{ $fmtRp($invoice->total_amount) }}</td>
                        </tr>
                    </table>
                </div>
                <div class="totals-box box-gold">
                    <table>
                        <tr>
                            <td style="color: #000000; font-weight: bold;">DIBAYAR</td>
                            <td class="text-right" style="color: #000000; font-weight: bold;">{{ $fmtRp($invoice->paid_amount) }}</td>
                        </tr>
                    </table>
                </div>
                <div class="totals-box box-green">
                    <table>
                        <tr>
                            <td style="color: #ffffff; font-weight: bold;">SISA</td>
                            <td class="text-right" style="color: #ffffff; font-weight: bold;">
                                {{ $fmtRp($balanceDue) }}{{ $balanceDue <= 0 ? ' (LUNAS)' : '' }}
                            </td>
                        </tr>
                    </table>
                </div>
            </td>
        </tr>
    </table>

    <div class="signature-block">
        <div>Tanda Tangan</div>
        <div class="signature-line">Cashier</div>
    </div>

    <div class="footer">
        <table>
            <tr>
                <td style="width: 45%; vertical-align: top;">
                    <div>Telp / WA: {{ $storePhone }}</div>
                    <div style="margin-top: 3px;">https://albarkat-carpets.com</div>
                </td>
                <td style="width: 55%; vertical-align: top; text-align: right;">
                    {{ $storeAddress }}
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
