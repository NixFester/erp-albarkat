import PrintableSuratJalan, { SuratJalanData } from '@/components/gudang/printable-surat-jalan';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Separator } from '@/components/ui/separator';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/utils';
import { BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { CopyIcon, EyeIcon, EyeSlashIcon, ReceiptIcon, WhatsappLogoIcon } from '@phosphor-icons/react';
import { useQueryClient } from '@tanstack/react-query';
import { ArrowLeftIcon, PrinterIcon, Trash2Icon } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

interface DetailStore {
    id: number | null;
    name: string;
    address?: string | null;
}

interface DetailItem {
    id: number;
    product_name: string;
    variant_name: string;
    ketebalan?: string | null;
    size: string;
    qty: number;
    notes?: string | null;
}

interface SuratJalanDetail {
    id: number;
    source_type: 'transfer' | 'sale';
    transnumber: string;
    created_at: string;
    pic: string;
    from_store_id: number | null;
    from_store: DetailStore;
    destination_type: 'store' | 'customer';
    to_store: DetailStore | null;
    customer_name?: string | null;
    customer_phone?: string | null;
    customer_address?: string | null;
    has_invoice: boolean;
    invoice_id: number | null;
    invoice_number?: string | null;
    is_cancelled?: boolean;
    total_qty: number;
    can_delete: boolean;
    items: DetailItem[];
}

interface Props {
    suratJalan: SuratJalanData;
    detail: SuratJalanDetail;
    shareUrl?: string;
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Gudang',
        href: '/gudang?tab=stock-out',
    },
    {
        title: 'Detail Surat Jalan',
        href: '#',
    },
];

export default function DetailSuratJalan({ suratJalan, detail, shareUrl }: Props) {
    const queryClient = useQueryClient();
    const [previewOpen, setPreviewOpen] = useState(false);
    const [deleteDialogOpen, setDeleteDialogOpen] = useState(false);
    const [deleting, setDeleting] = useState(false);

    const handleDelete = () => {
        setDeleting(true);
        router.delete(route('gudang.surat-jalan.destroy', { id: detail.id, source_type: detail.source_type }), {
            onSuccess: () => {
                queryClient.invalidateQueries({ queryKey: ['stockTransfers'] });
                queryClient.invalidateQueries({ queryKey: ['products'] });
                queryClient.invalidateQueries({ queryKey: ['products-full'] });
                setDeleteDialogOpen(false);
                toast.success(
                    detail.has_invoice
                        ? 'Surat jalan berhasil dihapus, invoice terkait dibatalkan, dan stok telah dikembalikan'
                        : 'Surat jalan berhasil dihapus dan stok telah dikembalikan',
                );
            },
            onError: (errors) => {
                toast.error(errors.delete || 'Gagal menghapus surat jalan');
            },
            onFinish: () => setDeleting(false),
        });
    };

    const destinationBadge =
        detail.destination_type === 'store' ? (
            <span className="rounded-full bg-blue-100 px-2 py-1 text-xs font-medium text-blue-800 dark:bg-blue-900/30 dark:text-blue-300">
                Kirim ke Cabang
            </span>
        ) : (
            <span className="rounded-full bg-emerald-100 px-2 py-1 text-xs font-medium text-emerald-800 dark:bg-emerald-900/30 dark:text-emerald-300">
                Penjualan Customer
            </span>
        );

    return (
        <>
            <Head title={`Surat Jalan #${detail.transnumber}`} />
            {/* Print-only surat jalan markup (hidden on screen, visible on print) */}
            <div className="hidden print:block">
                <PrintableSuratJalan suratJalan={suratJalan} variant="print" />
            </div>

            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-12 print:hidden">
                <div className="mb-6 flex flex-wrap items-center justify-between gap-4">
                    <div className="flex items-center">
                        <Button variant="ghost" className="mr-2" asChild>
                            <Link href={route('gudang', { tab: 'stock-out' })}>
                                <ArrowLeftIcon className="mr-2 h-4 w-4" />
                                Kembali
                            </Link>
                        </Button>
                        <h1 className="text-2xl font-bold">Surat Jalan #{detail.transnumber}</h1>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {shareUrl && (
                            <>
                                <Button variant="outline" asChild>
                                    <a href={`https://wa.me/?text=${encodeURIComponent(shareUrl)}`} target="_blank" rel="noopener noreferrer">
                                        <WhatsappLogoIcon /> Share WhatsApp
                                    </a>
                                </Button>
                                <Button
                                    variant="outline"
                                    type="button"
                                    onClick={() => {
                                        navigator.clipboard.writeText(shareUrl);
                                        toast.success('URL berhasil disalin');
                                    }}
                                >
                                    <CopyIcon />
                                    Copy Link
                                </Button>
                            </>
                        )}

                        <Button variant="outline" onClick={() => setPreviewOpen((v) => !v)}>
                            {previewOpen ? <EyeSlashIcon /> : <EyeIcon />}
                            {previewOpen ? 'Hide Preview' : 'Preview Surat Jalan'}
                        </Button>

                        <Button variant="outline" onClick={() => window.print()}>
                            <PrinterIcon className="mr-2 h-4 w-4" />
                            Cetak Surat Jalan
                        </Button>

                        {detail.has_invoice && detail.invoice_id && (
                            <Button variant="outline" asChild>
                                <Link href={route('sales.show', detail.invoice_id)}>
                                    <ReceiptIcon className="mr-2 h-4 w-4" />
                                    Lihat Invoice
                                </Link>
                            </Button>
                        )}

                        {detail.can_delete && (
                            <Dialog open={deleteDialogOpen} onOpenChange={setDeleteDialogOpen}>
                                <DialogTrigger asChild>
                                    <Button variant="destructive">
                                        <Trash2Icon className="mr-2 h-4 w-4" />
                                        Hapus Surat Jalan
                                    </Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <DialogHeader>
                                        <DialogTitle>Hapus Surat Jalan</DialogTitle>
                                        <DialogDescription>
                                            {detail.has_invoice ? (
                                                <>
                                                    Apakah Anda yakin ingin menghapus surat jalan <strong>#{detail.transnumber}</strong>? Tindakan ini
                                                    akan sekaligus membatalkan <strong>Invoice #{detail.invoice_number}</strong>, menghapus piutang
                                                    terkait, dan mengembalikan stok barang ke <strong>{detail.from_store.name}</strong>.
                                                </>
                                            ) : (
                                                <>
                                                    Apakah Anda yakin ingin menghapus surat jalan <strong>#{detail.transnumber}</strong>? Stok barang
                                                    akan dikembalikan ke <strong>{detail.from_store.name}</strong>
                                                    {detail.destination_type === 'store' && detail.to_store
                                                        ? ` dan dikurangi dari ${detail.to_store.name}`
                                                        : ''}
                                                    .
                                                </>
                                            )}
                                        </DialogDescription>
                                    </DialogHeader>
                                    <DialogFooter>
                                        <Button variant="outline" onClick={() => setDeleteDialogOpen(false)}>
                                            Batal
                                        </Button>
                                        <Button variant="destructive" onClick={handleDelete} disabled={deleting}>
                                            {deleting ? 'Menghapus...' : 'Ya, Hapus Surat Jalan'}
                                        </Button>
                                    </DialogFooter>
                                </DialogContent>
                            </Dialog>
                        )}
                    </div>
                </div>

                {previewOpen && (
                    <div className="rounded-md border bg-white p-4">
                        <div className="overflow-auto">
                            <PrintableSuratJalan suratJalan={suratJalan} variant="screen" withPrint={false} />
                        </div>
                    </div>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    {/* Detail Surat Jalan */}
                    <Card className="lg:col-span-1">
                        <CardHeader>
                            <CardTitle>Detail Surat Jalan</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {detail.has_invoice && detail.invoice_id && (
                                <div className="rounded-md border border-blue-200 bg-blue-50 p-3 text-sm dark:border-blue-800 dark:bg-blue-950/20">
                                    <p className="font-semibold text-blue-700 dark:text-blue-400">Terhubung dengan Invoice</p>
                                    <p className="text-blue-600 dark:text-blue-300">
                                        Surat jalan ini dibuat dari Invoice #{detail.invoice_number}. Menghapus surat jalan ini akan sekaligus
                                        membatalkan invoice tersebut dan mengembalikan stok, atau lihat{' '}
                                        <Link href={route('sales.show', detail.invoice_id)} className="font-medium underline">
                                            Detail Invoice
                                        </Link>
                                        .
                                    </p>
                                </div>
                            )}

                            <div className="flex items-center justify-between">
                                <span className="text-muted-foreground">Tipe Pengiriman:</span>
                                <span>{destinationBadge}</span>
                            </div>

                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Tanggal:</span>
                                <span>{formatDate(detail.created_at)}</span>
                            </div>

                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Dibuat oleh:</span>
                                <span>{detail.pic}</span>
                            </div>

                            <Separator />

                            <div>
                                <h3 className="mb-2 font-medium">Pengirim:</h3>
                                <div className="text-sm">
                                    <p className="font-medium">{detail.from_store.name}</p>
                                    {detail.from_store.address && <p className="text-muted-foreground">{detail.from_store.address}</p>}
                                </div>
                            </div>

                            <Separator />

                            <div>
                                <h3 className="mb-2 font-medium">Tujuan:</h3>
                                {detail.destination_type === 'store' ? (
                                    <div className="text-sm">
                                        <p className="font-medium">{detail.to_store?.name || '-'}</p>
                                        {detail.to_store?.address && <p className="text-muted-foreground">{detail.to_store.address}</p>}
                                    </div>
                                ) : (
                                    <div className="text-sm">
                                        <p className="font-medium">{detail.customer_name || '-'}</p>
                                        {detail.customer_phone && <p>{detail.customer_phone}</p>}
                                        {detail.customer_address && <p className="text-muted-foreground">{detail.customer_address}</p>}
                                    </div>
                                )}
                            </div>

                            {detail.has_invoice && detail.invoice_id && (
                                <>
                                    <Separator />
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">Invoice Terkait:</span>
                                        <Link href={route('sales.show', detail.invoice_id)} className="font-medium underline">
                                            #{detail.invoice_number}
                                        </Link>
                                    </div>
                                </>
                            )}

                            <Separator />

                            <div className="space-y-2">
                                <div className="flex justify-between">
                                    <span>Total Jenis Barang:</span>
                                    <span className="font-bold">{detail.items.length}</span>
                                </div>
                                <div className="flex justify-between">
                                    <span>Total Qty:</span>
                                    <span className="font-bold">{detail.total_qty}</span>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Item Surat Jalan */}
                    <div className="space-y-6 lg:col-span-2">
                        <Card>
                            <CardHeader>
                                <CardTitle>Item Surat Jalan</CardTitle>
                                <CardDescription>Daftar produk dalam surat jalan ini</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="divide-y">
                                    <div className="grid grid-cols-6 gap-2 px-3 py-2 text-xs font-medium text-muted-foreground">
                                        <div className="col-span-3">Produk</div>
                                        <div className="col-span-1 text-right">Qty</div>
                                        <div className="col-span-2">Catatan</div>
                                    </div>
                                    {detail.items.map((item) => (
                                        <div key={item.id} className="grid grid-cols-6 items-center gap-2 px-3 py-2">
                                            <div className="col-span-3 space-x-2">
                                                <span className="text-muted-foreground">{item.product_name}</span> <span>-</span>
                                                <span>{item.variant_name}</span> <span>-</span>
                                                <span className="text-xs">
                                                    {item.size}
                                                    {item.ketebalan ? ` (${item.ketebalan})` : ''}
                                                </span>
                                            </div>
                                            <div className="col-span-1 text-right">{item.qty}</div>
                                            <div className="col-span-2 text-sm text-muted-foreground whitespace-pre-line">{item.notes || '-'}</div>
                                        </div>
                                    ))}
                                    <div className="flex justify-end px-3 py-2 text-sm">
                                        <div className="flex items-center gap-2">
                                            <span className="font-medium">Total Qty:</span>
                                            <span className="font-semibold">{detail.total_qty}</span>
                                        </div>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </>
    );
}

DetailSuratJalan.layout = (page: React.ReactNode) => <AppLayout children={page} breadcrumbs={breadcrumbs} />;
