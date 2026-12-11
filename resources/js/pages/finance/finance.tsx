import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Combobox } from '@/components/ui/combobox';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import AppLayout from '@/layouts/app-layout';
import { formatCurrency } from '@/lib/utils';
import { BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/react';
import { Column, DataGrid } from 'devextreme-react/data-grid';
import ExcelJS from 'exceljs';
import {
    CalendarDotIcon,
    CalendarDotsIcon,
    CalendarIcon,
    ClockCountdownIcon,
    ExportIcon,
    FileXlsIcon,
    FunnelIcon,
    SignInIcon,
    SignOutIcon,
} from '@phosphor-icons/react';
import { useMutation } from '@tanstack/react-query';
import { endOfDay, endOfMonth, format, startOfDay, startOfMonth, subDays } from 'date-fns';
import { useEffect, useMemo, useState } from 'react';
import ExpenseTab from './components/ExpenseTab';
import IncomeTab from './components/IncomeTab';
import PendingTab from './components/PendingTab';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Keuangan', href: '/finance' }];

interface IncomeRow {
    id: number;
    invoice_number: string;
    amount: number;
    method: string;
    notes?: string;
    created_at: string;
    store_name?: string;
    is_stored?: boolean | number;
}

interface ExpenseRow {
    id?: number;
    description: string;
    total: number;
    notes?: string;
    attachment_path?: string | null;
    store_name?: string;
    description_lookup_id?: number;
    transaction_date?: string;
}

interface PendingRow {
    id?: number;
    type: 'utang' | 'piutang';
    description: string;
    amount: number;
    notes?: string;
    attachment_path?: string | null;
    invoice_id?: number | null;
    store_name?: string;
    description_lookup_id?: number;
    transaction_date?: string;
}

type DateFilter = 'today' | 'week' | 'month' | 'custom';

interface Store {
    id: number;
    name: string;
}
interface User {
    id: number;
    role: string;
    name: string;
    store?: { id: number; is_main: boolean };
}

export default function Finance({
    income = [],
    expenses = [],
    utang = [],
    piutang = [],
    stores = [],
    user,
}: {
    income: IncomeRow[];
    expenses: ExpenseRow[];
    utang: PendingRow[];
    piutang: PendingRow[];
    stores?: Store[];
    user: User;
}) {
    // Local (not UTC) YYYY-MM-DD for the default transaction date.
    const todayLocal = () => {
        const d = new Date();
        d.setMinutes(d.getMinutes() - d.getTimezoneOffset());
        return d.toISOString().slice(0, 10);
    };

    const [tab, setTab] = useState('income');
    const [storageFilter, setStorageFilter] = useState<'all' | 'stored'>('all');
    const [expenseForm, setExpenseForm] = useState<ExpenseRow>({ description: '', total: 0, notes: '', description_lookup_id: undefined, transaction_date: todayLocal() });
    const [pendingTab, setPendingTab] = useState<'utang' | 'piutang'>('utang');
    const [pendingForm, setPendingForm] = useState<PendingRow>({
        type: 'utang',
        description: '',
        amount: 0,
        notes: '',
        description_lookup_id: undefined,
        transaction_date: todayLocal(),
    });

    // Define role constants for better readability
    const ROLE_SUPER_ADMIN = 'super_admin';
    const ROLE_ADMIN_TOKO = 'admin_toko';
    const ROLE_ADMIN_ACC = 'admin_acc';

    // Determine user permissions based on store and role
    const isUserMainStore = user.store?.is_main;
    const isSuperAdmin = isUserMainStore && user?.role === ROLE_SUPER_ADMIN;

    // Permissions:
    // - Create: Allowed for super_admin, admin_toko, and admin_acc
    const canCreate = user?.role === ROLE_SUPER_ADMIN || user?.role === ROLE_ADMIN_TOKO || user?.role === ROLE_ADMIN_ACC;

    // - Edit/Delete: Allowed for super_admin, or main store admin_acc
    const canEdit = isSuperAdmin || (isUserMainStore && user?.role === ROLE_ADMIN_ACC);
    const canDelete = isSuperAdmin; // Same logic as edit

    // type UnpaidInvoice = { id: number; invoice_number: string; customer_name: string; balance: number };

    useEffect(() => {
        console.log('Income: ', income);

        // ensure form type follows active sub-tab and reset simple fields
        setPendingForm({ type: pendingTab, description: '', amount: 0, notes: '', description_lookup_id: undefined });
    }, [pendingTab, income]);

    // No need to fetch unpaidInvoices options; utang is derived server-side

    const toNum = (v: unknown) => {
        if (typeof v === 'number') return v;
        if (typeof v === 'string') return Number(v || 0);
        return 0;
    };
    const totalIncome = useMemo(() => income.reduce((sum, r) => sum + toNum(r?.amount), 0), [income]);
    // Breakdown: Tunai (cash) vs Non-Tunai (other methods)
    const totalCash = useMemo(() => {
        return income.reduce((sum, r) => {
            const method = (r?.method || '').toString().toLowerCase();
            const isCash = method.includes('tunai') || method === 'cash';
            return sum + (isCash ? toNum(r?.amount) : 0);
        }, 0);
    }, [income]);
    const totalNonCash = useMemo(() => totalIncome - totalCash, [totalIncome, totalCash]);

    // Storage breakdown
    const totalCashStored = useMemo(() => {
        return income.reduce((sum, r) => {
            const method = (r?.method || '').toString().toLowerCase();
            const isCash = method.includes('tunai') || method === 'cash';
            const isStored = r?.is_stored === true || r?.is_stored === 1;
            return sum + (isCash && isStored ? toNum(r?.amount) : 0);
        }, 0);
    }, [income]);

    const totalStored = useMemo(() => totalCashStored + totalNonCash, [totalCashStored, totalNonCash]);
    const totalExpense = useMemo(() => expenses.reduce((sum, r) => sum + toNum(r?.total), 0), [expenses]);
    const totalPending = useMemo(
        () => utang.reduce((s, r) => s + toNum(r?.amount), 0) + piutang.reduce((s, r) => s + toNum(r?.amount), 0),
        [utang, piutang],
    );

    const storeOptions = useMemo(
        () => [{ value: 'all', label: 'Semua Toko' }, ...stores.map((s) => ({ value: s.id.toString(), label: s.name }))],
        [stores],
    );

    // Helper to get CSRF token and fetch JSON safely
    const getCsrfToken = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '';
    const fetchJson = async (input: RequestInfo | URL, init?: RequestInit) => {
        const res = await fetch(input, init);
        if (!res.ok) throw new Error(`Request failed: ${res.status}`);
        // Some endpoints may return 204/empty
        const text = await res.text();
        try {
            return text ? JSON.parse(text) : null;
        } catch {
            return null;
        }
    };

    // Filters (mirror sales list)
    const urlParams = new URLSearchParams(window.location.search);
    const startDate = urlParams.get('start_date');
    const endDate = urlParams.get('end_date');
    const storeId = urlParams.get('store_id');

    const determineFilterType = (): DateFilter => {
        if (!startDate || !endDate) return 'month';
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
    const [customRange, setCustomRange] = useState<{ start: string | null; end: string | null }>({ start: startDate, end: endDate });
    const defaultExportStart = startDate ?? format(startOfMonth(new Date()), 'yyyy-MM-dd');
    const defaultExportEnd = endDate ?? format(endOfMonth(new Date()), 'yyyy-MM-dd');
    const [exportStart, setExportStart] = useState<string | null>(defaultExportStart);
    const [exportEnd, setExportEnd] = useState<string | null>(defaultExportEnd);
    const [neracaData, setNeracaData] = useState<{ starting_balance: number; rows: any[] } | null>(null);
    const [neracaLoading, setNeracaLoading] = useState(false);

    const selectedStoreName = useMemo(() => {
        if (pendingSelectedStore === 'all') return 'SEMUA CABANG';
        const st = stores.find((s) => s.id.toString() === pendingSelectedStore);
        return st ? st.name.toUpperCase() : 'ALBARKAT ERP';
    }, [pendingSelectedStore, stores]);

    const periodText = useMemo(() => {
        if (!exportStart || !exportEnd) return '';
        const start = new Date(exportStart);
        const end = new Date(exportEnd);
        if (start.getMonth() === end.getMonth() && start.getFullYear() === end.getFullYear()) {
            return Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(start).toUpperCase();
        }
        return `${format(start, 'dd/MM/yyyy')} - ${format(end, 'dd/MM/yyyy')}`;
    }, [exportStart, exportEnd]);

    const tableRows = useMemo(() => {
        if (!neracaData) return [];
        const { starting_balance, rows } = neracaData;

        const result: any[] = [
            {
                id: 'starting',
                waktu: '',
                no_bukti: '',
                deskripsi: 'SISA SALDO BULAN lalu',
                keterangan: '',
                masuk: 0,
                keluar: 0,
                saldo: starting_balance,
                is_starting: true,
                showDate: false,
            },
        ];

        let currentSaldo = starting_balance;
        let lastDate = '';
        rows.forEach((r: any, idx: number) => {
            currentSaldo = currentSaldo + Number(r.masuk || 0) - Number(r.keluar || 0);
            const rowDate = r.waktu ? format(new Date(r.waktu), 'yyyy-MM-dd') : '';
            const isFirstOfDate = rowDate !== lastDate;
            lastDate = rowDate;
            result.push({
                ...r,
                id: `row-${idx}-${r.waktu}`,
                saldo: currentSaldo,
                is_starting: false,
                showDate: isFirstOfDate,
            });
        });

        return result;
    }, [neracaData]);

    const loadNeraca = async () => {
        if (!exportStart || !exportEnd) return;
        setNeracaLoading(true);
        const params = new URLSearchParams({ start_date: exportStart, end_date: exportEnd });
        if (pendingSelectedStore && pendingSelectedStore !== 'all') params.set('store_id', pendingSelectedStore);
        const url = route('finance.neraca') + '?' + params.toString();
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            setNeracaData(data);
        } finally {
            setNeracaLoading(false);
        }
    };

    const exportNeraca = async () => {
        if (!exportStart || !exportEnd) return;
        const params = new URLSearchParams({ start_date: exportStart, end_date: exportEnd });
        if (pendingSelectedStore && pendingSelectedStore !== 'all') params.set('store_id', pendingSelectedStore);
        const url = route('finance.neraca') + '?' + params.toString();
        const res = await fetch(url, { headers: { Accept: 'application/json' } });
        if (!res.ok) return;
        const data = await res.json();
        const { starting_balance, rows } = data;

        const workbook = new ExcelJS.Workbook();
        const ws = workbook.addWorksheet('Neraca');

        ws.columns = [
            { width: 14 },
            { width: 14 },
            { width: 38 },
            { width: 16 },
            { width: 20 },
            { width: 18 },
        ];

        // R1: Title
        ws.mergeCells(1, 1, 1, 6);
        const t1 = ws.getCell('A1');
        t1.value = 'LAPORAN KAS BULANAN';
        t1.font = { bold: true, size: 16, name: 'Calibri' };
        t1.alignment = { horizontal: 'center', vertical: 'middle' };
        ws.getRow(1).height = 30;

        // R2: Subtitle
        ws.mergeCells(2, 1, 2, 6);
        const t2 = ws.getCell('A2');
        t2.value = `${selectedStoreName} | Periode: ${periodText}`;
        t2.font = { bold: true, size: 11, name: 'Calibri' };
        t2.alignment = { horizontal: 'center', vertical: 'middle' };
        ws.getRow(2).height = 22;

        // R4: Headers
        const hdr = ws.getRow(4);
        ['TANGGAL', 'NO BUKTI', 'KETERANGAN', 'UANG MASUK', 'PENGELUARAN TOKO', 'SALDO'].forEach((v, i) => {
            const cell = hdr.getCell(i + 1);
            cell.value = v;
            cell.font = { bold: true, size: 11, name: 'Calibri' };
            cell.alignment = { horizontal: 'center', vertical: 'middle' };
        });
        hdr.height = 22;

        // R5: Starting balance with green background
        const sr = ws.getRow(5);
        sr.getCell(3).value = 'SISA SALDO BULAN lalu';
        sr.getCell(6).value = starting_balance;
        sr.getCell(6).alignment = { horizontal: 'right', vertical: 'middle' };
        [1, 2, 3, 4, 5, 6].forEach((c) => {
            const cell = sr.getCell(c);
            cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFD4EDDA' } };
            cell.font = { bold: true, size: 11, name: 'Calibri' };
            cell.alignment = cell.alignment || { vertical: 'middle' };
        });
        sr.height = 20;

        // Data rows with running balance
        let saldo = starting_balance;
        let lastDate = '';
        let mergeStart: number | null = null;

        rows.forEach((r: any, i: number) => {
            const msk = Number(r.masuk || 0);
            const klr = Number(r.keluar || 0);
            saldo = saldo + msk - klr;
            const tgl = r.waktu ? format(new Date(r.waktu), 'dd/MM/yyyy') : '';
            const rn = 6 + i;

            if (tgl !== lastDate) {
                if (mergeStart !== null && rn - 1 > mergeStart) ws.mergeCells(mergeStart, 1, rn - 1, 1);
                mergeStart = tgl ? rn : null;
                lastDate = tgl;
            }

            const row = ws.getRow(rn);
            const ket = r.keterangan ? `${r.deskripsi} (${r.keterangan})` : r.deskripsi;
            row.getCell(1).value = tgl;
            row.getCell(1).alignment = { horizontal: 'center', vertical: 'middle' };
            row.getCell(2).value = r.no_bukti || '';
            row.getCell(2).alignment = { horizontal: 'center', vertical: 'middle' };
            row.getCell(3).value = ket;
            row.getCell(3).alignment = { vertical: 'middle' };
            row.getCell(4).value = msk || '';
            row.getCell(4).alignment = { horizontal: 'right', vertical: 'middle' };
            row.getCell(5).value = klr || '';
            row.getCell(5).alignment = { horizontal: 'right', vertical: 'middle' };
            row.getCell(6).value = saldo;
            row.getCell(6).alignment = { horizontal: 'right', vertical: 'middle' };
            row.height = 20;
        });

        // Last date merge
        const lastRow = 6 + rows.length - 1;
        if (mergeStart !== null && lastRow > mergeStart) ws.mergeCells(mergeStart, 1, lastRow, 1);

        // Grand total row
        const tr = ws.getRow(6 + rows.length);
        const totalMsk = rows.reduce((s: number, r: any) => s + Number(r.masuk || 0), 0);
        const totalKlr = rows.reduce((s: number, r: any) => s + Number(r.keluar || 0), 0);
        [
            { c: 3, v: 'TOTAL', a: 'center' },
            { c: 4, v: totalMsk, a: 'right' },
            { c: 5, v: totalKlr, a: 'right' },
            { c: 6, v: saldo, a: 'right' },
        ].forEach(({ c, v, a }) => {
            const cell = tr.getCell(c);
            cell.value = v;
            cell.font = { bold: true, size: 11, name: 'Calibri' };
            cell.alignment = { horizontal: a as any, vertical: 'middle' };
        });
        tr.height = 22;

        // Download
        const buffer = await workbook.xlsx.writeBuffer();
        const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
        const urlBlob = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = urlBlob;
        a.download = `neraca_${exportStart}_to_${exportEnd}.xlsx`;
        a.click();
        window.URL.revokeObjectURL(urlBlob);
    };

    const applyFilters = () => {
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
            router.get(route('finance.index'), dateData, { preserveScroll: true, preserveState: true });
        }
    };

    // React Query mutations for create/delete
    const expenseCreate = useMutation({
        mutationFn: async (formData: FormData) =>
            fetchJson(route('finance.expenses.store'), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': getCsrfToken(), Accept: 'application/json' },
                body: formData,
            }),
        onSuccess: () => {
            setExpenseForm({ description: '', total: 0, notes: '', description_lookup_id: undefined });
            const fileInput = document.getElementById('expense_attachment') as HTMLInputElement | null;
            if (fileInput) fileInput.value = '';
            // Refresh only expenses from Inertia
            router.reload({ only: ['expenses'] });
        },
    });
    const expenseDelete = useMutation({
        mutationFn: async (id: number) =>
            fetchJson(route('finance.expenses.delete', { id }), {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': getCsrfToken(), Accept: 'application/json' },
            }),
        onSuccess: () => router.reload({ only: ['expenses'] }),
    });
    const pendingCreate = useMutation({
        mutationFn: async (formData: FormData) =>
            fetchJson(route('finance.pending.store'), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': getCsrfToken(), Accept: 'application/json' },
                body: formData,
            }),
        onSuccess: () => {
            setPendingForm({ type: pendingTab, description: '', amount: 0, notes: '', invoice_id: undefined, description_lookup_id: undefined });
            router.reload({ only: ['utang', 'piutang'] });
        },
    });
    const pendingDeleteMut = useMutation({
        mutationFn: async (id: number) =>
            fetchJson(route('finance.pending.delete', { id }), {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': getCsrfToken(), Accept: 'application/json' },
            }),
        onSuccess: () => router.reload({ only: ['utang', 'piutang'] }),
    });

    // Edit mutations
    const expenseEdit = useMutation({
        mutationFn: async ({ id, formData }: { id: number; formData: FormData }) =>
            fetchJson(route('finance.expenses.update', { id }), {
                method: 'POST', // Using POST with _method=PUT for file uploads
                headers: { 'X-CSRF-TOKEN': getCsrfToken(), Accept: 'application/json' },
                body: formData,
            }),
        onSuccess: () => router.reload({ only: ['expenses'] }),
    });

    const pendingEdit = useMutation({
        mutationFn: async ({ id, formData }: { id: number; formData: FormData }) =>
            fetchJson(route('finance.pending.update', { id }), {
                method: 'POST', // Using POST with _method=PUT for file uploads
                headers: { 'X-CSRF-TOKEN': getCsrfToken(), Accept: 'application/json' },
                body: formData,
            }),
        onSuccess: () => router.reload({ only: ['utang', 'piutang'] }),
    });

    // Delete handlers for child components now use mutations
    const deleteExpense = (id: number) => expenseDelete.mutate(id);
    const deletePending = (id: number) => pendingDeleteMut.mutate(id);

    // Edit handlers for child components
    const editExpense = (id: number, formData: FormData) => {
        formData.append('_method', 'PUT');
        expenseEdit.mutate({ id, formData });
    };
    const editPending = (id: number, formData: FormData) => {
        formData.append('_method', 'PUT');
        pendingEdit.mutate({ id, formData });
    };

    const submitExpense = (e: React.FormEvent) => {
        e.preventDefault();
        if (!expenseForm.description_lookup_id) return Promise.resolve(); // enforce lookup selection
        const form = new FormData();
        form.append('description_lookup_id', String(expenseForm.description_lookup_id));
        form.append('total', String(expenseForm.total));
        if (expenseForm.notes) form.append('notes', expenseForm.notes);
        if (expenseForm.transaction_date) form.append('transaction_date', expenseForm.transaction_date);
        const fileInput = document.getElementById('expense_attachment') as HTMLInputElement;
        if (fileInput?.files && fileInput.files[0]) form.append('attachment', fileInput.files[0]);
        return expenseCreate.mutateAsync(form);
    };

    const submitPending = (e: React.FormEvent) => {
        e.preventDefault();
        if (!pendingForm.description_lookup_id) return Promise.resolve(); // enforce lookup selection
        const form = new FormData();
        form.append('type', pendingForm.type);
        form.append('description_lookup_id', String(pendingForm.description_lookup_id));
        form.append('amount', String(pendingForm.amount));
        if (pendingForm.notes) form.append('notes', pendingForm.notes);
        if (pendingForm.transaction_date) form.append('transaction_date', pendingForm.transaction_date);
        if (pendingForm.invoice_id) form.append('invoice_id', String(pendingForm.invoice_id));
        const fileInput = document.getElementById('pending_attachment') as HTMLInputElement;
        if (fileInput?.files && fileInput.files[0]) form.append('attachment', fileInput.files[0]);
        return pendingCreate.mutateAsync(form);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Keuangan" />
            <div className="flex h-full flex-1 flex-col gap-4 overflow-x-auto rounded-xl p-12">
                <Tabs value={tab} onValueChange={setTab} className="mb-4">
                    <div className="flex items-center justify-between gap-3">
                        <TabsList className="flex h-full flex-1 gap-4">
                            <TabsTrigger
                                value="income"
                                className="flex-1 cursor-pointer px-0 data-[state=active]:border-none data-[state=active]:bg-transparent data-[state=active]:shadow-none dark:data-[state=active]:bg-transparent"
                            >
                                <Card
                                    className={`w-full transition-colors hover:bg-primary hover:text-primary-foreground ${tab === 'income' ? 'bg-primary text-primary-foreground' : ''}`}
                                >
                                    <CardContent className="relative flex items-center justify-between pr-24">
                                        <div className="flex flex-col gap-3 items-start">
                                            <div className={`rounded-xl bg-background p-2 text-primary`}>
                                                <SignInIcon className="size-6" />
                                            </div>
                                        </div>

                                        <div className="flex flex-col items-end gap-2">
                                            <div className="flex items-center gap-2 text-sm">
                                                <span className="text-sm opacity-80">
                                                    {storageFilter === 'all' ? 'Total Uang Masuk' : 'Uang Masuk Setoran'}
                                                </span>
                                                <span className="text-xs opacity-80">
                                                    ({formatCurrency(
                                                        storageFilter === 'all' ? totalIncome : totalStored
                                                    )})
                                                </span>
                                            </div>

                                            <div className="flex items-end gap-2 text-sm">
                                                <div className="flex flex-col items-end gap-1">
                                                    <span>{storageFilter === 'all' ? 'Tunai' : 'Belum Setor'}</span>
                                                    <span>
                                                        {formatCurrency(
                                                            storageFilter === 'all' ? totalCash : (totalCash - totalCashStored)
                                                        )}
                                                    </span>
                                                </div>
                                                <div className="flex items-end gap-1">•</div>
                                                <div className="flex flex-col items-end gap-1">
                                                    <span>{storageFilter === 'all' ? 'Non-Tunai' : 'Sudah Setor'}</span>
                                                    <span>
                                                         {formatCurrency(
                                                            storageFilter === 'all' ? totalNonCash : totalCashStored + totalNonCash
                                                        )}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>

                                        <div
                                            className="absolute right-4 top-1/2 -translate-y-1/2 flex flex-col items-center gap-2 text-[10px] text-muted-foreground font-medium"
                                            onClick={(e) => e.stopPropagation()}
                                        >
                                            <Switch
                                                orientation="vertical"
                                                checked={storageFilter === 'stored'}
                                                onCheckedChange={(checked) => setStorageFilter(checked ? 'stored' : 'all')}
                                                aria-label="Toggle original/stored"
                                            />
                                        </div>
                                    </CardContent>
                                </Card>
                            </TabsTrigger>
                            <TabsTrigger
                                value="expense"
                                className="flex-1 cursor-pointer px-0 data-[state=active]:border-none data-[state=active]:bg-transparent data-[state=active]:shadow-none dark:data-[state=active]:bg-transparent"
                            >
                                <Card
                                    className={`w-full transition-colors hover:bg-primary hover:text-primary-foreground py-7.5 ${tab === 'expense' ? 'bg-primary text-primary-foreground' : ''}`}
                                >
                                    <CardContent className="flex items-center justify-between">
                                        <div className={`rounded-xl bg-background p-2 text-primary`}>
                                            <SignOutIcon className="size-6" />
                                        </div>
                                        <div className="flex flex-col items-end gap-2">
                                            <span className="block">Uang Keluar</span>
                                            <span className="block text-2xl font-semibold">{formatCurrency(totalExpense)}</span>
                                        </div>
                                    </CardContent>
                                </Card>
                            </TabsTrigger>
                            <TabsTrigger
                                value="pending"
                                className="flex-1 cursor-pointer px-0 data-[state=active]:border-none data-[state=active]:bg-transparent data-[state=active]:shadow-none dark:data-[state=active]:bg-transparent"
                            >
                                <Card
                                    className={`w-full transition-colors hover:bg-primary hover:text-primary-foreground py-7.5 ${tab === 'pending' ? 'bg-primary text-primary-foreground' : ''}`}
                                >
                                    <CardContent className="flex items-center justify-between">
                                        <div className={`rounded-xl bg-background p-2 text-primary`}>
                                            <ClockCountdownIcon className="size-6" />
                                        </div>
                                        <div className="flex flex-col items-end gap-2">
                                            <span className="block">Uang Pending</span>
                                            <span className="block text-2xl font-semibold text-destructive">{formatCurrency(totalPending)}</span>
                                        </div>
                                    </CardContent>
                                </Card>
                            </TabsTrigger>
                            <TabsTrigger
                                value="neraca"
                                className="aspect-square h-30 max-h-30 min-h-30 w-30 max-w-30 min-w-30 shrink-0 cursor-pointer px-0 data-[state=active]:border-none data-[state=active]:bg-transparent data-[state=active]:shadow-none dark:data-[state=active]:bg-transparent"
                            >
                                <Card
                                    className={`flex h-full w-full items-center justify-center transition-colors hover:bg-primary hover:text-primary-foreground ${tab === 'neraca' ? 'bg-primary text-primary-foreground' : ''}`}
                                >
                                    <CardContent className="flex items-center justify-center p-0">
                                        <ExportIcon className="size-8" />
                                    </CardContent>
                                </Card>
                            </TabsTrigger>
                        </TabsList>
                    </div>

                    {/* Filter Card (hide on Neraca tab) */}
                    {tab !== 'neraca' && (
                        <Card className="mt-4">
                            <CardHeader>
                                <div className="flex items-center gap-2">
                                    <FunnelIcon className="h-5 w-5 text-primary" />
                                    <CardTitle className="text-lg">Filter</CardTitle>
                                </div>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                                    {(user.store?.is_main && stores.length > 1) ? (
                                        <div className="flex-1 space-y-2">
                                            <label className="inline-block text-sm font-medium">Filter Toko</label>
                                            <div className="w-full md:w-1/2">
                                                <Combobox
                                                    value={pendingSelectedStore}
                                                    onChange={setPendingSelectedStore}
                                                    options={storeOptions}
                                                    placeholder="Pilih toko"
                                                />
                                            </div>
                                        </div>
                                    ) : null}
                                    <div className="flex-1 space-y-2">
                                        <label className="inline-block text-sm font-medium">Filter Tanggal</label>
                                        <div className="flex flex-wrap gap-4">
                                            <Button
                                                variant={pendingDateFilter === 'today' ? 'default' : 'outline'}
                                                size="sm"
                                                onClick={() => setPendingDateFilter('today')}
                                                className="flex items-center gap-1"
                                            >
                                                <CalendarIcon className="h-4 w-4" /> Hari Ini
                                            </Button>
                                            <Button
                                                variant={pendingDateFilter === 'week' ? 'default' : 'outline'}
                                                size="sm"
                                                onClick={() => setPendingDateFilter('week')}
                                                className="flex items-center gap-1"
                                            >
                                                <CalendarDotIcon className="h-4 w-4" /> 7 Hari Terakhir
                                            </Button>
                                            <Button
                                                variant={pendingDateFilter === 'month' ? 'default' : 'outline'}
                                                size="sm"
                                                onClick={() => setPendingDateFilter('month')}
                                                className="flex items-center gap-1"
                                            >
                                                <CalendarDotsIcon className="h-4 w-4" /> Bulan Ini (
                                                {Intl.DateTimeFormat('id-ID', { month: 'long' }).format(new Date())})
                                            </Button>
                                            <Button
                                                variant={pendingDateFilter === 'custom' ? 'default' : 'outline'}
                                                size="sm"
                                                onClick={() => setPendingDateFilter('custom')}
                                                className="flex items-center gap-1"
                                            >
                                                <CalendarIcon className="h-4 w-4" /> Kustom
                                            </Button>
                                        </div>
                                    </div>
                                </div>

                                {pendingDateFilter === 'custom' && (
                                    <div className="ml-auto w-1/2 space-y-3 pt-4">
                                        <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                            <div>
                                                <label className="mb-1 block text-sm font-medium text-foreground">Tanggal Mulai</label>
                                                <input
                                                    type="date"
                                                    value={customRange.start || ''}
                                                    onChange={(e) => setCustomRange({ ...customRange, start: e.target.value })}
                                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus:border-transparent focus:ring-2 focus:ring-ring focus:outline-none"
                                                />
                                            </div>
                                            <div>
                                                <label className="mb-1 block text-sm font-medium text-foreground">Tanggal Akhir</label>
                                                <input
                                                    type="date"
                                                    value={customRange.end || ''}
                                                    onChange={(e) => setCustomRange({ ...customRange, end: e.target.value })}
                                                    className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus:border-transparent focus:ring-2 focus:ring-ring focus:outline-none"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                )}

                                <div className="border-t pt-4 text-right">
                                    <Button
                                        onClick={applyFilters}
                                        disabled={pendingDateFilter === 'custom' && (!customRange.start || !customRange.end)}
                                        className="w-full md:w-auto"
                                        size={'lg'}
                                    >
                                        <FunnelIcon className="mr-2 h-4 w-4" /> Terapkan Filter
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    )}

                    <TabsContent value="income" className="mt-4 space-y-4">
                        <IncomeTab income={income} />
                    </TabsContent>

                    <TabsContent value="expense" className="mt-4 space-y-4">
                        <ExpenseTab
                            expenses={expenses}
                            expenseForm={expenseForm}
                            setExpenseForm={setExpenseForm}
                            submitExpense={submitExpense}
                            isSubmitting={expenseCreate.isPending}
                            onDelete={deleteExpense}
                            onEdit={editExpense}
                            isEditing={expenseEdit.isPending}
                            isDeleting={expenseDelete.isPending}
                            canCreate={canCreate}
                            canEdit={canEdit}
                            canDelete={canDelete}
                        />
                    </TabsContent>

                    <TabsContent value="pending" className="mt-4 space-y-4">
                        <PendingTab
                            pendingTab={pendingTab}
                            setPendingTab={setPendingTab}
                            pendingForm={pendingForm}
                            setPendingForm={setPendingForm}
                            utang={utang}
                            piutang={piutang}
                            onSubmit={submitPending}
                            isSubmitting={pendingCreate.isPending}
                            onDelete={deletePending}
                            onEdit={editPending}
                            isEditing={pendingEdit.isPending}
                            isDeleting={pendingDeleteMut.isPending}
                            canCreate={canCreate}
                            canEdit={canEdit}
                            canDelete={canDelete}
                        />
                    </TabsContent>

                    <TabsContent value="neraca" className="mt-4 space-y-4">
                        <Card>
                            <CardHeader>
                                <CardTitle>Neraca (Uang Masuk & Uang Keluar)</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                                    <div>
                                        <label className="mb-1 block text-sm font-medium">Tanggal Mulai</label>
                                        <input
                                            type="date"
                                            value={exportStart || ''}
                                            onChange={(e) => setExportStart(e.target.value)}
                                            className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus:border-transparent focus:ring-2 focus:ring-ring focus:outline-none"
                                        />
                                    </div>
                                    <div>
                                        <label className="mb-1 block text-sm font-medium">Tanggal Akhir</label>
                                        <input
                                            type="date"
                                            value={exportEnd || ''}
                                            onChange={(e) => setExportEnd(e.target.value)}
                                            className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus:border-transparent focus:ring-2 focus:ring-ring focus:outline-none"
                                        />
                                    </div>
                                    {(user.store?.is_main && stores.length > 1) ? (
                                        <div>
                                            <label className="mb-1 block text-sm font-medium">Filter Toko (opsional)</label>
                                            <Combobox
                                                value={pendingSelectedStore}
                                                onChange={setPendingSelectedStore}
                                                options={storeOptions}
                                                placeholder="Pilih toko"
                                            />
                                        </div>
                                    ) : null}
                                </div>

                                <div className="flex items-center justify-between pt-2">
                                    <div className="text-sm text-muted-foreground">
                                        {neracaData && `${neracaData.rows.length} transaksi ditemukan`}
                                    </div>
                                    <div className="flex gap-2">
                                        <Button onClick={loadNeraca} disabled={!exportStart || !exportEnd || neracaLoading}>
                                            <ExportIcon className="mr-1" /> {neracaLoading ? 'Memuat...' : 'Tampilkan'}
                                        </Button>
                                        <Button onClick={exportNeraca} disabled={!exportStart || !exportEnd} variant="outline">
                                            <FileXlsIcon /> Export Excel
                                        </Button>
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {neracaData && (
                            <Card className="p-6">
                                <div className="mb-6 flex flex-col items-center justify-center text-center space-y-2">
                                    <h2 className="text-2xl font-bold tracking-wider text-foreground border-b-2 border-primary pb-1 px-4">
                                        LAPORAN KAS BULANAN
                                    </h2>
                                    <h3 className="text-md font-semibold text-muted-foreground">
                                        {selectedStoreName} | Periode: {periodText}
                                    </h3>
                                </div>
                                <CardContent className="p-0">
                                    <DataGrid
                                        dataSource={tableRows}
                                        showBorders
                                        showRowLines
                                        showColumnLines
                                        keyExpr="id"
                                        className="w-full"
                                        onRowPrepared={(e) => {
                                            if (e.rowType === 'data' && e.data.is_starting) {
                                                e.rowElement.style.backgroundColor = '#d4edda'; // Light green
                                                e.rowElement.style.color = '#155724'; // Dark green text
                                                e.rowElement.style.fontWeight = 'bold';
                                            }
                                        }}
                                    >
                                        <Column
                                            dataField="waktu"
                                            caption="TANGGAL"
                                            cellRender={({ data }) => {
                                                if (!data.showDate) return '';
                                                return format(new Date(data.waktu), 'dd/MM/yyyy');
                                            }}
                                            width={110}
                                            alignment="center"
                                        />
                                        <Column
                                            dataField="no_bukti"
                                            caption="NO BUKTI"
                                            alignment="center"
                                            width={110}
                                        />
                                        <Column
                                            dataField="deskripsi"
                                            caption="KETERANGAN"
                                            cellRender={({ data }) => (
                                                <div className="flex flex-col">
                                                    <span className={data.is_starting ? 'font-bold' : 'font-medium text-foreground'}>
                                                        {data.deskripsi}
                                                    </span>
                                                    {!data.is_starting && data.keterangan && (
                                                        <span className="text-xs text-muted-foreground font-normal">{data.keterangan}</span>
                                                    )}
                                                </div>
                                            )}
                                        />
                                        <Column
                                            dataField="masuk"
                                            caption="UANG MASUK"
                                            dataType="number"
                                            format="#,##0"
                                            width={160}
                                            alignment="right"
                                            cellRender={({ data }) => {
                                                if (data.is_starting || !data.masuk) return '';
                                                return formatCurrency(data.masuk);
                                            }}
                                        />
                                        <Column
                                            dataField="keluar"
                                            caption="PENGELUARAN TOKO"
                                            dataType="number"
                                            format="#,##0"
                                            width={180}
                                            alignment="right"
                                            cellRender={({ data }) => {
                                                if (data.is_starting || !data.keluar) return '';
                                                return formatCurrency(data.keluar);
                                            }}
                                        />
                                        <Column
                                            dataField="saldo"
                                            caption="SALDO"
                                            dataType="number"
                                            format="#,##0"
                                            width={180}
                                            alignment="right"
                                            cellRender={({ data }) => {
                                                return formatCurrency(data.saldo);
                                            }}
                                        />
                                    </DataGrid>
                                </CardContent>
                            </Card>
                        )}
                    </TabsContent>
                </Tabs>
            </div>
        </AppLayout>
    );
}

// remove inline components (moved to separate files)
