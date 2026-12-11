import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Combobox, ComboOption } from '@/components/ui/combobox';
import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { format } from 'date-fns';
import { startOfDay, endOfDay, startOfMonth, endOfMonth, subDays } from 'date-fns';
import { DataGrid, Column, Paging, HeaderFilter, Selection } from 'devextreme-react/data-grid';
import { CalendarDotIcon, CalendarDotsIcon, CalendarIcon, FunnelIcon } from '@phosphor-icons/react';

export interface ExpenseRow {
  id?: number;
  description: string;
  total: number;
  notes?: string;
  store_name?: string;
  attachment_path?: string | null;
}

type DateFilter = 'today' | 'week' | 'month' | 'custom';
type Store = { id: number; name: string };
type User = { store?: { is_main?: boolean } };

export default function ExpensesGrid({ rows = [], onDelete, stores = [], user }: { rows?: ExpenseRow[]; onDelete?: (id: number) => void; stores?: Store[]; user?: User }) {
  // Infer defaults from URL
  const urlParams = new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '');
  const startDate = urlParams.get('start_date');
  const endDate = urlParams.get('end_date');
  const storeId = urlParams.get('store_id');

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

  const [dateFilter, setDateFilter] = useState<DateFilter>(determineFilterType());
  const [selectedStore, setSelectedStore] = useState<string>(storeId || 'all');
  const [customRange, setCustomRange] = useState<{ start: string | null; end: string | null }>({ start: startDate, end: endDate });

  const storeOptions: ComboOption[] = useMemo(
    () => [{ value: 'all', label: 'Semua Toko' }, ...stores.map(s => ({ value: String(s.id), label: s.name }))],
    [stores]
  );

  const applyFilters = () => {
    const today = new Date();
    const params: Record<string, string> = {};
    if (dateFilter === 'today') {
      params.start_date = format(startOfDay(today), 'yyyy-MM-dd');
      params.end_date = format(endOfDay(today), 'yyyy-MM-dd');
    } else if (dateFilter === 'week') {
      const weekAgo = subDays(today, 7);
      params.start_date = format(startOfDay(weekAgo), 'yyyy-MM-dd');
      params.end_date = format(endOfDay(today), 'yyyy-MM-dd');
    } else if (dateFilter === 'month') {
      params.start_date = format(startOfMonth(today), 'yyyy-MM-dd');
      params.end_date = format(endOfMonth(today), 'yyyy-MM-dd');
    } else if (dateFilter === 'custom') {
      if (customRange.start && customRange.end) {
        params.start_date = customRange.start;
        params.end_date = customRange.end;
      }
    }
  if (selectedStore && selectedStore !== 'all') params.store_id = selectedStore;
  router.get(route('sales.index'), params, { preserveScroll: true, preserveState: true });
  };
  return (
    <div className="space-y-4">
      {/* Filter Card (mirrors SalesGrid) */}
      <Card>
        <CardHeader>
          <div className="flex items-center gap-2">
            <FunnelIcon className="h-5 w-5 text-primary" />
            <CardTitle className="text-lg">Filter</CardTitle>
          </div>
        </CardHeader>
        <CardContent className="space-y-4">
          <div className='flex flex-col md:flex-row md:items-center md:justify-between gap-4'>
            {(user?.store?.is_main && stores.length > 1) ? (
              <div className="space-y-2 flex-1">
                <label className="text-sm font-medium inline-block">Filter Toko</label>
                <div className="w-full md:w-1/2">
                  <Combobox
                    value={selectedStore}
                    onChange={setSelectedStore}
                    options={storeOptions}
                    placeholder="Pilih toko"
                  />
                </div>
              </div>
            ) : null}
            <div className="space-y-2 flex-1">
              <label className="text-sm font-medium inline-block">Filter Tanggal</label>
              <div className="flex flex-wrap gap-4">
                <Button variant={dateFilter === 'today' ? 'default' : 'outline'} size="sm" onClick={() => setDateFilter('today')} className="flex items-center gap-1">
                  <CalendarIcon className="h-4 w-4" />
                  Hari Ini
                </Button>
                <Button variant={dateFilter === 'week' ? 'default' : 'outline'} size="sm" onClick={() => setDateFilter('week')} className="flex items-center gap-1">
                  <CalendarDotIcon className="h-4 w-4" />
                  7 Hari Terakhir
                </Button>
                <Button variant={dateFilter === 'month' ? 'default' : 'outline'} size="sm" onClick={() => setDateFilter('month')} className="flex items-center gap-1">
                  <CalendarDotsIcon className="h-4 w-4" />
                  Bulan Ini ({Intl.DateTimeFormat('id-ID', { month: 'long' }).format(new Date())})
                </Button>
                <Button variant={dateFilter === 'custom' ? 'default' : 'outline'} size="sm" onClick={() => setDateFilter('custom')} className="flex items-center gap-1">
                  <CalendarIcon className="h-4 w-4" />
                  Kustom
                </Button>
              </div>
            </div>
          </div>

          {dateFilter === 'custom' && (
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

          <div className="border-t pt-4 text-right">
            <Button onClick={applyFilters} disabled={dateFilter === 'custom' && (!customRange.start || !customRange.end)} className="w-full md:w-auto" size={"lg"}>
              <FunnelIcon className="h-4 w-4 mr-2" />
              Terapkan Filter
            </Button>
          </div>
        </CardContent>
      </Card>

      {/* Expenses Data Grid */}
      <Card>
        <CardHeader>
          <CardTitle>Daftar Pengeluaran</CardTitle>
          <CardDescription>Daftar semua pengeluaran</CardDescription>
        </CardHeader>
        <CardContent>
          <DataGrid dataSource={rows} showBorders rowAlternationEnabled hoverStateEnabled keyExpr="id">
            <Selection mode="single" />
            <HeaderFilter visible />
            <Paging defaultPageSize={10} />
            <Column dataField="store_name" caption="Toko/Cabang" />
            <Column dataField="description" caption="Deskripsi" />
            <Column dataField="total" caption="Total" dataType="number" format="currency" alignment="right" />
            <Column caption="Lampiran" width={120} cellRender={({ data }: { data: ExpenseRow }) => (
              data.attachment_path ? <a className="text-primary underline" href={data.attachment_path} target="_blank" rel="noreferrer">Lihat</a> : null
            )} />
            <Column dataField="notes" caption="Keterangan" />
            {onDelete && (
              <Column caption="Aksi" width={120} cellRender={({ data }: { data: ExpenseRow & { id?: number } }) => (
                data.id ? <Button variant="destructive" onClick={() => onDelete?.(data.id!)}>Hapus</Button> : null
              )} />
            )}
          </DataGrid>
        </CardContent>
      </Card>
    </div>
  );
}
