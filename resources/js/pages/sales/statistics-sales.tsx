import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { DatePicker } from '@/components/ui/date-picker';
import { Head, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import {
    CalendarIcon,
    CalendarDotIcon,
    CalendarDotsIcon,
    FunnelIcon,
    MoneyIcon,
    PackageIcon,
    ReceiptIcon,
    ChartLineUpIcon,
    StorefrontIcon,
    ChartBarIcon,
} from '@phosphor-icons/react';
import { useMemo, useState } from 'react';
import { format, startOfDay, endOfDay, subDays, startOfMonth, endOfMonth } from 'date-fns';
import { id as idLocale } from 'date-fns/locale';
import {
    Area,
    AreaChart,
    Bar,
    BarChart,
    CartesianGrid,
    ReferenceLine,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Penjualan', href: '#' },
    { title: 'Statistik Penjualan', href: '/sales/statistics' },
];

interface DailyStat {
    date: string;
    total_qty: number;
    total_amount: number;
    invoice_count: number;
}

interface Store {
    id: number;
    name: string;
}

interface User {
    id: number;
    name: string;
    store?: { id: number; is_main: boolean };
}

type DateFilter = 'today' | 'week' | 'month' | 'custom';
type ChartType = 'amount' | 'quantity';

// Theme every mark off the design-system CSS variables so the chart is correct in
// both light and dark mode (no hard-coded hex). Single series → single brand hue.
const AXIS_COLOR = 'var(--muted-foreground)';
const GRID_COLOR = 'var(--border)';
const SERIES_COLOR = 'var(--primary)';

const formatCurrency = (value: number) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(value || 0);

const formatNumber = (value: number) => new Intl.NumberFormat('id-ID').format(value || 0);

// Compact Rupiah for axis ticks (Rb / Jt / M / T).
const humanizeRupiah = (value: number) => {
    if (value == null || isNaN(value)) return '-';
    const fmt = (num: number, unit: string) => {
        const rounded = num.toFixed(1);
        return `${rounded.endsWith('.0') ? rounded.slice(0, -2) : rounded}${unit}`;
    };
    if (value >= 1_000_000_000_000) return 'Rp' + fmt(value / 1_000_000_000_000, 'T');
    if (value >= 1_000_000_000) return 'Rp' + fmt(value / 1_000_000_000, 'M');
    if (value >= 1_000_000) return 'Rp' + fmt(value / 1_000_000, 'Jt');
    if (value >= 1_000) return 'Rp' + fmt(value / 1_000, 'Rb');
    return 'Rp' + value;
};

function StatTile({
    label,
    value,
    sub,
    icon,
    highlight = false,
}: {
    label: string;
    value: string;
    sub?: string;
    icon: React.ReactNode;
    highlight?: boolean;
}) {
    return (
        <Card className="gap-0 py-0">
            <CardContent className="flex items-start justify-between gap-3 p-5">
                <div className="min-w-0 space-y-1">
                    <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{label}</p>
                    <p className={`truncate text-2xl font-bold ${highlight ? 'text-primary' : 'text-foreground'}`}>{value}</p>
                    {sub && <p className="truncate text-xs text-muted-foreground">{sub}</p>}
                </div>
                <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary">{icon}</div>
            </CardContent>
        </Card>
    );
}

function ChartTooltip({
    active,
    payload,
    valueFormatter,
    seriesLabel,
}: {
    active?: boolean;
    payload?: Array<{ value: number; payload: { fullDate: string } }>;
    valueFormatter: (v: number) => string;
    seriesLabel: string;
}) {
    if (!active || !payload?.length) return null;
    const point = payload[0];
    return (
        <div className="rounded-lg border bg-card px-3 py-2 shadow-md">
            <div className="mb-1 text-xs text-muted-foreground">{point.payload.fullDate}</div>
            <div className="flex items-center gap-2">
                <span className="size-2 rounded-full" style={{ background: SERIES_COLOR }} />
                <span className="text-sm font-semibold text-foreground">{valueFormatter(point.value)}</span>
                <span className="text-xs text-muted-foreground">{seriesLabel}</span>
            </div>
        </div>
    );
}

export default function SalesStatistics({
    dailyStats,
    stores = [],
    user,
}: {
    dailyStats: DailyStat[];
    stores?: Store[];
    user: User;
}) {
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

    const [chartType, setChartType] = useState<ChartType>('amount');
    const [pendingDateFilter, setPendingDateFilter] = useState<DateFilter>(determineFilterType());
    const [pendingSelectedStore, setPendingSelectedStore] = useState<string>(storeId || 'all');
    const [customRange, setCustomRange] = useState<{ start: string | null; end: string | null }>({
        start: startDate,
        end: endDate,
    });

    const applyFilters = () => {
        router.get('/sales/statistics', {
            filter: pendingDateFilter,
            store_id: pendingSelectedStore === 'all' ? undefined : pendingSelectedStore,
            start_date: pendingDateFilter === 'custom' ? customRange.start : undefined,
            end_date: pendingDateFilter === 'custom' ? customRange.end : undefined,
        });
    };

    const chartData = useMemo(
        () =>
            dailyStats.map((stat) => {
                const d = new Date(stat.date);
                return {
                    date: format(d, 'dd/MM'),
                    fullDate: format(d, 'EEEE, dd MMM yyyy', { locale: idLocale }),
                    amount: Number(stat.total_amount ?? 0),
                    quantity: Number(stat.total_qty ?? 0),
                    invoices: Number(stat.invoice_count ?? 0),
                };
            }),
        [dailyStats],
    );

    const totals = useMemo(() => {
        const totalAmount = dailyStats.reduce((s, x) => s + Number(x.total_amount ?? 0), 0);
        const totalQty = dailyStats.reduce((s, x) => s + Number(x.total_qty ?? 0), 0);
        const totalInvoices = dailyStats.reduce((s, x) => s + Number(x.invoice_count ?? 0), 0);
        const activeDays = dailyStats.length || 1;
        return {
            totalAmount,
            totalQty,
            totalInvoices,
            activeDays: dailyStats.length,
            avgPerDay: totalAmount / activeDays,
            avgQtyPerDay: totalQty / activeDays,
            avgInvoicePerDay: totalInvoices / activeDays,
            avgOrderValue: totalInvoices ? totalAmount / totalInvoices : 0,
        };
    }, [dailyStats]);

    const isAmount = chartType === 'amount';
    const metricAvg = isAmount ? totals.avgPerDay : totals.avgQtyPerDay;
    const valueFormatter = isAmount ? formatCurrency : (v: number) => `${formatNumber(v)} unit`;
    const axisFormatter = isAmount ? humanizeRupiah : formatNumber;
    const seriesLabel = isAmount ? 'Penjualan' : 'Terjual';
    const hasData = chartData.length > 0;

    // Human-readable description of the active range/store for the header.
    const rangeLabel = (() => {
        const map: Record<DateFilter, string> = {
            today: 'Hari ini',
            week: '7 hari terakhir',
            month: 'Bulan ini',
            custom: 'Rentang kustom',
        };
        return map[determineFilterType()];
    })();
    const storeLabel =
        pendingSelectedStore === 'all'
            ? 'Semua toko'
            : stores.find((s) => String(s.id) === pendingSelectedStore)?.name ?? 'Toko';

    const showStoreFilter = Boolean(user.store?.is_main && stores.length > 1);

    const datePresets: { key: DateFilter; label: string; icon: React.ReactNode }[] = [
        { key: 'today', label: 'Hari Ini', icon: <CalendarIcon className="h-4 w-4" /> },
        { key: 'week', label: '7 Hari', icon: <CalendarDotIcon className="h-4 w-4" /> },
        { key: 'month', label: 'Bulan Ini', icon: <CalendarDotsIcon className="h-4 w-4" /> },
        { key: 'custom', label: 'Kustom', icon: <FunnelIcon className="h-4 w-4" /> },
    ];

    return (
        <>
            <Head title="Statistik" />
            <div className="mx-auto flex h-full w-full flex-1 flex-col gap-6 p-12">
                {/* Header */}
                <div className="flex flex-col gap-1">
                    <h1 className="text-2xl font-bold tracking-tight">Statistik Penjualan</h1>
                    <p className="text-sm text-muted-foreground">
                        {rangeLabel} · {storeLabel}
                    </p>
                </div>

                {/* KPI tiles */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatTile
                        label="Total Penjualan"
                        value={formatCurrency(totals.totalAmount)}
                        sub={`${formatCurrency(totals.avgPerDay)} / hari`}
                        icon={<MoneyIcon className="h-5 w-5" weight="fill" />}
                        highlight
                    />
                    <StatTile
                        label="Jumlah Terjual"
                        value={`${formatNumber(totals.totalQty)} unit`}
                        sub={`${formatNumber(Math.round(totals.avgQtyPerDay))} unit / hari`}
                        icon={<PackageIcon className="h-5 w-5" weight="fill" />}
                    />
                    <StatTile
                        label="Jumlah Invoice"
                        value={formatNumber(totals.totalInvoices)}
                        sub={`${totals.activeDays} hari ada transaksi`}
                        icon={<ReceiptIcon className="h-5 w-5" weight="fill" />}
                    />
                    <StatTile
                        label="Rata-rata / Invoice"
                        value={formatCurrency(totals.avgOrderValue)}
                        sub="Nilai rata-rata transaksi"
                        icon={<ChartLineUpIcon className="h-5 w-5" weight="fill" />}
                    />
                </div>

                {/* Filters */}
                <Card>
                    <CardContent className="flex flex-col gap-4 p-5 lg:flex-row lg:flex-wrap lg:items-end">
                        {showStoreFilter && (
                            <div className="space-y-1.5 lg:w-64">
                                <label className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                    <StorefrontIcon className="h-3.5 w-3.5" /> Toko
                                </label>
                                <Combobox
                                    value={pendingSelectedStore}
                                    onChange={setPendingSelectedStore}
                                    options={[{ value: 'all', label: 'Semua Toko' }, ...stores.map((s) => ({ value: s.id.toString(), label: s.name }))]}
                                    placeholder="Pilih toko"
                                />
                            </div>
                        )}

                        <div className="space-y-1.5">
                            <label className="text-xs font-medium text-muted-foreground">Rentang Tanggal</label>
                            <div className="flex flex-wrap gap-2">
                                {datePresets.map((p) => (
                                    <Button
                                        key={p.key}
                                        variant={pendingDateFilter === p.key ? 'default' : 'outline'}
                                        size="sm"
                                        onClick={() => setPendingDateFilter(p.key)}
                                        className="gap-1.5"
                                    >
                                        {p.icon}
                                        {p.label}
                                    </Button>
                                ))}
                            </div>
                        </div>

                        {pendingDateFilter === 'custom' && (
                            <div className="flex flex-wrap items-end gap-3">
                                <div className="space-y-1.5">
                                    <label className="text-xs font-medium text-muted-foreground">Mulai</label>
                                    <div className="w-44">
                                        <DatePicker value={customRange.start ?? undefined} onChange={(v) => setCustomRange((r) => ({ ...r, start: v }))} />
                                    </div>
                                </div>
                                <div className="space-y-1.5">
                                    <label className="text-xs font-medium text-muted-foreground">Akhir</label>
                                    <div className="w-44">
                                        <DatePicker value={customRange.end ?? undefined} onChange={(v) => setCustomRange((r) => ({ ...r, end: v }))} />
                                    </div>
                                </div>
                            </div>
                        )}

                        <div className="lg:ml-auto">
                            <Button
                                onClick={applyFilters}
                                disabled={pendingDateFilter === 'custom' && (!customRange.start || !customRange.end)}
                                className="w-full gap-2 lg:w-auto"
                            >
                                <FunnelIcon className="h-4 w-4" />
                                Terapkan
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                {/* Main chart */}
                <Card className="flex-1">
                    <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="space-y-1">
                            <CardTitle>{isAmount ? 'Nilai Penjualan' : 'Jumlah Terjual'}</CardTitle>
                            <p className="text-xs text-muted-foreground">
                                Rata-rata {isAmount ? formatCurrency(metricAvg) : `${formatNumber(Math.round(metricAvg))} unit`} / hari
                            </p>
                        </div>
                        {/* Metric toggle */}
                        <div className="inline-flex rounded-lg border bg-muted/40 p-1">
                            <button
                                onClick={() => setChartType('amount')}
                                className={`flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors ${
                                    isAmount ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'
                                }`}
                            >
                                <MoneyIcon className="h-4 w-4" />
                                Nilai
                            </button>
                            <button
                                onClick={() => setChartType('quantity')}
                                className={`flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-medium transition-colors ${
                                    !isAmount ? 'bg-background text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'
                                }`}
                            >
                                <PackageIcon className="h-4 w-4" />
                                Jumlah
                            </button>
                        </div>
                    </CardHeader>
                    <CardContent>
                        {!hasData ? (
                            <div className="flex h-[360px] flex-col items-center justify-center gap-3 text-center">
                                <div className="flex size-14 items-center justify-center rounded-full bg-muted text-muted-foreground">
                                    <ChartBarIcon className="h-7 w-7" />
                                </div>
                                <div>
                                    <p className="font-medium text-foreground">Belum ada data</p>
                                    <p className="text-sm text-muted-foreground">Tidak ada penjualan pada rentang yang dipilih.</p>
                                </div>
                            </div>
                        ) : (
                            <ResponsiveContainer width="100%" height={380}>
                                {isAmount ? (
                                    <AreaChart data={chartData} margin={{ top: 8, right: 12, bottom: 0, left: 8 }}>
                                        <defs>
                                            <linearGradient id="fillAmount" x1="0" y1="0" x2="0" y2="1">
                                                <stop offset="0%" stopColor={SERIES_COLOR} stopOpacity={0.28} />
                                                <stop offset="100%" stopColor={SERIES_COLOR} stopOpacity={0.02} />
                                            </linearGradient>
                                        </defs>
                                        <CartesianGrid vertical={false} stroke={GRID_COLOR} strokeDasharray="3 3" />
                                        <XAxis
                                            dataKey="date"
                                            tick={{ fill: AXIS_COLOR, fontSize: 12 }}
                                            tickLine={false}
                                            axisLine={{ stroke: GRID_COLOR }}
                                            minTickGap={24}
                                            tickMargin={8}
                                        />
                                        <YAxis
                                            tick={{ fill: AXIS_COLOR, fontSize: 12 }}
                                            tickLine={false}
                                            axisLine={false}
                                            width={64}
                                            tickFormatter={axisFormatter}
                                        />
                                        <Tooltip
                                            cursor={{ stroke: GRID_COLOR, strokeWidth: 1 }}
                                            content={<ChartTooltip valueFormatter={valueFormatter} seriesLabel={seriesLabel} />}
                                        />
                                        <ReferenceLine y={metricAvg} stroke={AXIS_COLOR} strokeDasharray="4 4" strokeOpacity={0.6} />
                                        <Area
                                            type="monotone"
                                            dataKey="amount"
                                            stroke={SERIES_COLOR}
                                            strokeWidth={2}
                                            fill="url(#fillAmount)"
                                            dot={false}
                                            activeDot={{ r: 4, strokeWidth: 2, stroke: 'var(--card)' }}
                                        />
                                    </AreaChart>
                                ) : (
                                    <BarChart data={chartData} margin={{ top: 8, right: 12, bottom: 0, left: 8 }} barCategoryGap="20%">
                                        <CartesianGrid vertical={false} stroke={GRID_COLOR} strokeDasharray="3 3" />
                                        <XAxis
                                            dataKey="date"
                                            tick={{ fill: AXIS_COLOR, fontSize: 12 }}
                                            tickLine={false}
                                            axisLine={{ stroke: GRID_COLOR }}
                                            minTickGap={24}
                                            tickMargin={8}
                                        />
                                        <YAxis
                                            tick={{ fill: AXIS_COLOR, fontSize: 12 }}
                                            tickLine={false}
                                            axisLine={false}
                                            width={48}
                                            tickFormatter={axisFormatter}
                                            allowDecimals={false}
                                        />
                                        <Tooltip
                                            cursor={{ fill: GRID_COLOR, fillOpacity: 0.25 }}
                                            content={<ChartTooltip valueFormatter={valueFormatter} seriesLabel={seriesLabel} />}
                                        />
                                        <ReferenceLine y={metricAvg} stroke={AXIS_COLOR} strokeDasharray="4 4" strokeOpacity={0.6} />
                                        <Bar dataKey="quantity" fill={SERIES_COLOR} radius={[4, 4, 0, 0]} maxBarSize={48} />
                                    </BarChart>
                                )}
                            </ResponsiveContainer>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

SalesStatistics.layout = (page: React.ReactNode) => <AppLayout children={page} breadcrumbs={breadcrumbs} />;
