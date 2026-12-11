import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DataGrid, Column } from 'devextreme-react/data-grid';
import { Switch } from '@/components/ui/switch';
import { useState } from 'react';
import { router } from '@inertiajs/react';

export interface IncomeRow {
  id: number;
  invoice_number: string;
  amount: number;
  method: string;
  notes?: string;
  created_at: string;
  store_name?: string;
  is_stored?: boolean | number;
}

export default function IncomeTab({ income }: { income: IncomeRow[] }) {
  const [togglingId, setTogglingId] = useState<number | null>(null);

  const handleToggle = async (id: number) => {
    setTogglingId(id);
    try {
      const response = await fetch(route('finance.payments.toggle-stored', { id }), {
        method: 'PUT',
        headers: {
          'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '',
          'Accept': 'application/json',
          'Content-Type': 'application/json'
        }
      });
      if (response.ok) {
        router.reload({ only: ['income'] });
      } else {
        const err = await response.json();
        alert(err.message || 'Gagal mengubah status penyimpanan');
      }
    } catch (e) {
      console.error(e);
      alert('Terjadi kesalahan saat mengubah status penyimpanan');
    } finally {
      setTogglingId(null);
    }
  };

  return (
    <Card>
      <CardHeader>
        <CardTitle>Daftar Uang Masuk</CardTitle>
      </CardHeader>
      <CardContent>
        <DataGrid dataSource={income} showBorders keyExpr="id">
          <Column dataField="store_name" caption="Toko/Cabang" />
          <Column dataField="amount" caption="Nominal" dataType="number" format="currency" />
          <Column dataField="method" caption="Metode" />
          <Column
            caption="Telah disetorkan?"
            cellRender={({ data }: { data: IncomeRow }) => {
              const isCash = (data.method || '').toLowerCase().includes('tunai') || (data.method || '').toLowerCase() === 'cash';
              const isStored = !!data.is_stored;

              return (
                <div className="flex items-center gap-2">
                  <Switch
                    checked={isStored}
                    disabled={!isCash || togglingId === data.id}
                    onCheckedChange={() => handleToggle(data.id)}
                  />
                  <span className={`text-xs font-medium ${isStored ? 'text-green-600' : 'text-amber-600'}`}>
                    {isStored ? 'Sudah' : 'Belum'}
                  </span>
                </div>
              );
            }}
          />
          <Column dataField="notes" caption="Ket" />
          <Column dataField="created_at" caption="Tanggal" dataType="datetime" />
        </DataGrid>
      </CardContent>
    </Card>
  );
}
