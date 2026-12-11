import React, { useMemo, useState } from 'react';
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
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';
import { Link, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '../ui/card';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Tooltip, TooltipContent, TooltipTrigger } from '../ui/tooltip';
import { CalendarDotIcon, CalendarDotsIcon, CalendarIcon, FunnelIcon, TruckIcon, ReceiptIcon } from '@phosphor-icons/react';

// Define a proper type for stock-out data
interface StockOutData {
    id: number;
    timestamp: string;
    transnumber: string;
    source_type: 'transfer' | 'sale';
    from_store: string;
    to_store: string | null;
    destination_type: 'store' | 'customer';
    customer_name: string | null;
    customer_phone: string | null;
    customer_address: string | null;
    total_qty: number;
    pic: string;
    has_invoice: boolean; // Add this field to track if transfer has an invoice
    invoice_id: number | null;
}

interface TransferItemData {
    id: number;
    item: string;
    variant: string;
    size: string;
    qty: number;
    returned_qty: number;
}

const fetchStockTransfers = async (type: string, startDate: string | null, endDate: string | null, storeId?: string | null, search?: string | null): Promise<StockOutData[]> => {
    const response = await axios.get(`/gudang/stock-transfers/${type}`, {
        params: { startDate, endDate, storeId, search },
    });
    return response.data;
};

const fetchTransferItems = async (transferId: number, sourceType: 'transfer' | 'sale'): Promise<TransferItemData[]> => {
    const response = await axios.get(`/gudang/transfers/${transferId}/items`, {
        params: { source_type: sourceType }
    });
    return response.data;
};

type DateFilter = 'today' | 'week' | 'month' | 'custom';

// Minimum characters before the No. Transaksi search runs — at least the prefix +
// date (e.g. TRF-OUT-20260714) so it can't match all-time.
const MIN_SEARCH = 16;

interface TransferDetailProps {
    data: {
        data: StockOutData;
    };
}

// Transfer Detail Template Component
const TransferDetailTemplate = (props: TransferDetailProps) => {
    const { data: masterData } = props.data;

    const { data: items = [], isLoading, error } = useQuery({
        queryKey: ['transferItems', masterData.id, masterData.source_type],
        queryFn: () => fetchTransferItems(masterData.id, masterData.source_type),
    });

    if (isLoading) {
        return <div className="p-4">Loading items...</div>;
    }

    if (error) {
        return <div className="p-4 text-red-500">Error loading items. Please try again.</div>;
    }

    return (
        <div className="p-4">
            <div className="flex justify-between items-center mb-3">
                <h3 className="font-medium">Detail Barang Keluar: {masterData.transnumber}</h3>
            </div>

            {masterData.destination_type === 'customer' && (
                <div className="mb-4 p-4 bg-muted/40 rounded-md">
                    <h4 className="font-medium mb-2">Informasi Customer:</h4>
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-2">
                        <div>
                            <span className="text-sm font-medium">Nama:</span>{' '}
                            <span className="text-sm">{masterData.customer_name || '-'}</span>
                        </div>
                        <div>
                            <span className="text-sm font-medium">No. WhatsApp:</span>{' '}
                            <span className="text-sm">{masterData.customer_phone || '-'}</span>
                        </div>
                        <div className="md:col-span-2">
                            <span className="text-sm font-medium">Alamat:</span>{' '}
                            <span className="text-sm">{masterData.customer_address || '-'}</span>
                        </div>
                    </div>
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

type Store = { id: number; name: string };
type User = { store?: { is_main: boolean } };

const StockOutGrid = ({ stores = [], user }: { stores?: Store[]; user?: User }) => {
    // Pending UI state (same UX as SalesGrid)
    const [pendingDateFilter, setPendingDateFilter] = useState<DateFilter>('today');
    const [pendingCustomRange, setPendingCustomRange] = useState<{ start: string | null; end: string | null }>({ start: null, end: null });
    // Applied range triggers query
    const todayStr = useMemo(() => new Date().toISOString().split('T')[0], []);
    const [appliedRange, setAppliedRange] = useState<{ start: string | null; end: string | null }>({ start: todayStr, end: todayStr });
    const [pendingSelectedStore, setPendingSelectedStore] = useState<string>('all');
    const [appliedStore, setAppliedStore] = useState<string | null>(null);
    const [pendingInvoiceNo, setPendingInvoiceNo] = useState<string>('');
    const [appliedSearch, setAppliedSearch] = useState<string | null>(null);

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
    setAppliedSearch(pendingInvoiceNo.trim().length >= MIN_SEARCH ? pendingInvoiceNo.trim() : null);
    };

    const searchTooShort = pendingInvoiceNo.trim().length > 0 && pendingInvoiceNo.trim().length < MIN_SEARCH;

    const { data: stockOutData = [], error } = useQuery({
        queryKey: ['stockTransfers', 'out', appliedRange.start, appliedRange.end, appliedStore, appliedSearch],
        queryFn: () => fetchStockTransfers('out', appliedRange.start, appliedRange.end, appliedStore, appliedSearch),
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
                    <div className="space-y-2">
                        <label className="text-sm font-medium inline-block">Cari No. Transaksi</label>
                        <Input
                            value={pendingInvoiceNo}
                            onChange={(e) => setPendingInvoiceNo(e.target.value)}
                            onKeyDown={(e) => { if (e.key === 'Enter' && !searchTooShort) applyFilters(); }}
                            placeholder="Ketik nomor transaksi…"
                            className="md:max-w-sm"
                        />
                        {searchTooShort && <p className="text-xs text-destructive">Minimal {MIN_SEARCH} karakter (mis. TRF-OUT-20260714).</p>}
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
                    <CardTitle>Log Barang Keluar</CardTitle>
                </CardHeader>
                <CardContent>
                    <DataGrid
                        dataSource={stockOutData}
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
                        <Column
                            caption=""
                            width={90}
                            allowFiltering={false}
                            allowSorting={false}
                            allowExporting={false}
                            cellRender={(cellData) => {
                                const data = cellData.data as StockOutData;
                                return (
                                    <div className="flex items-center gap-1">
                                        <Tooltip>
                                            <TooltipTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() => router.visit(route('gudang.surat-jalan', { id: data.id, source_type: data.source_type }))}
                                                >
                                                    <TruckIcon className="h-4 w-4" />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent>Lihat Detail Surat Jalan</TooltipContent>
                                        </Tooltip>
                                        {(data.has_invoice && data.invoice_id) ? (
                                            <Tooltip>
                                                <TooltipTrigger asChild>
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        onClick={() => router.visit(route('sales.show', data.invoice_id as number))}
                                                    >
                                                        <ReceiptIcon className="h-4 w-4" />
                                                    </Button>
                                                </TooltipTrigger>
                                                <TooltipContent>Lihat Invoice terkait</TooltipContent>
                                            </Tooltip>
                                        ) : null}
                                    </div>
                                );
                            }}
                        />
                        <Column dataField="timestamp" caption="Timestamp" dataType="datetime" format="dd/MM/yyyy HH:mm:ss" allowFiltering={false} />
                        <Column
                            dataField="transnumber"
                            caption="No. Transaksi"
                            cellRender={(cellData) => {
                                const data = cellData.data as StockOutData;
                                return (
                                    <Link
                                        href={route('gudang.surat-jalan', { id: data.id, source_type: data.source_type })}
                                        className="underline"
                                    >
                                        {data.transnumber}
                                    </Link>
                                );
                            }}
                        />
                        <Column dataField="from_store" caption="Dari Toko Cabang" />
                        <Column
                            caption="Tujuan"
                            cellRender={(cellData) => {
                                const data = cellData.data;
                                return data.destination_type === 'store' ?
                                    data.to_store || '-' :
                                    `Customer: ${data.customer_name || '-'}`;
                            }}
                        />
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

export default StockOutGrid;
