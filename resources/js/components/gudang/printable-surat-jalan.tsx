import { forwardRef } from 'react';
import { createPortal } from 'react-dom';

export interface SuratJalanItem {
    name: string;
    qty: number;
    notes?: string | null;
}

export interface SuratJalanSender {
    name: string;
    address: string;
    email: string;
    phone: string;
    fax?: string;
    website?: string;
}

export interface SuratJalanData {
    recipient: string | null;
    address: string | null;
    no_surat: string | null;
    date: string | null;
    items: SuratJalanItem[];
    sender: SuratJalanSender;
}

interface PrintableSuratJalanProps {
    suratJalan: SuratJalanData;
    variant?: 'screen' | 'print';
    /** Render the printed pages. Turn off for extra on-screen copies so a page prints only once. */
    withPrint?: boolean;
}

const MIN_ROWS = 7;

const formatDateLong = (value: string | null) => {
    if (!value) return '';
    const d = new Date(value);
    if (isNaN(d.getTime())) return '';
    return new Intl.DateTimeFormat('id-ID', { day: '2-digit', month: 'long', year: 'numeric' }).format(d);
};

function MetaRow({ label, value }: { label: string; value?: string | null }) {
    return (
        <div className="flex gap-2">
            <span className="w-32 shrink-0 font-medium">{label}</span>
            <span>:</span>
            <span className="flex-1">{value || <span className="inline-block min-w-[8rem] border-b border-dotted border-black">&nbsp;</span>}</span>
        </div>
    );
}

function SuratJalanDocument({ suratJalan }: { suratJalan: SuratJalanData }) {
    const sender = suratJalan.sender;
    const items = suratJalan.items ?? [];
    const rowCount = Math.max(MIN_ROWS, items.length);
    const rows = Array.from({ length: rowCount }, (_, i) => items[i]);
    const totalQty = items.reduce((sum, it) => sum + (it?.qty || 0), 0);

    return (
        <div>
            {/* Letterhead (kop) — same style as the invoice print */}
            <div className="mb-3">
                <div className="mb-2 flex items-start justify-center gap-4">
                    <img src="/images/logo.PNG" alt="Al-Barkat Oriental Carpets" className="mb-1 w-18 object-contain" />
                    <div className="flex flex-col gap-1">
                        <img src="/images/logo_text.PNG" alt="Al-Barkat Oriental Carpets" className="w-64 object-contain" />
                        <div className="text-xs leading-relaxed">
                            <div className="flex gap-1">
                                <div>
                                    <span className="font-medium text-red-600">Showroom :</span>{' '}
                                </div>
                                <div className="flex-1">
                                    <div className="max-w-[400px] font-medium text-[#00A000]">
                                        <span>{sender.address}</span>
                                    </div>
                                    <div className="font-medium text-[#00A000]">
                                        E-mail : {sender.email}, Telp. {sender.phone}
                                    </div>
                                    <div className="font-medium text-[#00A000]">
                                        Fax. {sender.fax || '(021) 7666 270'}&nbsp;&nbsp;&nbsp;Website.{' '}
                                        {sender.website || 'www.albarkat-carpets.com'}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div className="mt-2">
                    <div className="h-[3px] bg-[#00A000]" />
                    <div className="mt-[3px] h-[1px] bg-[#00A000]" />
                </div>
            </div>

            {/* Recipient + document meta */}
            <div className="mt-4 grid grid-cols-2 gap-6 text-sm">
                <div className="space-y-1">
                    <MetaRow label="Kepada" value={suratJalan.recipient} />
                    <MetaRow label="Alamat" value={suratJalan.address} />
                </div>
                <div className="space-y-1">
                    <MetaRow label="Tanggal" value={formatDateLong(suratJalan.date)} />
                    <MetaRow label="No. Surat" value={suratJalan.no_surat} />
                    <MetaRow label="No. Kendaraan" />
                    <MetaRow label="Driver" />
                </div>
            </div>

            {/* Title */}
            <div className="my-5 text-center text-xl font-bold tracking-wide uppercase underline">Surat Jalan</div>

            {/* Items table */}
            <table className="w-full border-collapse text-sm">
                <thead>
                    <tr className="bg-blue-900 text-white">
                        <th className="w-12 border border-black px-2 py-2 text-center">No</th>
                        <th className="border border-black px-2 py-2 text-center">Nama Barang</th>
                        <th className="w-20 border border-black px-2 py-2 text-center">Qty</th>
                        <th className="w-48 border border-black px-2 py-2 text-center">Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    {rows.map((item, idx) => (
                        <tr key={idx}>
                            <td className="border border-black px-2 py-2 text-center">{idx + 1}</td>
                            <td className="border border-black px-2 py-2">{item?.name ?? ''}</td>
                            <td className="border border-black px-2 py-2 text-center">{item?.qty ?? ''}</td>
                            <td className="border border-black px-2 py-2 whitespace-pre-line">{item?.notes ?? ''}</td>
                        </tr>
                    ))}
                </tbody>
                <tfoot>
                    <tr className="font-bold">
                        <td colSpan={2} className="border border-black px-2 py-2 text-center">
                            Total
                        </td>
                        <td className="border border-black px-2 py-2 text-center">{totalQty}</td>
                        <td className="border border-black px-2 py-2"></td>
                    </tr>
                </tfoot>
            </table>

            {/* Signatures */}
            <div className="mt-10 grid grid-cols-3 gap-6 text-center text-sm">
                <div>
                    <div className="mb-16">Pengirim</div>
                    <div>(&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)</div>
                </div>
                <div>
                    <div className="mb-16">Driver</div>
                    <div>(&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)</div>
                </div>
                <div>
                    <div className="mb-16">Penerima</div>
                    <div>(&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)</div>
                </div>
            </div>
        </div>
    );
}

const PrintableSuratJalan = forwardRef<HTMLDivElement, PrintableSuratJalanProps>(({ suratJalan, variant = 'screen', withPrint = true }, ref) => {
    const printPages = (
        <div className="print-container print-root hidden bg-white text-black print:block">
            <div className="half-page">
                <div className="half-page-content p-[15mm]">
                    <SuratJalanDocument suratJalan={suratJalan} />
                </div>
            </div>
        </div>
    );

    return (
        <div ref={ref} className={`print-container ${variant === 'print' ? 'hidden print:block' : ''} bg-white text-black`}>
            <div className="mx-auto flex w-[210mm] flex-col bg-white p-10 text-black print:hidden">
                <SuratJalanDocument suratJalan={suratJalan} />
            </div>

            {withPrint && typeof document !== 'undefined' && createPortal(printPages, document.body)}
        </div>
    );
});

PrintableSuratJalan.displayName = 'PrintableSuratJalan';

export default PrintableSuratJalan;
