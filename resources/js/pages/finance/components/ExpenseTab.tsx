import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { DataGrid, Column } from 'devextreme-react/data-grid';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle, DialogTrigger, DialogClose } from '@/components/ui/dialog';
import { useMemo, useState } from 'react';
import { PlusIcon, PencilIcon, TrashIcon } from '@phosphor-icons/react';
import { Combobox, ComboOption } from '@/components/ui/combobox';
import { DatePicker } from '@/components/ui/date-picker';
import { useQuery, useQueryClient } from '@tanstack/react-query';

export interface ExpenseRow {
  id?: number;
  description: string;
  total: number;
  notes?: string;
  attachment_path?: string | null;
  store_name?: string;
  description_lookup_id?: number;
  transaction_date?: string;
}

export default function ExpenseTab({ expenses, expenseForm, setExpenseForm, submitExpense, onDelete, onEdit, isSubmitting = false, isEditing = false, isDeleting = false, canCreate = true, canEdit = false, canDelete = true }: {
  expenses: ExpenseRow[];
  expenseForm: ExpenseRow;
  setExpenseForm: (v: ExpenseRow) => void;
  submitExpense: (e: React.FormEvent) => Promise<unknown> | void;
  onDelete: (id: number) => void;
  onEdit: (id: number, formData: FormData) => void;
  isSubmitting?: boolean;
  isEditing?: boolean;
  isDeleting?: boolean;
  canCreate?: boolean;
  canEdit?: boolean;
  canDelete?: boolean;
}) {
  const [open, setOpen] = useState(false);
  const [editOpen, setEditOpen] = useState(false);
  const [editingExpense, setEditingExpense] = useState<ExpenseRow | null>(null);
  const [editForm, setEditForm] = useState<ExpenseRow>({ description: '', total: 0, notes: '', description_lookup_id: undefined });
  const fetchJson = async (input: RequestInfo | URL, init?: RequestInit) => {
    const res = await fetch(input, init);
    if (!res.ok) throw new Error(`Request failed: ${res.status}`);
    const text = await res.text();
    try { return text ? JSON.parse(text) : null; } catch { return null; }
  };
  const { data: lookupItems = [] } = useQuery({
    queryKey: ['finance-lookups', 'expense'],
    queryFn: async () => await fetchJson(route('finance.lookups.index', { type: 'expense' })),
  });
  const options: ComboOption[] = useMemo(() => (lookupItems as { id: number; name: string }[]).map(i => ({ value: String(i.id), label: i.name })), [lookupItems]);

  const queryClient = useQueryClient();
  const getCsrfToken = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '';

  // Create a new expense description in the lookup and return it so the combobox can auto-select it.
  const createLookup = async (name: string) => {
    const created = await fetchJson(route('finance.lookups.store'), {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': getCsrfToken(),
      },
      body: JSON.stringify({ type: 'expense', name }),
    });
    await queryClient.invalidateQueries({ queryKey: ['finance-lookups', 'expense'] });
    if (!created?.id) return;
    return { value: String(created.id), label: created.name as string };
  };

  const handleSubmit = async (e: React.FormEvent) => {
    // Enforce lookup selection
    if (!expenseForm.description_lookup_id) {
      e.preventDefault();
      return;
    }
    await submitExpense(e);
    setOpen(false);
  };

  const handleEditClick = (expense: ExpenseRow) => {
    setEditingExpense(expense);
    setEditForm({
      description: expense.description,
      total: expense.total,
      notes: expense.notes || '',
      description_lookup_id: expense.description_lookup_id,
    });
    setEditOpen(true);
  };

  const handleEditSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editForm.description_lookup_id || !editingExpense?.id) {
      return;
    }

    const formData = new FormData();
    formData.append('description_lookup_id', String(editForm.description_lookup_id));
    formData.append('total', String(editForm.total));
    if (editForm.notes) formData.append('notes', editForm.notes);

    const fileInput = (document.getElementById('edit_expense_attachment') as HTMLInputElement);
    if (fileInput?.files && fileInput.files[0]) {
      formData.append('attachment', fileInput.files[0]);
    }

    onEdit(editingExpense.id, formData);
    setEditOpen(false);
    setEditingExpense(null);
  };
  return (
    <>
      {canCreate && (
        <div className="flex justify-end mb-4">
          <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
              <Button><PlusIcon/> Tambah Pengeluaran</Button>
            </DialogTrigger>
            <DialogContent>
              <DialogHeader>
                <DialogTitle>Tambah Pengeluaran</DialogTitle>
              </DialogHeader>
              <form onSubmit={handleSubmit} className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div className="space-y-2">
                  <Label>Deskripsi</Label>
                  <Combobox
                    value={expenseForm.description_lookup_id ? String(expenseForm.description_lookup_id) : ''}
                    onChange={(v) => setExpenseForm({ ...expenseForm, description_lookup_id: Number(v) })}
                    options={options}
                    placeholder="Pilih deskripsi"
                    onCreate={createLookup}
                    createLabel="Tambah deskripsi baru"
                  />
                </div>
                <div>
                  <Label>Total</Label>
                  <Input type="number" value={expenseForm.total} onChange={(e) => setExpenseForm({ ...expenseForm, total: Number(e.target.value) })} />
                </div>
                <div className="md:col-span-2">
                  <Label>Tanggal Transaksi</Label>
                  <DatePicker value={expenseForm.transaction_date} onChange={(value) => setExpenseForm({ ...expenseForm, transaction_date: value })} />
                </div>
                <div className="md:col-span-2">
                  <Label>Lampiran (opsional)</Label>
                  <Input id="expense_attachment" type="file" />
                </div>
                <div className="md:col-span-2">
                  <Label>Keterangan</Label>
                  <Input value={expenseForm.notes} onChange={(e) => setExpenseForm({ ...expenseForm, notes: e.target.value })} />
                </div>
                <DialogFooter className="md:col-span-2">
                  <DialogClose asChild>
                    <Button type="button" variant="outline">Batal</Button>
                  </DialogClose>
                  <Button type="submit" disabled={isSubmitting}>{isSubmitting ? 'Menyimpan…' : 'Simpan'}</Button>
                </DialogFooter>
              </form>
            </DialogContent>
          </Dialog>
        </div>
      )}

      <Card>
        <CardHeader>
          <CardTitle>Daftar Pengeluaran</CardTitle>
        </CardHeader>
        <CardContent>
          <DataGrid dataSource={expenses} showBorders keyExpr="id">
            <Column dataField="store_name" caption="Toko/Cabang" />
            <Column dataField="description" caption="Deskripsi" />
            <Column dataField="total" caption="Total" dataType="number" format="currency" />
            <Column caption="Lampiran" cellRender={({ data }: { data: ExpenseRow }) => (
              data.attachment_path ? <a className="text-primary underline" href={data.attachment_path} target="_blank" rel="noreferrer">Lihat</a> : null
            )} width={120} />
            <Column dataField="notes" caption="Keterangan" />
            {(canDelete || canEdit) && (
              <Column caption="Aksi" cellRender={({ data }: { data: ExpenseRow & { id: number } }) => (
                <div className="flex gap-2">
                  {canEdit && (
                    <Button
                      variant="outline"
                      size="sm"
                      onClick={() => handleEditClick(data)}
                      disabled={isEditing || isDeleting}
                    >
                      <PencilIcon size={16} />
                    </Button>
                  )}
                  {canDelete && (
                    <Button
                      variant="destructive"
                      size="sm"
                      onClick={() => data.id && onDelete(data.id)}
                      disabled={isEditing || isDeleting}
                    >
                      <TrashIcon size={16} />
                    </Button>
                  )}
                </div>
              )} width={canEdit && canDelete ? 140 : 80} />
            )}
          </DataGrid>
        </CardContent>
      </Card>

      {/* Edit Dialog */}
      <Dialog open={editOpen} onOpenChange={setEditOpen}>
        <DialogContent className="sm:max-w-[600px]">
          <DialogHeader>
            <DialogTitle>Edit Pengeluaran</DialogTitle>
          </DialogHeader>
          <form onSubmit={handleEditSubmit} className="space-y-4">
            <div>
              <Label htmlFor="edit_expense_description_lookup_id">Jenis Pengeluaran</Label>
              <Combobox
                value={editForm.description_lookup_id ? String(editForm.description_lookup_id) : ''}
                onChange={(v: string) => setEditForm(prev => ({ ...prev, description_lookup_id: Number(v) }))}
                options={options}
                placeholder="Pilih jenis pengeluaran"
                onCreate={createLookup}
                createLabel="Tambah deskripsi baru"
              />
            </div>
            <div>
              <Label htmlFor="edit_expense_total">Total (Rp)</Label>
              <Input
                id="edit_expense_total"
                type="number"
                value={editForm.total}
                onChange={(e) => setEditForm(prev => ({ ...prev, total: Number(e.target.value) }))}
                required
              />
            </div>
            <div>
              <Label htmlFor="edit_expense_notes">Keterangan</Label>
              <Input
                id="edit_expense_notes"
                value={editForm.notes}
                onChange={(e) => setEditForm(prev => ({ ...prev, notes: e.target.value }))}
              />
            </div>
            <div>
              <Label htmlFor="edit_expense_attachment">Lampiran</Label>
              <Input id="edit_expense_attachment" type="file" />
            </div>
            <DialogFooter>
              <DialogClose asChild>
                <Button type="button" variant="outline">
                  Batal
                </Button>
              </DialogClose>
              <Button type="submit" disabled={!editForm.description_lookup_id}>
                Simpan
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </>
  );
}
