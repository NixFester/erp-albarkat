import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Tabs, TabsContent } from '@/components/ui/tabs';
import { DataGrid, Column } from 'devextreme-react/data-grid';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle, DialogTrigger, DialogClose } from '@/components/ui/dialog';
import { PlusIcon, ExportIcon, PencilIcon, TrashIcon } from '@phosphor-icons/react';
import { useMemo, useState } from 'react';
import { Combobox, ComboOption } from '@/components/ui/combobox';
import { DatePicker } from '@/components/ui/date-picker';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { format, startOfMonth, endOfMonth } from 'date-fns';
import { Link } from '@inertiajs/react';
import * as XLSX from 'xlsx';

export interface PendingRow {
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

export default function PendingTab({ pendingTab, setPendingTab, pendingForm, setPendingForm, utang, piutang, onDelete, onEdit, onSubmit, isSubmitting = false, isEditing = false, isDeleting = false, canCreate = true, canEdit = false, canDelete = true }: {
    pendingTab: 'utang' | 'piutang';
    setPendingTab: (v: 'utang' | 'piutang') => void;
    pendingForm: PendingRow;
    setPendingForm: (v: PendingRow) => void;
    utang: PendingRow[];
    piutang: PendingRow[];
    onDelete: (id: number) => void;
    onEdit: (id: number, formData: FormData) => void;
    onSubmit: (e: React.FormEvent) => Promise<unknown> | void;
    isSubmitting?: boolean;
    isEditing?: boolean;
    isDeleting?: boolean;
    canCreate?: boolean;
    canEdit?: boolean;
    canDelete?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [selectedType, setSelectedType] = useState<'utang' | 'piutang' | null>(null);
    const [lookupId, setLookupId] = useState<string>('');
    const [editOpen, setEditOpen] = useState(false);
    const [editingPending, setEditingPending] = useState<PendingRow | null>(null);
    const [editForm, setEditForm] = useState<PendingRow>({
        type: 'utang',
        description: '',
        amount: 0,
        notes: '',
        description_lookup_id: undefined
    });

    const fetchJson = async (input: RequestInfo | URL, init?: RequestInit) => {
        const res = await fetch(input, init);
        if (!res.ok) throw new Error(`Request failed: ${res.status}`);
        const text = await res.text();
        try { return text ? JSON.parse(text) : null; } catch { return null; }
    };
    const { data: utangLookups = [] } = useQuery({ queryKey: ['finance-lookups', 'utang'], queryFn: async () => await fetchJson(route('finance.lookups.index', { type: 'utang' })) });
    const { data: piutangLookups = [] } = useQuery({ queryKey: ['finance-lookups', 'piutang'], queryFn: async () => await fetchJson(route('finance.lookups.index', { type: 'piutang' })) });
    const utangOptions: ComboOption[] = useMemo(() => (utangLookups as { id: number; name: string }[]).map(i => ({ value: String(i.id), label: i.name })), [utangLookups]);
    const piutangOptions: ComboOption[] = useMemo(() => (piutangLookups as { id: number; name: string }[]).map(i => ({ value: String(i.id), label: i.name })), [piutangLookups]);

    const queryClient = useQueryClient();
    const getCsrfToken = () => (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '';

    // Create a new utang/piutang description in the lookup and return it so the combobox can auto-select it.
    const createLookup = (type: 'utang' | 'piutang') => async (name: string) => {
        const created = await fetchJson(route('finance.lookups.store'), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
            },
            body: JSON.stringify({ type, name }),
        });
        await queryClient.invalidateQueries({ queryKey: ['finance-lookups', type] });
        if (!created?.id) return;
        return { value: String(created.id), label: created.name as string };
    };

    const startAddType = (type: 'utang' | 'piutang') => {
        setSelectedType(type);
        setPendingTab(type);
    };

    const handleSubmit = async (e: React.FormEvent) => {
        // Require lookup selection; no manual description allowed
        if (!lookupId) { e.preventDefault(); return; }
        await onSubmit(e);
        setOpen(false);
        setSelectedType(null);
        setLookupId('');
    };

    const handleEditClick = (pending: PendingRow) => {
        setEditingPending(pending);
        // Determine type based on current tab since controller doesn't send type field
        const type = pendingTab; // Use current tab to determine type

        // Handle cases where description_lookup_id might be null/undefined (e.g., invoice-derived utang)
        const lookupId = pending.description_lookup_id || undefined;

        setEditForm({
            type: type,
            description: pending.description,
            amount: pending.amount,
            notes: pending.notes || '',
            description_lookup_id: lookupId,
        });
        setEditOpen(true);
    };

    const handleEditSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!editForm.description_lookup_id || !editingPending?.id) {
            return;
        }

        const formData = new FormData();
        formData.append('description_lookup_id', String(editForm.description_lookup_id));
        formData.append('amount', String(editForm.amount));
        if (editForm.notes) formData.append('notes', editForm.notes);

        const fileInput = (document.getElementById('edit_pending_attachment') as HTMLInputElement);
        if (fileInput?.files && fileInput.files[0]) {
            formData.append('attachment', fileInput.files[0]);
        }

        onEdit(editingPending.id, formData);
        setEditOpen(false);
        setEditingPending(null);
    };

    const exportPending = async () => {
        // Use current URL filters if available; otherwise default to current month
        const params = new URLSearchParams(window.location.search);
        let start = params.get('start_date');
        let end = params.get('end_date');
        const storeId = params.get('store_id');
        if (!start || !end) {
            const now = new Date();
            start = format(startOfMonth(now), 'yyyy-MM-dd');
            end = format(endOfMonth(now), 'yyyy-MM-dd');
        }
        const qp = new URLSearchParams({ start_date: start, end_date: end });
        if (storeId && storeId !== 'all') qp.set('store_id', storeId);
        const url = route('finance.export.pending') + '?' + qp.toString();
        const res = await fetch(url, { headers: { Accept: 'text/csv' } });
        if (!res.ok) return;
        const csvText = await res.text();
        const csvWb = XLSX.read(csvText, { type: 'string', raw: true });
        const csvWs = csvWb.Sheets[csvWb.SheetNames[0]];
        const aoa = XLSX.utils.sheet_to_json<string[] | number[]>(csvWs, { header: 1, raw: true }) as (string | number)[][];
        if (!aoa.length) return;
        const header = aoa[0] as string[];
        const rows = aoa.slice(1);
        // Keep Waktu as text
        rows.forEach((r: (string | number)[]) => { if (r && r.length) r[0] = r[0] != null ? String(r[0]) : ''; });
        // Cast Utang/Piutang to numbers
        rows.forEach((r: (string | number)[]) => {
            if (!r) return;
            const v3 = r[3];
            const v4 = r[4];
            r[3] = v3 !== '' && v3 != null ? Number(v3 as string | number) : 0;
            r[4] = v4 !== '' && v4 != null ? Number(v4 as string | number) : 0;
        });
        // Build merged header: Total over Utang/Piutang
        const topHeader = [header[0] || 'Waktu', header[1] || 'Deskripsi', header[2] || 'Keterangan', 'Total', ''];
        const subHeader = [header[0] || 'Waktu', header[1] || 'Deskripsi', header[2] || 'Keterangan', 'Utang', 'Piutang'];
        const newAoa = [topHeader, subHeader, ...rows];
        const outWs = XLSX.utils.aoa_to_sheet(newAoa);
        outWs['!merges'] = [
            { s: { r: 0, c: 0 }, e: { r: 1, c: 0 } },
            { s: { r: 0, c: 1 }, e: { r: 1, c: 1 } },
            { s: { r: 0, c: 2 }, e: { r: 1, c: 2 } },
            { s: { r: 0, c: 3 }, e: { r: 0, c: 4 } },
        ];
        const outWb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(outWb, outWs, 'Pending');
        XLSX.writeFile(outWb, `pending_${start}_to_${end}.xlsx`);
    };
    return (
        <Tabs value={pendingTab} onValueChange={(v) => setPendingTab(v as 'utang' | 'piutang')}>
            <div className="mb-6 flex items-center justify-center gap-3">
                <div className="relative grid grid-cols-2 items-center rounded-full bg-muted p-1 shadow-sm border">
                    <div
                        className={`absolute inset-y-1 bg-primary rounded-full transition-all duration-200 ease-in-out ${pendingTab === 'piutang' ? 'left-1/2 right-1' : 'left-1 right-1/2'}`}
                    />
                    <button
                        type="button"
                        onClick={() => setPendingTab('utang')}
                        className={`relative z-10 flex items-center justify-center gap-2 px-6 py-3 text-sm font-medium rounded-full transition-colors duration-200 ${pendingTab === 'utang'
                            ? 'text-primary-foreground'
                            : 'text-muted-foreground hover:text-foreground'
                            }`}
                    >
                        Utang
                    </button>
                    <button
                        type="button"
                        onClick={() => setPendingTab('piutang')}
                        className={`relative z-10 flex items-center justify-center gap-2 px-6 py-3 text-sm font-medium rounded-full transition-colors duration-200 ${pendingTab === 'piutang'
                            ? 'text-primary-foreground'
                            : 'text-muted-foreground hover:text-foreground'
                            }`}
                    >
                        Piutang
                    </button>
                </div>

                {canCreate && (
                    <Dialog open={open} onOpenChange={(o) => { setOpen(o); if (!o) setSelectedType(null); }}>
                        <DialogTrigger asChild>
                            <Button size={"lg"} className="h-12 w-12 p-0 rounded-full" title="Tambah">
                                <PlusIcon className="h-5 w-5" weight='bold' />
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogHeader>
                                <DialogTitle>{selectedType ? (selectedType === 'utang' ? 'Tambah Utang' : 'Tambah Piutang') : 'Pilih Jenis'}</DialogTitle>
                            </DialogHeader>
                            {!selectedType ? (
                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <Button className='py-12 font-semibold text-xl transition-all' size={"lg"} variant="outline" onClick={() => startAddType('utang')}>Utang</Button>
                                    <Button className='py-12 font-semibold text-xl transition-all' size={"lg"} variant="outline" onClick={() => startAddType('piutang')}>Piutang</Button>
                                </div>
                            ) : (
                                <form onSubmit={handleSubmit} className="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <div className="space-y-2">
                                        <Label>Deskripsi</Label>
                                        {selectedType === 'utang' ? (
                                            <Combobox
                                                value={lookupId}
                                                onChange={(v) => { setLookupId(v); setPendingForm({ ...pendingForm, description_lookup_id: Number(v), type: selectedType }); }}
                                                options={utangOptions}
                                                placeholder="Pilih deskripsi utang"
                                                onCreate={createLookup('utang')}
                                                createLabel="Tambah deskripsi baru"
                                            />
                                        ) : (
                                            <Combobox
                                                value={lookupId}
                                                onChange={(v) => { setLookupId(v); setPendingForm({ ...pendingForm, description_lookup_id: Number(v), type: selectedType }); }}
                                                options={piutangOptions}
                                                placeholder="Pilih deskripsi piutang"
                                                onCreate={createLookup('piutang')}
                                                createLabel="Tambah deskripsi baru"
                                            />
                                        )}
                                        {/* Manual input removed: enforce lookup selection */}
                                    </div>
                                    <div>
                                        <Label>Nominal</Label>
                                        <Input type="number" value={pendingForm.amount} onChange={(e) => setPendingForm({ ...pendingForm, amount: Number(e.target.value), type: selectedType })} />
                                    </div>
                                    <div className="md:col-span-2">
                                        <Label>Tanggal Transaksi</Label>
                                        <DatePicker value={pendingForm.transaction_date} onChange={(value) => setPendingForm({ ...pendingForm, transaction_date: value, type: selectedType })} />
                                    </div>
                                    <div className="md:col-span-2">
                                        <Label>Lampiran (opsional)</Label>
                                        <Input id="pending_attachment" type="file" />
                                    </div>
                                    <div className="md:col-span-2">
                                        <Label>Keterangan</Label>
                                        <Input value={pendingForm.notes} onChange={(e) => setPendingForm({ ...pendingForm, notes: e.target.value, type: selectedType })} />
                                    </div>
                                    <DialogFooter className="md:col-span-2">
                                        <DialogClose asChild>
                                            <Button type="button" variant="outline">Batal</Button>
                                        </DialogClose>
                                        <Button type="submit" disabled={isSubmitting}>{isSubmitting ? 'Menyimpan…' : 'Simpan'}</Button>
                                    </DialogFooter>
                                </form>
                            )}
                        </DialogContent>
                    </Dialog>
                )}

                <Button size={"lg"} variant="outline" className="h-12 rounded-full flex items-center gap-2" title="Export Pending XLSX" onClick={exportPending}>
                    <ExportIcon className="h-5 w-5" />
                </Button>
            </div>

            <TabsContent value="utang" className="space-y-4 mt-4">
                <Card>
                    <CardHeader><CardTitle>Daftar Utang</CardTitle></CardHeader>
                    <CardContent>
                        <DataGrid dataSource={utang} showBorders keyExpr="id">
                            <Column dataField="store_name" caption="Toko/Cabang" />
                            <Column
                                dataField="description"
                                caption="Deskripsi"
                                cellRender={({ data }: { data: PendingRow }) => {
                                    if (data.invoice_id) {
                                        return (
                                            <Link
                                                href={route('sales.show', data.invoice_id)}
                                                className="underline"
                                            >
                                                {data.description}
                                            </Link>
                                        );
                                    }
                                    return data.description;
                                }}
                            />
                            <Column dataField="amount" caption="Nominal" dataType="number" format="currency" />
                            <Column
                                caption="Lampiran"
                                cellRender={({ data }: { data: PendingRow }) => {
                                    const url = data?.attachment_path || null;
                                    return url ? <a className="text-primary underline" href={url} target="_blank" rel="noreferrer">Lihat</a> : null;
                                }}
                                width={120}
                            />
                            <Column dataField="notes" caption="Keterangan" />
                            {(canDelete || canEdit) && (
                                <Column
                                    caption="Aksi"
                                    cellRender={({ data }: { data: PendingRow & { id: number } }) => (
                                        data.id && data.id > 0 ? (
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
                                        ) : null
                                    )}
                                    width={canEdit && canDelete ? 140 : 80}
                                />
                            )}
                        </DataGrid>
                    </CardContent>
                </Card>
            </TabsContent>

            <TabsContent value="piutang" className="space-y-4 mt-4">
                <Card>
                    <CardHeader><CardTitle>Daftar Piutang</CardTitle></CardHeader>
                    <CardContent>
                        <DataGrid dataSource={piutang} showBorders keyExpr="id">
                            <Column dataField="store_name" caption="Toko/Cabang" />
                            <Column
                                dataField="description"
                                caption="Invoice / Deskripsi"
                                cellRender={({ data }: { data: PendingRow }) => {
                                    if (data.invoice_id) {
                                        return (
                                            <Link
                                                href={route('sales.show', data.invoice_id)}
                                                className="underline"
                                            >
                                                {data.description}
                                            </Link>
                                        );
                                    }
                                    return data.description;
                                }}
                            />
                            <Column dataField="amount" caption="Nominal / Sisa" dataType="number" format="currency" />
                            <Column
                                caption="Lampiran"
                                cellRender={({ data }: { data: PendingRow }) => {
                                    const url = data?.attachment_path || null;
                                    return url ? <a className="text-primary underline" href={url} target="_blank" rel="noreferrer">Lihat</a> : null;
                                }}
                                width={120}
                            />
                            <Column dataField="notes" caption="Keterangan" />
                            {(canDelete || canEdit) && (
                                <Column
                                    caption="Aksi"
                                    cellRender={({ data }: { data: PendingRow & { id: number } }) => (
                                        data.id && data.id > 0 ? (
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
                                        ) : null
                                    )}
                                    width={canEdit && canDelete ? 140 : 80}
                                />
                            )}
                        </DataGrid>
                    </CardContent>
                </Card>
            </TabsContent>

            {/* Edit Dialog */}
            <Dialog open={editOpen} onOpenChange={setEditOpen}>
                <DialogContent className="sm:max-w-[600px]">
                    <DialogHeader>
                        <DialogTitle>
                            {editForm.type === 'utang' ? 'Edit Utang' : 'Edit Piutang'}
                        </DialogTitle>
                    </DialogHeader>
                    <form onSubmit={handleEditSubmit} className="space-y-4">
                        <div>
                            <Label htmlFor="edit_pending_description_lookup_id">
                                {editForm.type === 'utang' ? 'Jenis Utang' : 'Jenis Piutang'}
                            </Label>
                            <Combobox
                                value={editForm.description_lookup_id ? String(editForm.description_lookup_id) : ''}
                                onChange={(v: string) => {
                                    setEditForm(prev => ({ ...prev, description_lookup_id: v ? Number(v) : undefined }));
                                }}
                                options={editForm.type === 'utang' ? utangOptions : piutangOptions}
                                placeholder={editForm.type === 'utang' ? 'Pilih jenis utang' : 'Pilih jenis piutang'}
                                onCreate={createLookup(editForm.type)}
                                createLabel="Tambah deskripsi baru"
                            />
                        </div>
                        <div>
                            <Label htmlFor="edit_pending_amount">Nominal (Rp)</Label>
                            <Input
                                id="edit_pending_amount"
                                type="number"
                                value={editForm.amount}
                                onChange={(e) => setEditForm(prev => ({ ...prev, amount: Number(e.target.value) }))}
                                required
                            />
                        </div>
                        <div>
                            <Label htmlFor="edit_pending_notes">Keterangan</Label>
                            <Input
                                id="edit_pending_notes"
                                value={editForm.notes || ''}
                                onChange={(e) => setEditForm(prev => ({ ...prev, notes: e.target.value }))}
                            />
                        </div>
                        <div>
                            <Label htmlFor="edit_pending_attachment">Lampiran</Label>
                            <Input id="edit_pending_attachment" type="file" />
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
        </Tabs>
    );
}
