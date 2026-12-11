import React, { useState, useEffect, useMemo } from 'react';
import DataGrid, {
    Column,
    FilterRow,
    HeaderFilter,
    Pager,
    Paging,
    Summary,
    TotalItem,
    MasterDetail
} from 'devextreme-react/data-grid';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '../ui/card';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { CalendarDotIcon, CalendarDotsIcon, CalendarIcon, FunnelIcon } from '@phosphor-icons/react';
import { Pencil, Plus, X } from 'lucide-react';

// Define a proper type for stock-in data
interface StockInData {
    id: number;
    timestamp: string;
    transnumber: string;
    from_store: string;
    to_store: string;
    total_qty: number;
    pic: string;
    supplier_name?: string | null;
    payments?: string[];
}

interface TransferItemData {
    id: number;
    item: string;
    variant: string;
    size: string;
    qty: number;
}

const fetchStockTransfers = async (type: string, startDate: string | null, endDate: string | null, storeId?: string | null, search?: string | null, supplierSearch?: string | null): Promise<StockInData[]> => {
    const response = await axios.get(`/gudang/stock-transfers/${type}`, {
    params: { startDate, endDate, storeId, search, supplier_search: supplierSearch },
    });
    return response.data;
};

const fetchTransferItems = async (transferId: number): Promise<TransferItemData[]> => {
    const response = await axios.get(`/gudang/transfers/${transferId}/items`);
    return response.data;
};

interface TransferDetailProps {
    data: {
        data: StockInData;
    };
}

// Edit an incoming transfer: supplier name + payment termin (add/remove links).
const EditTransferInDialog = ({ transfer }: { transfer: StockInData }) => {
    const queryClient = useQueryClient();
    const [open, setOpen] = useState(false);
    const [supplierName, setSupplierName] = useState('');
    const [payments, setPayments] = useState<string[]>([]);

    const openDialog = () => {
        setSupplierName(transfer.supplier_name ?? '');
        setPayments(transfer.payments ?? []);
        setOpen(true);
    };

    const mutation = useMutation({
        mutationFn: async () => {
            const links = payments.map((p) => p.trim()).filter(Boolean);
            return axios.patch(`/gudang/transfers/${transfer.id}`, {
                supplier_name: supplierName.trim() || null,
                payments: links,
            });
        },
        onSuccess: () => {
            toast.success('Barang masuk diperbarui');
            queryClient.invalidateQueries({ queryKey: ['stockTransfers'] });
            setOpen(false);
        },
        onError: (err: unknown) => {
            if (axios.isAxiosError(err)) toast.error(err.response?.data?.message || 'Gagal memperbarui data');
            else toast.error('Gagal memperbarui data');
        },
    });

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <Button variant="outline" size="sm" onClick={openDialog}>
                <Pencil className="mr-2 size-4" /> Edit
            </Button>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Edit Barang Masuk</DialogTitle>
                    <DialogDescription>{transfer.transnumber}</DialogDescription>
                </DialogHeader>
                <div className="space-y-4">
                    <div className="grid gap-2">
                        <Label>
                            Nama Supplier <span className="font-normal text-muted-foreground">(opsional)</span>
                        </Label>
                        <Input value={supplierName} onChange={(e) => setSupplierName(e.target.value)} placeholder="Nama supplier" />
                    </div>
                    <div className="grid gap-2">
                        <Label>Pembayaran (termin)</Label>
                        <p className="-mt-1 text-xs text-muted-foreground">
                            Link invoice/bukti bayar dari luar sistem. Tambahkan satu baris tiap termin.
                        </p>
                        {payments.map((p, index) => (
                            <div key={index} className="flex gap-2">
                                <Input
                                    value={p}
                                    onChange={(e) => setPayments((prev) => prev.map((x, i) => (i === index ? e.target.value : x)))}
                                    placeholder="https://... (link invoice)"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    className="shrink-0 hover:bg-destructive hover:text-destructive-foreground"
                                    onClick={() => setPayments((prev) => prev.filter((_, i) => i !== index))}
                                >
                                    <X className="size-4" />
                                </Button>
                            </div>
                        ))}
                        <Button type="button" variant="outline" className="w-fit" onClick={() => setPayments((prev) => [...prev, ''])}>
                            <Plus className="mr-2 size-4" /> Tambah Termin
                        </Button>
                    </div>
                </div>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline">Batal</Button>
                    </DialogClose>
                    <Button onClick={() => mutation.mutate()} disabled={mutation.isPending}>
                        {mutation.isPending ? 'Menyimpan…' : 'Simpan'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
};

// Transfer Detail Template Component
const TransferDetailTemplate = (props: TransferDetailProps) => {
    const { data: masterData } = props.data;
    const [items, setItems] = useState<TransferItemData[]>([]);
    const [loading, setLoading] = useState<boolean>(true);

    useEffect(() => {
        const getTransferItems = async () => {
            try {
                setLoading(true);
                const data = await fetchTransferItems(masterData.id);
                setItems(data);
            } catch (error) {
                console.error('Error fetching transfer items:', error);
            } finally {
                setLoading(false);
            }
        };

        getTransferItems();
    }, [masterData.id]);

    if (loading) {
        return <div className="p-4">Loading items...</div>;
    }

    const payments = masterData.payments ?? [];

    return (
        <div className="p-4">
            <div className="mb-3 flex items-center justify-between gap-3">
                <h3 className="font-medium">Detail Barang Masuk: {masterData.transnumber}</h3>
                <EditTransferInDialog transfer={masterData} />
            </div>
            {(masterData.supplier_name || payments.length > 0) && (
                <div className="mb-4 grid gap-3 sm:grid-cols-2">
                    {masterData.supplier_name && (
                        <div>
                            <div className="text-xs font-medium text-muted-foreground">Supplier</div>
                            <div className="text-sm">{masterData.supplier_name}</div>
                        </div>
                    )}
                    {payments.length > 0 && (
                        <div>
                            <div className="text-xs font-medium text-muted-foreground">Pembayaran ({payments.length})</div>
                            <ul className="mt-1 space-y-1">
                                {payments.map((link, i) => (
                                    <li key={i}>
                                        <a
                                            href={link}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            className="text-sm text-primary underline underline-offset-2 hover:opacity-80 break-all"
                                        >
                                            Termin {i + 1}: {link}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </div>
            )}
            <DataGrid
                dataSource={items}
                showBorders
                columnAutoWidth
                showRowLines
                hoverStateEnabled
                height="auto"
            >
                <Paging enabled={false} />
                <FilterRow visible={true} />
                <HeaderFilter visible={true} />
                <Column dataField="item" caption="Produk" />
                <Column dataField="variant" caption="Varian" />
                <Column dataField="size" caption="Ukuran" />
                <Column dataField="qty" caption="Jumlah" dataType="number" />
            </DataGrid>
        </div>
    );
};

type DateFilter = 'today' | 'week' | 'month' | 'custom';

// Minimum characters before a text search runs (a shorter term would LIKE-match
// almost everything). No. Transaksi needs at least the prefix + date (e.g.
// TRF-IN-20260714); supplier is free text so a small floor is enough.
const MIN_TRANS = 15;
const MIN_SUPPLIER = 3;

type Store = { id: number; name: string };
type User = { store?: { is_main: boolean } };

const StockInGrid = ({ stores = [], user }: { stores?: Store[]; user?: User }) => {
    // Pending UI state (same UX as SalesGrid)
    const [pendingDateFilter, setPendingDateFilter] = useState<DateFilter>('today');
    const [pendingCustomRange, setPendingCustomRange] = useState<{ start: string | null; end: string | null }>({ start: null, end: null });
    const todayStr = useMemo(() => new Date().toISOString().split('T')[0], []);
    const [appliedRange, setAppliedRange] = useState<{ start: string | null; end: string | null }>({ start: todayStr, end: todayStr });
    const [pendingSelectedStore, setPendingSelectedStore] = useState<string>('all');
    const [appliedStore, setAppliedStore] = useState<string | null>(null);
    const [pendingInvoiceNo, setPendingInvoiceNo] = useState<string>('');
    const [appliedSearch, setAppliedSearch] = useState<string | null>(null);
    const [pendingSupplier, setPendingSupplier] = useState<string>('');
    const [appliedSupplier, setAppliedSupplier] = useState<string | null>(null);

    const applyFilters = () => {
        const today = new Date();
        let start: string | null = null;
        let end: string | null = null;
        if (pendingDateFilter === 'today') {
            const d = today.toISOString().split('T')[0];
            start = d; end = d;
        } else if (pendingDateFilter === 'week') {
            const sevenDaysAgo = new Date();
            sevenDaysAgo.setDate(sevenDaysAgo.getDate() - 6);
            start = sevenDaysAgo.toISOString().split('T')[0];
            end = today.toISOString().split('T')[0];
        } else if (pendingDateFilter === 'month') {
            const startOfMonth = new Date(today.getFullYear(), today.getMonth(), 1);
            start = startOfMonth.toISOString().split('T')[0];
            end = today.toISOString().split('T')[0];
        } else {
            start = pendingCustomRange.start;
            end = pendingCustomRange.end;
        }
    setAppliedRange({ start, end });
    setAppliedStore(pendingSelectedStore !== 'all' ? pendingSelectedStore : null);
    // Only apply searches that meet the minimum length; shorter ones fall back to
    // the date filter rather than fetching an unbounded result.
    setAppliedSearch(pendingInvoiceNo.trim().length >= MIN_TRANS ? pendingInvoiceNo.trim() : null);
    setAppliedSupplier(pendingSupplier.trim().length >= MIN_SUPPLIER ? pendingSupplier.trim() : null);
    };

    const invoiceTooShort = pendingInvoiceNo.trim().length > 0 && pendingInvoiceNo.trim().length < MIN_TRANS;
    const supplierTooShort = pendingSupplier.trim().length > 0 && pendingSupplier.trim().length < MIN_SUPPLIER;
    const searchTooShort = invoiceTooShort || supplierTooShort;

    const { data: stockInData = [], error } = useQuery({
        queryKey: ['stockTransfers', 'in', appliedRange.start, appliedRange.end, appliedStore, appliedSearch, appliedSupplier],
        queryFn: () => fetchStockTransfers('in', appliedRange.start, appliedRange.end, appliedStore, appliedSearch, appliedSupplier),
    });

    if (error) {
        return <div>Error loading data</div>;
    }

    return (
        <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto">
            {/* Filter Card (match SalesGrid) */}
            <Card className="mb-4">
                <CardHeader>
                    <div className="flex items-center gap-2">
                        <FunnelIcon className="h-5 w-5 text-primary" />
                        <CardTitle className="text-lg">Filter</CardTitle>
                    </div>
                </CardHeader>
                <CardContent className="space-y-4">
                    <div className="grid gap-4 md:grid-cols-2">
                        <div className="space-y-2">
                            <label className="text-sm font-medium inline-block">Cari No. Transaksi</label>
                            <Input
                                value={pendingInvoiceNo}
                                onChange={(e) => setPendingInvoiceNo(e.target.value)}
                                onKeyDown={(e) => { if (e.key === 'Enter' && !searchTooShort) applyFilters(); }}
                                placeholder="Ketik nomor transaksi…"
                            />
                            {invoiceTooShort && <p className="text-xs text-destructive">Minimal {MIN_TRANS} karakter (mis. TRF-IN-20260714).</p>}
                        </div>
                        <div className="space-y-2">
                            <label className="text-sm font-medium inline-block">Cari Supplier</label>
                            <Input
                                value={pendingSupplier}
                                onChange={(e) => setPendingSupplier(e.target.value)}
                                onKeyDown={(e) => { if (e.key === 'Enter' && !searchTooShort) applyFilters(); }}
                                placeholder="Nama supplier…"
                            />
                            {supplierTooShort && <p className="text-xs text-destructive">Minimal {MIN_SUPPLIER} karakter.</p>}
                        </div>
                    </div>

                    <div className='flex flex-col md:flex-row md:items-center md:justify-between gap-4'>
                        {(user?.store?.is_main && stores.length > 1) ? (
                            <div className="space-y-2 flex-1">
                                <label className="text-sm font-medium inline-block">Filter Toko</label>
                                <div className="w-full md:w-1/2">
                                    <Combobox
                                        value={pendingSelectedStore}
                                        onChange={(v) => setPendingSelectedStore(v)}
                                        options={[{ value: 'all', label: 'Semua Toko' }, ...stores.map(s => ({ value: s.id.toString(), label: s.name }))]}
                                        placeholder="Pilih toko"
                                    />
                                </div>
                            </div>
                        ) : null}
                        <div className="space-y-2 flex-1">
                            <label className="text-sm font-medium inline-block">Filter Tanggal</label>
                            <div className="flex flex-wrap gap-4">
                                <Button
                                    variant={pendingDateFilter === 'today' ? 'default' : 'outline'}
                                    size="sm"
                                    onClick={() => setPendingDateFilter('today')}
                                    className="flex items-center gap-1"
                                >
                                    <CalendarIcon className="h-4 w-4" />
                                    Hari Ini
                                </Button>
                                <Button
                                    variant={pendingDateFilter === 'week' ? 'default' : 'outline'}
                                    size="sm"
                                    onClick={() => setPendingDateFilter('week')}
                                    className="flex items-center gap-1"
                                >
                                    <CalendarDotIcon className="h-4 w-4" />
                                    7 Hari Terakhir
                                </Button>
                                <Button
                                    variant={pendingDateFilter === 'month' ? 'default' : 'outline'}
                                    size="sm"
                                    onClick={() => setPendingDateFilter('month')}
                                    className="flex items-center gap-1"
                                >
                                    <CalendarDotsIcon className="h-4 w-4" />
                                    Bulan Ini ({Intl.DateTimeFormat('id-ID', { month: 'long' }).format(new Date())})
                                </Button>
                                <Button
                                    variant={pendingDateFilter === 'custom' ? 'default' : 'outline'}
                                    size="sm"
                                    onClick={() => setPendingDateFilter('custom')}
                                    className="flex items-center gap-1"
                                >
                                    <CalendarIcon className="h-4 w-4" />
                                    Kustom
                                </Button>
                            </div>
                        </div>
                    </div>

                    {pendingDateFilter === 'custom' && (
                        <div className="pt-4 space-y-3 ml-auto w-1/2">
                            <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <div>
                                    <label className="block text-sm font-medium mb-1 text-foreground">Tanggal Mulai</label>
                                    <input
                                        type="date"
                                        value={pendingCustomRange.start || ''}
                                        onChange={(e) => setPendingCustomRange((prev) => ({ ...prev, start: e.target.value }))}
                                        className="w-full border border-input rounded-md px-3 py-2 text-sm bg-background text-foreground focus:outline-none focus:ring-2 focus:ring-ring focus:border-transparent"
                                    />
                                </div>
                                <div>
                                    <label className="block text-sm font-medium mb-1 text-foreground">Tanggal Akhir</label>
                                    <input
                                        type="date"
                                        value={pendingCustomRange.end || ''}
                                        onChange={(e) => setPendingCustomRange((prev) => ({ ...prev, end: e.target.value }))}
                                        className="w-full border border-input rounded-md px-3 py-2 text-sm bg-background text-foreground focus:outline-none focus:ring-2 focus:ring-ring focus:border-transparent"
                                    />
                                </div>
                            </div>
                        </div>
                    )}

                    <div className="border-t pt-4 text-right">
                        <Button
                            onClick={applyFilters}
                            disabled={(pendingDateFilter === 'custom' && (!pendingCustomRange.start || !pendingCustomRange.end)) || searchTooShort}
                            className="w-full md:w-auto"
                            size={"lg"}
                        >
                            <FunnelIcon className="h-4 w-4 mr-2" />
                            Terapkan Filter
                        </Button>
                    </div>
                </CardContent>
            </Card>

            {/* Data Grid Card */}
            <Card>
                <CardHeader>
                    <CardTitle>Log Barang Masuk</CardTitle>
                </CardHeader>
                <CardContent>
                    <DataGrid
                        dataSource={stockInData}
                        showBorders
                        hoverStateEnabled
                        allowColumnReordering
                        allowColumnResizing
                        columnAutoWidth
                        showRowLines
                    >
                        <FilterRow visible={true} />
                        <HeaderFilter visible={true} />
                        <Paging defaultPageSize={10} />
                        <Pager
                            visible={true}
                            allowedPageSizes={[5, 10, 20]}
                            showPageSizeSelector={true}
                            showInfo={true}
                            showNavigationButtons={true} />
                        <MasterDetail
                            enabled={true}
                            component={TransferDetailTemplate}
                        />
                        <Column dataField="timestamp" caption="Timestamp" dataType="datetime" format="dd/MM/yyyy HH:mm:ss" allowFiltering={false} />
                        <Column dataField="transnumber" caption="No. Transaksi" />
                        <Column dataField="to_store" caption="Toko Cabang" />
                        <Column dataField="supplier_name" caption="Supplier" />
                        <Column dataField="total_qty" caption="Total Qty" dataType="number" />
                        <Column dataField="pic" caption="PIC" />

                        <Summary>
                            <TotalItem
                                column="total_qty"
                                displayFormat="Total: {0}"
                                summaryType="sum" />
                        </Summary>
                    </DataGrid>
                </CardContent>
            </Card>
        </div>
    );
};

export default StockInGrid;
