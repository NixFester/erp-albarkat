import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { DataGrid, Column, Paging, HeaderFilter, Selection } from 'devextreme-react/data-grid';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Link, router, useForm } from '@inertiajs/react';
import { formatCurrency } from '@/lib/utils';
import { Switch } from '@/components/ui/switch';
import { useMemo, useState } from 'react';
import ExcelJS from 'exceljs';
import { CalendarDotIcon, CalendarDotsIcon, CalendarIcon, FunnelIcon, InvoiceIcon, FileXlsIcon } from '@phosphor-icons/react';
import { endOfDay, endOfMonth, format, startOfDay, startOfMonth, subDays } from 'date-fns';

type DateFilter = 'today' | 'week' | 'month' | 'custom';

// Minimum characters before an invoice-number search is allowed to run — at least
// the date prefix (e.g. 20260713 in 202607130001NA) so it can't match all-time.
const MIN_SEARCH = 8;

export interface Stats {
  total_invoices: number;
  total_sales: number;
  total_paid: number;
  total_unpaid: number;
  total_qty?: number;
}

export interface InvoiceItem {
  qty: number;
  price?: number;
  product?: { name: string };
  product_variant?: { name: string };
  product_variant_size?: { size?: string };
  notes?: string;
}

export interface InvoicePayment {
  id: number;
  amount: number;
  payment_method_id: number;
  reference_number?: string;
  notes?: string;
  created_at: string;
  payment_method?: {
    id: number;
    name: string;
  };
}

export interface InvoiceRow {
  id: number;
  invoice_number: string;
  customer_name: string;
  total_amount: number;
  paid_amount: number;
  payment_status: 'unpaid' | 'partial' | 'paid';
  is_cancelled?: boolean;
  created_at: string;
  items?: InvoiceItem[];
  payments?: InvoicePayment[];
}

export interface Store { id: number; name: string }
export interface User { id: number; role: string, name: string; store?: { id: number; is_main: boolean } }

export type SalesRow = InvoiceRow & {
  summary_desc: string;
  summary_qty: number;
  latest_payment_method?: string;
  latest_payment_desc?: string;
};

export default function SalesGrid({ invoices, stats, stores = [], user, showHeaderCard = true, statsMode: controlledMode, onChangeStatsMode }: {
  invoices: InvoiceRow[];
  stats: Stats;
  stores?: Store[];
  user: User;
  showHeaderCard?: boolean;
  statsMode?: 'nominal' | 'qty';
  onChangeStatsMode?: (mode: 'nominal' | 'qty') => void;
}) {
  // Determine current filter based on URL parameters
  const urlParams = new URLSearchParams(window.location.search);
  const startDate = urlParams.get('start_date');
  const endDate = urlParams.get('end_date');
  const storeId = urlParams.get('store_id');
  const cancelledParam = urlParams.get('cancelled') || 'active';
  const searchParam = urlParams.get('search') || '';

  const determineFilterType = (): DateFilter => {
    if (!startDate || !endDate) return 'today';
    const today = new Date();
    const todayStart = format(startOfDay(today), 'yyyy-MM-dd');
    const todayEnd = format(endOfDay(today), 'yyyy-MM-dd');
    const weekAgo = subDays(today, 7);
    const weekStart = format(startOfDay(weekAgo), 'yyyy-MM-dd');
    const weekEnd = format(endOfDay(today), 'yyyy-MM-dd');
    const monthStart = format(startOfMonth(today), 'yyyy-MM-dd');
    const monthEnd = format(endOfMonth(today), 'yyyy-MM-dd');
    if (startDate === todayStart && endDate === todayEnd) return 'today';
    if (startDate === weekStart && endDate === weekEnd) return 'week';
    if (startDate === monthStart && endDate === monthEnd) return 'month';
    return 'custom';
  };

  const [pendingDateFilter, setPendingDateFilter] = useState<DateFilter>(determineFilterType());
  const [pendingSelectedStore, setPendingSelectedStore] = useState<string>(storeId || 'all');
  const [pendingCancelled, setPendingCancelled] = useState<string>(cancelledParam);
  const [pendingInvoiceNo, setPendingInvoiceNo] = useState<string>(searchParam);
  const [customRange, setCustomRange] = useState<{ start: string | null; end: string | null }>({
    start: startDate,
    end: endDate,
  });

  const today = new Date();
  const { setData } = useForm({
    start_date: startDate || format(startOfDay(today), 'yyyy-MM-dd'),
    end_date: endDate || format(endOfDay(today), 'yyyy-MM-dd'),
    store_id: storeId,
  });

  const applyFilters = () => {
    // Searching by invoice number ignores the date range entirely. Requires the
    // minimum length; shorter terms fall through to the date filter.
    const trimmedSearch = pendingInvoiceNo.trim();
    if (trimmedSearch.length >= MIN_SEARCH) {
      router.get(
        route('sales.index'),
        {
          search: trimmedSearch,
          store_id: pendingSelectedStore !== 'all' ? pendingSelectedStore : undefined,
          cancelled: pendingCancelled !== 'active' ? pendingCancelled : undefined,
        },
        { preserveScroll: true, preserveState: true },
      );
      return;
    }

    let dateData: { start_date: string; end_date: string; store_id?: string | null } | null = null;
    if (pendingDateFilter === 'today') {
      const today = new Date();
      dateData = { start_date: format(startOfDay(today), 'yyyy-MM-dd'), end_date: format(endOfDay(today), 'yyyy-MM-dd') };
    } else if (pendingDateFilter === 'week') {
      const today = new Date();
      const weekAgo = subDays(today, 7);
      dateData = { start_date: format(startOfDay(weekAgo), 'yyyy-MM-dd'), end_date: format(endOfDay(today), 'yyyy-MM-dd') };
    } else if (pendingDateFilter === 'month') {
      const today = new Date();
      dateData = { start_date: format(startOfMonth(today), 'yyyy-MM-dd'), end_date: format(endOfMonth(today), 'yyyy-MM-dd') };
    } else if (pendingDateFilter === 'custom') {
      if (customRange.start && customRange.end) {
        dateData = { start_date: customRange.start, end_date: customRange.end };
      }
    }

    if (dateData) {
      if (pendingSelectedStore !== 'all') dateData.store_id = pendingSelectedStore;
      if (pendingCancelled !== 'active') (dateData as any).cancelled = pendingCancelled;
      setData({ ...dateData, store_id: pendingSelectedStore !== 'all' ? pendingSelectedStore : null } as any);
      router.get(route('sales.index'), { ...dateData, cancelled: pendingCancelled !== 'active' ? pendingCancelled : undefined }, { preserveScroll: true, preserveState: true });
    }
  };

  const searchTooShort = pendingInvoiceNo.trim().length > 0 && pendingInvoiceNo.trim().length < MIN_SEARCH;

  const [uncontrolledMode, setUncontrolledMode] = useState<'nominal' | 'qty'>('nominal');
  const statsMode = controlledMode ?? uncontrolledMode;
  const setStatsMode = (next: 'nominal' | 'qty') => {
    if (onChangeStatsMode) onChangeStatsMode(next);
    else setUncontrolledMode(next);
  };

  const getSelectedStoreName = () => {
    if (pendingSelectedStore === 'all') {
      return 'SEMUA TOKO';
    }
    const store = stores.find(s => s.id.toString() === pendingSelectedStore);
    if (store) {
      const name = store.name.toUpperCase();
      if (name.includes('UTAMA') || name.includes('PUSAT')) {
        return 'PUSAT';
      }
      return name;
    }
    // Fallback to user's store
    const userStoreName = (user?.store as any)?.name || 'PUSAT';
    const name = userStoreName.toUpperCase();
    if (name.includes('UTAMA') || name.includes('PUSAT')) {
      return 'PUSAT';
    }
    return name;
  };

  const getExportPeriod = () => {
    const startStr = startDate;
    const endStr = endDate;

    const months = [
      'JANUARI', 'FEBRUARI', 'MARET', 'APRIL', 'MEI', 'JUNI',
      'JULI', 'AGUSTUS', 'SEPTEMBER', 'OKTOBER', 'NOVEMBER', 'DESEMBER'
    ];

    if (!startStr || !endStr) {
      const now = new Date();
      return `${months[now.getMonth()]} ${now.getFullYear()}`;
    }

    const start = new Date(startStr);
    const end = new Date(endStr);

    const startMonth = start.getMonth();
    const endMonth = end.getMonth();
    const startYear = start.getFullYear();
    const endYear = end.getFullYear();

    if (startMonth === endMonth && startYear === endYear) {
      return `${months[startMonth]} ${startYear}`;
    } else {
      const formatDateStr = (d: Date) => {
        const day = String(d.getDate()).padStart(2, '0');
        const month = months[d.getMonth()];
        const year = d.getFullYear();
        return `${day} ${month} ${year}`;
      };
      return `PERIODE ${formatDateStr(start)} - ${formatDateStr(end)}`;
    }
  };

  const getInvoicePayments = (inv: InvoiceRow) => {
    let edc = 0;
    let cash = 0;
    let transfer = 0;

    (inv.payments || []).forEach((p) => {
      const methodName = (p.payment_method?.name || '').toLowerCase();
      const amount = Number(p.amount || 0);

      if (methodName === 'cash' || methodName === 'tunai') {
        cash += amount;
      } else if (methodName === 'transfer') {
        transfer += amount;
      } else if (
        ['debit', 'credit card', 'qris'].includes(methodName) ||
        methodName.includes('debit') ||
        methodName.includes('credit') ||
        methodName.includes('qris') ||
        methodName.includes('edc')
      ) {
        edc += amount;
      } else {
        edc += amount;
      }
    });

    const totalAmount = Number(inv.total_amount || 0);
    const paidAmount = Number(inv.paid_amount || 0);
    const piutang = totalAmount > paidAmount ? totalAmount - paidAmount : 0;

    return { edc, cash, transfer, piutang };
  };

  const exportPenjualanExcel = async () => {
    const workbook = new ExcelJS.Workbook();
    const ws = workbook.addWorksheet('Laporan Penjualan');

    ws.columns = [
      { width: 14 }, // A: TANGGAL
      { width: 16 }, // B: NO KWITANSI
      { width: 22 }, // C: NAMA CUSTOMER
      { width: 14 }, // D: KODE BARANG
      { width: 32 }, // E: NAMA BARANG
      { width: 8 },  // F: QTY
      { width: 16 }, // G: HARGA SATUAN
      { width: 16 }, // H: SUB TOTAL
      { width: 16 }, // I: TOTAL SALES
      { width: 16 }, // J: GRAND TOTAL
      { width: 16 }, // K: EDC
      { width: 16 }, // L: CASH
      { width: 16 }, // M: TRANSFER
      { width: 16 }, // N: PIUTANG
    ];

    const borderStyle: any = {
      top: { style: 'thin' },
      left: { style: 'thin' },
      bottom: { style: 'thin' },
      right: { style: 'thin' }
    };

    const applyCellStyle = (cell: ExcelJS.Cell, options: {
      bold?: boolean;
      size?: number;
      horizontal?: ExcelJS.Alignment['horizontal'];
      numFmt?: string;
      border?: boolean;
      fill?: string;
    }) => {
      cell.font = {
        name: 'Calibri',
        size: options.size || 11,
        bold: !!options.bold
      };
      cell.alignment = {
        vertical: 'middle',
        horizontal: options.horizontal || 'left',
        wrapText: true
      };
      if (options.numFmt) {
        cell.numFmt = options.numFmt;
      }
      if (options.border) {
        cell.border = borderStyle;
      }
      if (options.fill) {
        cell.fill = {
          type: 'pattern',
          pattern: 'solid',
          fgColor: { argb: options.fill }
        };
      }
    };

    // Row 1: Title
    ws.mergeCells(1, 1, 1, 14);
    const t1 = ws.getCell('A1');
    t1.value = 'LAPORAN PENJUALAN';
    applyCellStyle(t1, { bold: true, size: 16, horizontal: 'center' });
    t1.font.underline = true;
    ws.getRow(1).height = 30;

    // Row 2: Empty
    ws.getRow(2).height = 15;

    // Row 3: Subtitle
    ws.mergeCells(3, 1, 3, 14);
    const t2 = ws.getCell('A3');
    t2.value = `${getSelectedStoreName()} ${getExportPeriod()}`;
    applyCellStyle(t2, { bold: true, size: 14, horizontal: 'center' });
    t2.font.underline = true;
    ws.getRow(3).height = 25;

    // Row 4: Creator info
    const t3 = ws.getCell('A4');
    t3.value = `Create : ${user?.name || ''}`;
    applyCellStyle(t3, { bold: false, size: 11, horizontal: 'left' });
    t3.font.underline = true;
    ws.getRow(4).height = 20;

    const totalSubTotal = invoices.reduce((sum, inv) => {
      return sum + (inv.items || []).reduce((itemSum, item) => itemSum + (Number(item.qty || 0) * Number(item.price || 0)), 0);
    }, 0);

    const totalSales = invoices.reduce((sum, inv) => sum + Number(inv.total_amount || 0), 0);

    let totalEdc = 0;
    let totalCash = 0;
    let totalTransfer = 0;
    let totalPiutang = 0;

    invoices.forEach((inv) => {
      const { edc, cash, transfer, piutang } = getInvoicePayments(inv);
      totalEdc += edc;
      totalCash += cash;
      totalTransfer += transfer;
      totalPiutang += piutang;
    });

    // Row 5: Summary Row (Totals)
    const summaryRow = ws.getRow(5);
    summaryRow.height = 22;

    summaryRow.getCell(7).value = { formula: `SUM(H8:H2000)`, result: totalSubTotal }; // G5
    summaryRow.getCell(8).value = { formula: `SUM(H8:H2000)`, result: totalSubTotal }; // H5
    summaryRow.getCell(9).value = { formula: `SUM(I8:I2000)`, result: totalSales };    // I5
    summaryRow.getCell(10).value = { formula: `SUM(I8:I2000)`, result: totalSales };   // J5
    summaryRow.getCell(11).value = { formula: `SUM(K8:K2000)`, result: totalEdc };     // K5
    summaryRow.getCell(12).value = { formula: `SUM(L8:L2000)`, result: totalCash };    // L5
    summaryRow.getCell(13).value = { formula: `SUM(M8:M2000)`, result: totalTransfer };// M5
    summaryRow.getCell(14).value = { formula: `SUM(N8:N2000)`, result: totalPiutang }; // N5

    for (let col = 7; col <= 14; col++) {
      const cell = summaryRow.getCell(col);
      const isRp = col >= 10;
      const numFmt = isRp
        ? '"Rp" #,##0;"Rp" (#,##0);"Rp" "-"'
        : '#,##0;-#,##0;"-"';
      applyCellStyle(cell, { bold: true, horizontal: 'right', border: true, numFmt });
    }

    // Row 6: Merged headers
    ws.mergeCells(6, 6, 6, 9);
    const hPenjualan = ws.getCell('F6');
    hPenjualan.value = 'PENJUALAN';
    applyCellStyle(hPenjualan, { bold: true, horizontal: 'center', border: true });

    ws.mergeCells(6, 11, 6, 14);
    const hPembayaran = ws.getCell('K6');
    hPembayaran.value = 'JENIS PEMBAYARAN TRANSAKSI';
    applyCellStyle(hPembayaran, { bold: true, horizontal: 'center', border: true });

    const merges = [
      { col: 1, text: 'TANGGAL' },
      { col: 2, text: 'NO KWITANSI' },
      { col: 3, text: 'NAMA CUSTOMER' },
      { col: 4, text: 'KODE BARANG' },
      { col: 5, text: 'NAMA BARANG' },
      { col: 10, text: 'GRAND TOTAL' },
    ];

    merges.forEach(({ col, text }) => {
      ws.mergeCells(6, col, 7, col);
      const cell = ws.getCell(6, col);
      cell.value = text;
      applyCellStyle(cell, { bold: true, horizontal: 'center', border: true });
    });

    const row7Headers = [
      { col: 6, text: 'QTY' },
      { col: 7, text: 'HARGA SATUAN' },
      { col: 8, text: 'SUB TOTAL' },
      { col: 9, text: 'TOTAL SALES' },
      { col: 11, text: 'EDC' },
      { col: 12, text: 'CASH' },
      { col: 13, text: 'TRANSFER' },
      { col: 14, text: 'PIUTANG' },
    ];

    row7Headers.forEach(({ col, text }) => {
      const cell = ws.getCell(7, col);
      cell.value = text;
      applyCellStyle(cell, { bold: true, horizontal: 'center', border: true });
    });

    ws.getRow(6).height = 22;
    ws.getRow(7).height = 22;

    let currentRow = 8;
    let runningTotal = 0;

    invoices.forEach((inv) => {
      const items = inv.items || [];
      const itemsToRender = items.length > 0 ? items : [{ qty: 0, price: 0 }];
      const { edc, cash, transfer, piutang } = getInvoicePayments(inv);
      runningTotal += Number(inv.total_amount || 0);

      const startRow = currentRow;

      itemsToRender.forEach((item: any, itemIndex) => {
        const row = ws.getRow(currentRow);
        row.height = 20;

        const productName = item.product?.name || '';
        const variantName = item.product_variant?.name || '';
        const size = item.product_variant_size?.size || '';
        let namaBarang = productName;
        if (variantName) namaBarang += ` - ${variantName}`;
        if (size) namaBarang += ` ${size}`;

        row.getCell(4).value = '';
        row.getCell(5).value = namaBarang;
        row.getCell(6).value = Number(item.qty || 0);
        row.getCell(7).value = Number(item.price || 0);
        row.getCell(8).value = { formula: `F${currentRow}*G${currentRow}`, result: Number(item.qty || 0) * Number(item.price || 0) };

        if (itemIndex === 0) {
          row.getCell(1).value = inv.created_at ? format(new Date(inv.created_at), 'dd/MM/yy') : '';
          row.getCell(2).value = inv.invoice_number;
          row.getCell(3).value = inv.customer_name;
          row.getCell(9).value = Number(inv.total_amount || 0);
          row.getCell(10).value = runningTotal;
          row.getCell(11).value = edc > 0 ? edc : null;
          row.getCell(12).value = cash > 0 ? cash : null;
          row.getCell(13).value = transfer > 0 ? transfer : null;
          row.getCell(14).value = piutang > 0 ? piutang : null;
        }

        for (let col = 1; col <= 14; col++) {
          const cell = row.getCell(col);
          const horizontal: ExcelJS.Alignment['horizontal'] =
            col === 1 || col === 2 || col === 4 || col === 6 ? 'center' :
            col === 3 || col === 5 ? 'left' : 'right';
          const numFmt = (col >= 7) ? '#,##0;-#,##0;"-"' : undefined;
          applyCellStyle(cell, { horizontal, border: true, numFmt });
        }

        currentRow++;
      });

      const endRow = currentRow - 1;
      if (endRow > startRow) {
        ws.mergeCells(startRow, 1, endRow, 1);
        ws.mergeCells(startRow, 2, endRow, 2);
        ws.mergeCells(startRow, 3, endRow, 3);
        ws.mergeCells(startRow, 9, endRow, 9);
        ws.mergeCells(startRow, 10, endRow, 10);
        ws.mergeCells(startRow, 11, endRow, 11);
        ws.mergeCells(startRow, 12, endRow, 12);
        ws.mergeCells(startRow, 13, endRow, 13);
        ws.mergeCells(startRow, 14, endRow, 14);

        for (let col of [1, 2, 3, 9, 10, 11, 12, 13, 14]) {
          const cell = ws.getCell(startRow, col);
          const horizontal: ExcelJS.Alignment['horizontal'] =
            col === 1 || col === 2 ? 'center' :
            col === 3 ? 'left' : 'right';
          const numFmt = (col >= 7) ? '#,##0;-#,##0;"-"' : undefined;
          applyCellStyle(cell, { horizontal, border: true, numFmt });
        }
      }
    });

    const lastDataRow = currentRow - 1;

    summaryRow.getCell(7).value = { formula: `SUM(H8:H${lastDataRow})`, result: totalSubTotal };
    summaryRow.getCell(8).value = { formula: `SUM(H8:H${lastDataRow})`, result: totalSubTotal };
    summaryRow.getCell(9).value = { formula: `SUM(I8:I${lastDataRow})`, result: totalSales };
    summaryRow.getCell(10).value = { formula: `SUM(I8:I${lastDataRow})`, result: totalSales };
    summaryRow.getCell(11).value = { formula: `SUM(K8:K${lastDataRow})`, result: totalEdc };
    summaryRow.getCell(12).value = { formula: `SUM(L8:L${lastDataRow})`, result: totalCash };
    summaryRow.getCell(13).value = { formula: `SUM(M8:M${lastDataRow})`, result: totalTransfer };
    summaryRow.getCell(14).value = { formula: `SUM(N8:N${lastDataRow})`, result: totalPiutang };

    for (let i = 0; i < 10; i++) {
      const row = ws.getRow(currentRow);
      row.height = 20;
      row.getCell(8).value = { formula: `F${currentRow}*G${currentRow}`, result: 0 };
      for (let col = 1; col <= 14; col++) {
        const cell = row.getCell(col);
        const horizontal: ExcelJS.Alignment['horizontal'] =
          col === 1 || col === 2 || col === 4 || col === 6 ? 'center' :
          col === 3 || col === 5 ? 'left' : 'right';
        const numFmt = (col >= 7) ? '#,##0;-#,##0;"-"' : undefined;
        applyCellStyle(cell, { horizontal, border: true, numFmt });
      }
      currentRow++;
    }

    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const urlBlob = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = urlBlob;

    const dateFormatted = getExportPeriod().toLowerCase().replace(/\s+/g, '_');
    a.download = `laporan_penjualan_${getSelectedStoreName().toLowerCase()}_${dateFormatted}.xlsx`;
    a.click();
    window.URL.revokeObjectURL(urlBlob);
  };

  const invoicesWithSummary: SalesRow[] = useMemo(() => {
    return invoices.map((inv) => {
      const parts: string[] = [];
      let totalQty = 0;
      (inv.items || []).forEach((it) => {
        const model = it.product?.name;
        const variant = it.product_variant?.name;
        const qty = Number(it.qty || 0);
        const notes = it.notes;
        totalQty += qty;

        let itemDesc = '';
        if (model && variant) {
          itemDesc = `${model} - ${variant}`;
        } else if (model) {
          itemDesc = model;
        }

        if (itemDesc) {
          if (notes) {
            parts.push(`${itemDesc} (${qty} pcs) - ${notes}`);
          } else {
            parts.push(`${itemDesc} (${qty} pcs)`);
          }
        }
      });

      const desc = parts.join('; ');

      // Get latest payment information
      const latestPayment = inv.payments && inv.payments.length > 0 ? inv.payments[0] : null;
      const latestPaymentMethod = latestPayment?.payment_method?.name || '';
      const latestPaymentDesc = latestPayment?.notes || '';

      return {
        ...inv,
        summary_desc: desc,
        summary_qty: totalQty,
        latest_payment_method: latestPaymentMethod,
        latest_payment_desc: latestPaymentDesc
      } as SalesRow;
    });
  }, [invoices]);

  return (
    <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto">
      {showHeaderCard && (
        <div className="grid grid-cols-1 gap-4 mb-6">
          <Card className={`w-full`}>
            <CardContent className='relative flex items-center justify-between pr-20'>
              <div className={`p-2 rounded-xl bg-background text-primary`}>
                <InvoiceIcon className='size-6' />
              </div>
              <div className='flex flex-col items-end gap-1'>
                <div className='flex items-center gap-2'>
                  <span className='block'>Total Penjualan</span>
                </div>
                <span className='block font-semibold text-2xl'>
                  {statsMode === 'nominal' ? formatCurrency(stats.total_sales) : (stats.total_qty ?? 0)}
                </span>
              </div>
              <div className="absolute right-4 top-1/2 -translate-y-1/2 flex flex-col items-center gap-3 text-xs text-muted-foreground">
                <span>Qty</span>
                <Switch
                  orientation="vertical"
                  checked={statsMode === 'nominal'}
                  onCheckedChange={(checked) => setStatsMode(checked ? 'nominal' : 'qty')}
                  aria-label="Toggle nominal/qty"
                />
                <span>Nominal</span>
              </div>
            </CardContent>
          </Card>
        </div>
      )}

      {/* Filter Card */}
      <Card className="mb-4">
        <CardHeader>
          <div className="flex items-center gap-2">
            <FunnelIcon className="h-5 w-5 text-primary" />
            <CardTitle className="text-lg">Filter</CardTitle>
          </div>
        </CardHeader>
        <CardContent className="space-y-4">
          <div className="space-y-2">
            <label className="text-sm font-medium inline-block">Cari No. Invoice</label>
            <Input
              value={pendingInvoiceNo}
              onChange={(e) => setPendingInvoiceNo(e.target.value)}
              onKeyDown={(e) => { if (e.key === 'Enter' && !searchTooShort) applyFilters(); }}
              placeholder="Ketik nomor invoice…"
              className="md:max-w-sm"
            />
            {searchTooShort && <p className="text-xs text-destructive">Minimal {MIN_SEARCH} karakter.</p>}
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
                <Button variant={pendingDateFilter === 'today' ? 'default' : 'outline'} size="sm" onClick={() => setPendingDateFilter('today')} className="flex items-center gap-1">
                  <CalendarIcon className="h-4 w-4" />
                  Hari Ini
                </Button>
                <Button variant={pendingDateFilter === 'week' ? 'default' : 'outline'} size="sm" onClick={() => setPendingDateFilter('week')} className="flex items-center gap-1">
                  <CalendarDotIcon className="h-4 w-4" />
                  7 Hari Terakhir
                </Button>
                <Button variant={pendingDateFilter === 'month' ? 'default' : 'outline'} size="sm" onClick={() => setPendingDateFilter('month')} className="flex items-center gap-1">
                  <CalendarDotsIcon className="h-4 w-4" />
                  Bulan Ini ({Intl.DateTimeFormat('id-ID', { month: 'long' }).format(new Date())})
                </Button>
                <Button variant={pendingDateFilter === 'custom' ? 'default' : 'outline'} size="sm" onClick={() => setPendingDateFilter('custom')} className="flex items-center gap-1">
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
                    value={customRange.start || ''}
                    onChange={(e) => setCustomRange({ ...customRange, start: e.target.value })}
                    className="w-full border border-input rounded-md px-3 py-2 text-sm bg-background text-foreground focus:outline-none focus:ring-2 focus:ring-ring focus:border-transparent"
                  />
                </div>
                <div>
                  <label className="block text-sm font-medium mb-1 text-foreground">Tanggal Akhir</label>
                  <input
                    type="date"
                    value={customRange.end || ''}
                    onChange={(e) => setCustomRange({ ...customRange, end: e.target.value })}
                    className="w-full border border-input rounded-md px-3 py-2 text-sm bg-background text-foreground focus:outline-none focus:ring-2 focus:ring-ring focus:border-transparent"
                  />
                </div>
              </div>
            </div>
          )}

          <div className="border-t pt-4 flex items-center justify-between gap-4">
            <div className="flex items-center gap-2">
              <label className="text-sm font-medium whitespace-nowrap">Status:</label>
              <Combobox
                value={pendingCancelled}
                onChange={(v) => setPendingCancelled(v)}
                options={[
                  { value: 'active', label: 'Aktif' },
                  { value: 'all', label: 'Semua' },
                  { value: 'cancelled', label: 'Dibatalkan' },
                ]}
                placeholder="Pilih status"
              />
            </div>
            <Button onClick={applyFilters} disabled={(pendingDateFilter === 'custom' && (!customRange.start || !customRange.end)) || searchTooShort} className="w-full md:w-auto" size={"lg"}>
              <FunnelIcon className="h-4 w-4 mr-2" />
              Terapkan Filter
            </Button>
          </div>
        </CardContent>
      </Card>

      {/* Sales Data Grid */}
      <Card>
        <CardHeader className="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
          <div>
            <CardTitle>Daftar Invoice</CardTitle>
            <CardDescription>Daftar semua invoice penjualan</CardDescription>
          </div>
          <Button onClick={exportPenjualanExcel} variant="outline" className="flex items-center gap-2 self-start md:self-auto border-emerald-600 text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-950/20">
            <FileXlsIcon className="h-5 w-5" />
            Export Penjualan
          </Button>
        </CardHeader>
        <CardContent>
          <DataGrid dataSource={invoicesWithSummary} showBorders allowColumnReordering rowAlternationEnabled hoverStateEnabled>
            <Selection mode="single" />
            <HeaderFilter visible />
            <Paging defaultPageSize={10} />
            <Column dataField="created_at" caption="Timestamp" dataType="datetime" format="dd/MM/yyyy HH:mm" />
            <Column dataField="invoice_number" caption="No. Invoice" cellRender={(data: { data: SalesRow; value: string }) => (
              <Link href={route('sales.show', data.data.id)} className="underline">{data.value}</Link>
            )} />
            <Column
              caption="Status"
              width={120}
              alignment="center"
              cellRender={(data: { data: SalesRow }) => (
                data.data.is_cancelled
                  ? <span className="px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400">Dibatalkan</span>
                  : <span className="px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400">Aktif</span>
              )}
            />
            <Column dataField="summary_desc" caption="Detil Barang" width={400} cellRender={(data: { data: SalesRow }) => {
              const qty = data.data.summary_qty as number;
              const items = data.data.items || [];

              return (
                <div className="space-y-2">
                  {items.length > 0 ? (
                    <div className="space-y-1">
                      {items.map((item, index) => {
                        const model = item.product?.name || '';
                        const variant = item.product_variant?.name || '';
                        const itemName = variant ? `${model} - ${variant}` : model;

                        return (
                          <div key={index} className="text-sm">
                            <div className="font-medium">
                              {itemName} ({item.qty} pcs)
                            </div>
                          </div>
                        );
                      })}
                    </div>
                  ) : (
                    <div className="text-sm text-muted-foreground">No items</div>
                  )}
                  <div className="text-xs text-muted-foreground font-medium border-t pt-1">
                    Total Qty: {qty} pcs
                  </div>
                </div>
              );
            }} />
            <Column dataField="latest_payment_method" caption="Metode & Ket. Pembayaran" width={200} cellRender={(data: { data: SalesRow }) => {
              const method = data.data.latest_payment_method;
              const desc = data.data.latest_payment_desc;
              const payments = data.data.payments || [];

              if (payments.length === 0) {
                return <div className="text-sm text-muted-foreground">No payment yet</div>;
              }

              return (
                <div className="flex items-center gap-2">
                  {method && (
                    <div className="text-sm font-medium">{method}</div>
                  )}
                  {desc && method && <span className="text-muted-foreground">-</span>}
                  {desc && (
                    <div className="text-sm inline-block">{desc}</div>
                  )}
                </div>
              );
            }} />
            <Column dataField="total_amount" caption="Total" dataType="number" format="currency" alignment="right" />
          </DataGrid>
        </CardContent>
      </Card>
    </div>
  );
}
