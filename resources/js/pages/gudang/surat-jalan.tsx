import PrintableSuratJalan, { SuratJalanData } from '@/components/gudang/printable-surat-jalan';
import { Head } from '@inertiajs/react';
import { PrinterIcon } from 'lucide-react';

interface Props {
    suratJalan: SuratJalanData;
}

export default function SuratJalan({ suratJalan }: Props) {
    return (
        <>
            <Head title={`Surat Jalan ${suratJalan.no_surat ?? ''}`} />

            {/* Print button (hidden when printing) */}
            <div className="fixed top-4 right-4 z-50 print:hidden">
                <button
                    onClick={() => window.print()}
                    className="inline-flex items-center gap-2 rounded-md bg-[#00A000] px-4 py-2 text-sm font-medium text-white shadow hover:opacity-90"
                >
                    <PrinterIcon className="h-4 w-4" />
                    Cetak Surat Jalan
                </button>
            </div>

            <div className="py-6 print:py-0">
                <PrintableSuratJalan suratJalan={suratJalan} variant="screen" withPrint={true} />
            </div>

            <style>{`
                html, body, #app { background: #f3f4f6; }
                @media print {
                    html, html.dark, body, #app { background: #fff !important; }
                    body { margin: 0; }
                    .print-container { position: static !important; }
                }
            `}</style>
        </>
    );
}
