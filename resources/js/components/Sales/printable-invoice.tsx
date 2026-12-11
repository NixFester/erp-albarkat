import { formatCurrency } from '@/lib/utils';
import { GlobeIcon, WhatsappLogoIcon } from '@phosphor-icons/react';
import { forwardRef, useCallback, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
// Use public logo asset for reliable print rendering

interface InvoiceItem {
    qty: number;
    price: number;
    subtotal: number;
    notes?: string;
    product?: {
        name: string;
    };
    product_variant?: {
        name: string;
        ketebalan?: string;
    };
    product_variant_size?: {
        size: string;
    };
}

interface InvoicePayment {
    created_at: string;
    amount: number;
    reference_number?: string;
    notes?: string;
    payment_method?: {
        name: string;
    };
}

interface Invoice {
    invoice_number: string;
    created_at: string;
    total_amount: number;
    paid_amount: number;
    customer_name: string;
    customer_phone?: string;
    customer_address?: string;
    store_phone_number?: string;
    store_address?: string;
    store_email?: string;
    store_fax?: string;
    store_website?: string;
    notes?: string;
    items: InvoiceItem[];
    payments: InvoicePayment[];
    productTransfer?: {
        from_store?: {
            name: string;
            address: string;
        };
    };
    fromStore?: {
        name: string;
        address: string;
    };
}

interface PrintableInvoiceProps {
    invoice: Invoice;
    variant?: 'screen' | 'print';
    /** Render the printed pages. Turn off for extra on-screen copies so a page prints only once. */
    withPrint?: boolean;
}

type PrintPage = { items: number[] };

const MM = 96 / 25.4;
// Printed pages are an A4-portrait design (see .half-page in print.css) with 12mm padding.
const PAGE_PADDING_MM = 12;
// Minus a small safety gap: margins collapse in the measuring copy but not in the flex page.
const PAGE_CONTENT_HEIGHT = (297 - 2 * PAGE_PADDING_MM) * MM - 16;
// mb-4 under the items block + its bottom border
const ITEMS_BLOCK_TAIL = 16 + 1;

const ROW_GRID = 'grid grid-cols-[3fr_2fr_1.2fr_0.8fr_1.2fr] gap-2';

const formatDateLong = (dateString: string) =>
    new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    }).format(new Date(dateString));

function InvoiceTop({ invoice }: { invoice: Invoice }) {
    return (
        <>
            {/* Letterhead */}
            <div className="print-break-inside-avoid mb-3">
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
                                        <span>{invoice.store_address || 'Jl. RS. Fatmawati No. 28 AA - Jakarta Selatan'}</span>
                                    </div>
                                    <div className="font-medium text-[#00A000]">
                                        E-mail : {invoice.store_email || 'al_barkat0007@yahoo.com'}, Telp.{' '}
                                        {invoice.store_phone_number || '(021) 7666 269'}
                                    </div>
                                    <div className="font-medium text-[#00A000]">
                                        Fax. {invoice.store_fax || '(021) 7666 270'}&nbsp;&nbsp;&nbsp;Website.{' '}
                                        {invoice.store_website || 'www.albarkat-carpets.com'}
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

            {/* Header Section */}
            <div className="print-break-inside-avoid mb-2 flex items-start justify-between">
                {/* Left: Bill-to */}
                <div>
                    <div className="mb-3 text-xl font-bold text-[#00A000]">INVOICE TO:</div>
                    <div className="text-gray-800">
                        <div className="text-lg font-bold">{invoice.customer_name}</div>
                        {invoice.customer_phone && <div className="text-base">{invoice.customer_phone}</div>}
                        {invoice.customer_address && <div className="mt-1 text-base whitespace-pre-line">{invoice.customer_address}</div>}
                    </div>
                </div>

                {/* Right: Invoice Title and Details */}
                <div className="text-right">
                    <div className="mb-2 text-4xl font-bold text-[#00A000]">INVOICE</div>
                    <div className="text-lg font-semibold text-gray-800">{invoice.invoice_number}</div>
                    <div className="text-gray-600">{formatDateLong(invoice.created_at)}</div>
                </div>
            </div>
        </>
    );
}

function ItemsHeader() {
    return (
        <div className={`print-break-inside-avoid ${ROW_GRID} bg-[#081F2D] px-4 py-3 font-bold text-white`}>
            <div>Deskripsi Barang</div>
            <div>Catatan</div>
            <div className="text-right">Harga (Rp)</div>
            <div className="text-center">JML</div>
            <div className="text-right">Total (Rp)</div>
        </div>
    );
}

function ItemRow({ item }: { item: InvoiceItem }) {
    const sizeWithKetebalan = item.product_variant_size?.size
        ? `${item.product_variant_size.size}${item.product_variant?.ketebalan ? ` (${item.product_variant.ketebalan})` : ''}`
        : item.product_variant?.ketebalan
          ? `(${item.product_variant.ketebalan})`
          : undefined;
    const desc = [item.product?.name, item.product_variant?.name, sizeWithKetebalan].filter(Boolean).join(', ');

    return (
        <div className={`print-break-inside-avoid ${ROW_GRID} border-b border-gray-200 px-4 py-3 text-sm`}>
            <div className="font-medium">{desc || '—'}</div>
            <div className="text-gray-600">{item.notes || '-'}</div>
            <div className="text-right">{formatCurrency(item.price)}</div>
            <div className="text-center">{item.qty}</div>
            <div className="text-right font-medium">{formatCurrency(item.subtotal)}</div>
        </div>
    );
}

function ItemsBlock({ items }: { items: InvoiceItem[] }) {
    return (
        <div className="mb-4">
            <ItemsHeader />
            <div className="border-r border-b border-l border-gray-300">
                {items.map((item, idx) => (
                    <ItemRow key={idx} item={item} />
                ))}
            </div>
        </div>
    );
}

function InvoiceBottom({ invoice }: { invoice: Invoice }) {
    const balanceDue = invoice.total_amount - invoice.paid_amount;
    const lastPaymentMethod = invoice.payments?.[invoice.payments.length - 1]?.payment_method?.name || 'Transfer BCA';

    return (
        <>
            {/* Payment + Totals Section */}
            <div className="print-break-inside-avoid mb-2 grid grid-cols-2 gap-8">
                {/* Left: Payment Info */}
                <div className="space-y-2">
                    <div>
                        <div className="mb-1 font-bold text-gray-800">Metode Pembayaran:</div>
                        <div className="text-gray-600">{lastPaymentMethod}</div>
                    </div>
                </div>

                {/* Right: Totals */}
                <div className="space-y-2">
                    {/* TOTAL - Black box */}
                    <div className="rounded bg-black px-4 py-2 text-white">
                        <div className="flex items-center justify-between">
                            <span className="font-bold">TOTAL</span>
                            <span className="font-bold">{formatCurrency(invoice.total_amount)}</span>
                        </div>
                    </div>

                    {/* DIBAYAR - Gold/Yellow box */}
                    <div className="rounded bg-yellow-400 px-4 py-2 text-black">
                        <div className="flex items-center justify-between">
                            <span className="font-bold">DIBAYAR</span>
                            <span className="font-bold">{formatCurrency(invoice.paid_amount)}</span>
                        </div>
                    </div>

                    {/* SISA - Green box */}
                    <div className="rounded bg-[#00A000] px-4 py-2 text-white">
                        <div className="flex items-center justify-between">
                            <span className="font-bold">SISA</span>
                            <span className="font-bold">
                                {formatCurrency(Math.max(0, balanceDue))}
                                {balanceDue <= 0 ? ' (LUNAS)' : ''}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            {/* Signature Section */}
            <div className="print-break-inside-avoid mt-6 mb-5">
                <div className="ml-auto w-64 text-center">
                    <div className="text-sm">Tanda Tangan</div>
                    <div className="mt-24 h-px bg-black"></div>
                    <div className="mt-1 text-sm">Cashier</div>
                </div>
            </div>
        </>
    );
}

function InvoiceFooter({ invoice, className = '' }: { invoice: Invoice; className?: string }) {
    return (
        <div className={`print-break-inside-avoid border-t border-gray-300 pt-6 ${className}`}>
            <div className="grid grid-cols-2 gap-2 text-sm">
                {/* Left Column - Contact Info */}
                <div className="space-y-2">
                    <div className="flex items-center space-x-2">
                        <WhatsappLogoIcon className="size-4 text-primary" />
                        <span>{invoice.store_phone_number || '0813-8999-6500'}</span>
                    </div>
                    <div className="flex items-center space-x-2">
                        <GlobeIcon className="size-4 text-primary" />
                        <span>https://albarkat-carpets.com</span>
                    </div>
                </div>

                {/* Right Column - Address */}
                <div className="flex-1 space-y-1 text-right">
                    <div className="text-gray-700">
                        <span>
                            {invoice.store_address ||
                                'ISTANA ALBARKAT, Jl. RS. Fatmawati Raya No.28 AA 1, Cipete Sel. Kec. Cilandak, Kota Jakarta Selatan, Daerah Khusus Ibukota Jakarta 12420'}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    );
}

/**
 * Splits items into printed pages. Rotated content cannot use the browser's own
 * page breaks, so an off-screen copy of each section is measured and items are
 * packed into A4-portrait-design pages: letterhead only on page 1, the table
 * header on every page with items, totals + signature + footer on the last.
 */
function usePrintPages(invoice: Invoice, enabled: boolean) {
    const measureRef = useRef<HTMLDivElement>(null);
    const [pages, setPages] = useState<PrintPage[] | null>(null);

    const measure = useCallback(() => {
        const root = measureRef.current;
        if (!root) return;
        const height = (name: string) => root.querySelector<HTMLElement>(`[data-measure="${name}"]`)?.getBoundingClientRect().height ?? 0;
        const top = height('top');
        if (!top) return; // not laid out yet
        const header = height('header');
        const bottom = height('bottom') + height('footer');
        const rowHeights = Array.from(root.querySelectorAll<HTMLElement>('[data-measure="row"]')).map((el) => el.getBoundingClientRect().height);

        const result: PrintPage[] = [];
        let current: PrintPage = { items: [] };
        let used = top;
        rowHeights.forEach((rowHeight, i) => {
            let need = rowHeight + (current.items.length ? 0 : header + ITEMS_BLOCK_TAIL);
            if (used + need > PAGE_CONTENT_HEIGHT && current.items.length) {
                result.push(current);
                current = { items: [] };
                used = 0;
                need = rowHeight + header + ITEMS_BLOCK_TAIL;
            }
            current.items.push(i);
            used += need;
        });
        if (used + bottom > PAGE_CONTENT_HEIGHT && current.items.length) {
            result.push(current);
            current = { items: [] };
        }
        result.push(current);
        setPages(result);
    }, []);

    useLayoutEffect(() => {
        measure();
        const images = Array.from(measureRef.current?.querySelectorAll('img') ?? []);
        images.forEach((img) => img.addEventListener('load', measure));
        document.fonts?.ready.then(measure);
        window.addEventListener('beforeprint', measure);
        return () => {
            images.forEach((img) => img.removeEventListener('load', measure));
            window.removeEventListener('beforeprint', measure);
        };
    }, [measure, invoice]);

    const measurer =
        !enabled || typeof document === 'undefined'
            ? null
            : createPortal(
                  <div
                      ref={measureRef}
                      aria-hidden
                      className="pointer-events-none fixed top-0 -left-[10000px] bg-white text-black print:hidden"
                      style={{ width: `${210 - 2 * PAGE_PADDING_MM}mm`, visibility: 'hidden' }}
                  >
                      <div data-measure="top" className="flow-root">
                          <InvoiceTop invoice={invoice} />
                      </div>
                      <div data-measure="header" className="flow-root">
                          <ItemsHeader />
                      </div>
                      <div className="border-r border-l border-gray-300">
                          {invoice.items.map((item, idx) => (
                              <div key={idx} data-measure="row" className="flow-root">
                                  <ItemRow item={item} />
                              </div>
                          ))}
                      </div>
                      <div data-measure="bottom" className="flow-root">
                          <InvoiceBottom invoice={invoice} />
                      </div>
                      <div data-measure="footer" className="flow-root">
                          <InvoiceFooter invoice={invoice} />
                      </div>
                  </div>,
                  document.body,
              );

    // Until measured, print everything on one page rather than nothing.
    return { pages: pages ?? [{ items: invoice.items.map((_, i) => i) }], measurer };
}

const PrintableInvoice = forwardRef<HTMLDivElement, PrintableInvoiceProps>(({ invoice, variant = 'screen', withPrint = true }, ref) => {
    const { pages, measurer } = usePrintPages(invoice, withPrint);

    /*
      Printed pages are portalled to <body>, outside the app layout. Inside the layout the
      (visibility-hidden) sidebar still takes up room in print and pushed the sheet off the
      right edge, cutting off the letterhead. print.css hides every other body child.
    */
    const printPages = (
        <div className="print-container print-root hidden bg-white text-black print:block">
            {pages.map((page, idx) => {
                const isFirst = idx === 0;
                const isLast = idx === pages.length - 1;
                return (
                    <div key={idx} className="half-page">
                        <div className="half-page-content" style={{ padding: `${PAGE_PADDING_MM}mm` }}>
                            {isFirst && <InvoiceTop invoice={invoice} />}
                            {page.items.length > 0 && <ItemsBlock items={page.items.map((i) => invoice.items[i])} />}
                            {isLast && (
                                <>
                                    <InvoiceBottom invoice={invoice} />
                                    <InvoiceFooter invoice={invoice} className="mt-auto" />
                                </>
                            )}
                            {pages.length > 1 && (
                                <div className="absolute right-[12mm] bottom-[4mm] text-xs text-gray-500">
                                    Halaman {idx + 1} / {pages.length}
                                </div>
                            )}
                        </div>
                    </div>
                );
            })}
        </div>
    );

    return (
        <div ref={ref} className={`print-container ${variant === 'print' ? 'hidden print:block' : ''} bg-white text-black`}>
            {/* On screen: a regular A4 portrait sheet, easy to read and share. */}
            <div className="mx-auto flex min-h-[297mm] w-[210mm] flex-col bg-white p-10 print:hidden">
                <InvoiceTop invoice={invoice} />
                <ItemsBlock items={invoice.items} />
                <InvoiceBottom invoice={invoice} />
                {/* Footer pinned to the bottom of the sheet, same width as the body */}
                <InvoiceFooter invoice={invoice} className="mt-auto" />
            </div>

            {withPrint && typeof document !== 'undefined' && createPortal(printPages, document.body)}
            {measurer}
        </div>
    );
});

PrintableInvoice.displayName = 'PrintableInvoice';

export default PrintableInvoice;
