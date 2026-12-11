import DataGrid, { Column, Paging, Pager, FilterRow, HeaderFilter } from 'devextreme-react/data-grid';
import { Card, CardContent } from '../ui/card';
import { Button } from '../ui/button';
import { router, usePage } from '@inertiajs/react';
import { Eye, Trash, PencilLine } from 'lucide-react';
import { FileXlsIcon } from '@phosphor-icons/react';
import { Tooltip, TooltipContent, TooltipTrigger } from '../ui/tooltip';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '../ui/dialog';
import { Input } from '../ui/input';
import { Label } from '../ui/label';
import { useState } from 'react';
import { toast } from 'sonner';
import ExcelJS from 'exceljs';
import { format } from 'date-fns';
import ImportProductDialog from './import-product-dialog';

type ExportRow = { product: string; variant: string; ketebalan: string; size: string; store: string; qty: number };

export default function MasterProductGrid() {
    const auth = usePage().props.auth as { user?: { role?: string }; store?: { name?: string } };
    const canEditStockPrice = auth?.user?.role === 'super_admin' || auth?.user?.role === 'admin_gudang';

    const { data: products = [], isLoading } = useQuery({
        queryKey: ['products'],
        queryFn: async () => {
            const res = await axios.get('/gudang/products');
            return res.data;
        },
    });

    const queryClient = useQueryClient();
    const addProductMutation = useMutation({
        mutationFn: (data: typeof form) => axios.post('/gudang/products', data),
        onSuccess: () => {
            queryClient.invalidateQueries({ queryKey: ['products'] });
            setOpen(false);
            setForm({ name: '', variants: [{ name: '', ketebalan: '', sizes: [{ size: '', price: '', qty: '' }] }] });
            setError(null);
            toast.success('Merk berhasil ditambahkan!');
        },
        onError: (err: any) => {
            setError(err?.response?.data?.message || 'Gagal menambah merk');
        },
    });

    const deleteProductMutation = useMutation({
        mutationFn: (id: number) => axios.delete(`/gudang/products/${id}`),
        onSuccess: () => {
            queryClient.invalidateQueries({ queryKey: ['products'] });
            setDeleteTarget(null);
            toast.success('Merk berhasil dihapus!');
        },
        onError: (err: any) => {
            toast.error(err?.response?.data?.message || 'Gagal menghapus merk');
        },
    });

    const renameMutation = useMutation({
        mutationFn: async ({ id, name }: { id: number; name: string }) => {
            await axios.put(`/gudang/products/${id}`, { name });
        },
        onSuccess: () => {
            setRenameOpen(false);
            queryClient.invalidateQueries({ queryKey: ['products'] });
            toast.success('Merk berhasil diubah');
        },
        onError: (err: any) => toast.error(err?.response?.data?.message || 'Gagal mengubah merk'),
    });

    const handleViewDetail = (data: { id: number }) => {
        router.visit(`/gudang/products/${data.id}`);
    };

    const [isExporting, setIsExporting] = useState(false);

    const exportProducts = async () => {
        setIsExporting(true);
        try {
            const res = await axios.get<{ rows: ExportRow[] }>(route('gudang.products.export'));
            const rows = res.data?.rows ?? [];

            const workbook = new ExcelJS.Workbook();
            const ws = workbook.addWorksheet('Master Barang');

            ws.columns = [
                { width: 24 }, // A: MERK
                { width: 22 }, // B: VARIAN
                { width: 12 }, // C: KETEBALAN
                { width: 12 }, // D: UKURAN
                { width: 28 }, // E: TOKO / CABANG
                { width: 8 }, //  F: QTY
            ];

            const borderStyle: ExcelJS.Borders = {
                top: { style: 'thin' },
                left: { style: 'thin' },
                bottom: { style: 'thin' },
                right: { style: 'thin' },
                diagonal: { style: 'thin' },
            };

            const applyCellStyle = (cell: ExcelJS.Cell, options: {
                bold?: boolean;
                size?: number;
                horizontal?: ExcelJS.Alignment['horizontal'];
                numFmt?: string;
                border?: boolean;
                fill?: string;
            }) => {
                cell.font = { name: 'Calibri', size: options.size || 11, bold: !!options.bold };
                cell.alignment = { vertical: 'middle', horizontal: options.horizontal || 'left', wrapText: true };
                if (options.numFmt) cell.numFmt = options.numFmt;
                if (options.border) cell.border = borderStyle;
                if (options.fill) cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: options.fill } };
            };

            // Row 1: Title
            ws.mergeCells(1, 1, 1, 6);
            const t1 = ws.getCell('A1');
            t1.value = 'DAFTAR MERK KARPET (STOK)';
            applyCellStyle(t1, { bold: true, size: 16, horizontal: 'center' });
            ws.getRow(1).height = 30;

            // Row 2: Export metadata
            ws.mergeCells(2, 1, 2, 6);
            const t2 = ws.getCell('A2');
            t2.value = `Export : ${format(new Date(), 'dd/MM/yyyy HH:mm')} — ${auth?.store?.name || ''}`.trim();
            applyCellStyle(t2, { size: 11, horizontal: 'center' });
            ws.getRow(2).height = 20;

            // Row 3: Column headers
            const headerRow = 3;
            const headers = ['MERK', 'VARIAN', 'KETEBALAN', 'UKURAN', 'TOKO / CABANG', 'QTY'];
            headers.forEach((text, i) => {
                const cell = ws.getCell(headerRow, i + 1);
                cell.value = text;
                applyCellStyle(cell, { bold: true, horizontal: 'center', border: true, fill: 'D1E7DD' });
            });
            ws.getRow(headerRow).height = 20;

            // Data rows
            let currentRow = headerRow + 1;
            rows.forEach((r) => {
                const row = ws.getRow(currentRow);
                row.height = 18;
                row.getCell(1).value = r.product;
                row.getCell(2).value = r.variant;
                row.getCell(3).value = r.ketebalan;
                row.getCell(4).value = r.size;
                row.getCell(5).value = r.store;
                row.getCell(6).value = Number(r.qty) || 0;
                for (let col = 1; col <= 6; col++) {
                    const cell = row.getCell(col);
                    const horizontal: ExcelJS.Alignment['horizontal'] = col === 6 ? 'right' : 'left';
                    applyCellStyle(cell, { horizontal, border: true });
                }
                currentRow++;
            });

            const lastDataRow = currentRow - 1;

            // Enable filter dropdowns in Excel for every column
            if (lastDataRow >= headerRow) {
                ws.autoFilter = {
                    from: { row: headerRow, column: 1 },
                    to: { row: lastDataRow, column: 6 },
                };
            }

            // Freeze the header row so it stays visible while scrolling
            ws.views = [{ state: 'frozen', ySplit: headerRow, activeCell: 'A4' }];

            const buffer = await workbook.xlsx.writeBuffer();
            const blob = new Blob([buffer], {
                type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            });
            const urlBlob = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = urlBlob;
            a.download = `master_barang_${format(new Date(), 'yyyyMMdd_HHmm')}.xlsx`;
            a.click();
            window.URL.revokeObjectURL(urlBlob);
        } catch {
            toast.error('Gagal mengekspor data');
        } finally {
            setIsExporting(false);
        }
    };

    const [open, setOpen] = useState(false);
    const [deleteTarget, setDeleteTarget] = useState<{ id: number; name: string } | null>(null);
    const [renameOpen, setRenameOpen] = useState(false);
    const [renameTarget, setRenameTarget] = useState<{ id: number; name: string }>({ id: 0, name: '' });
    const [renameName, setRenameName] = useState('');
    const [form, setForm] = useState({
        name: '',
        variants: [
            { name: '', ketebalan: '', sizes: [{ size: '', price: '', qty: '' }] }
        ]
    });
    const [error, setError] = useState<string | null>(null);
    const [variantImages, setVariantImages] = useState<(string | null)[]>([null]);

    const handleVariantImageChange = (vIdx: number, file: File | null) => {
        if (!file) return;
        const reader = new FileReader();
        reader.onload = e => {
            setVariantImages(imgs => {
                const newImgs = [...imgs];
                newImgs[vIdx] = e.target?.result as string;
                return newImgs;
            });
        };
        reader.readAsDataURL(file);
    };

    const handleFormChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        setForm(f => ({ ...f, [e.target.name]: e.target.value }));
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setError(null);
        addProductMutation.mutate(form);
    };

    const handleAddVariant = () => {
        setForm(f => ({
            ...f,
            variants: [
                ...f.variants,
                { name: '', ketebalan: '', sizes: [{ size: '', price: '', qty: '' }] }
            ]
        }));
        setVariantImages(imgs => [...imgs, null]);
    };

    const handleRemoveVariant = (idx: number) => {
        setForm(f => ({
            ...f,
            variants: f.variants.filter((_, i) => i !== idx)
        }));
        setVariantImages(imgs => imgs.filter((_, i) => i !== idx));
    };

    const handleDelete = () => {
        if (!deleteTarget) return;
        deleteProductMutation.mutate(deleteTarget.id);
    };

    if (isLoading) {
        return (
            <Card>
                <CardContent>
                    <div className="flex flex-col gap-2">
                        {[...Array(8)].map((_, i) => (
                            <div key={i} className="flex items-center gap-4 py-2">
                                <div className="w-8 h-8 bg-muted rounded animate-pulse" />
                                <div className="flex-1 h-4 bg-muted rounded animate-pulse" />
                                <div className="w-16 h-4 bg-muted rounded animate-pulse" />
                                <div className="w-20 h-8 bg-muted rounded animate-pulse" />
                            </div>
                        ))}
                    </div>
                </CardContent>
            </Card>
        );
    }

    return (
        <Card>
            <CardContent className='space-y-4'>
                <div className="flex items-center justify-between gap-2">
                    <h1 className="text-lg font-semibold">Daftar Merk Karpet</h1>
                    <div className="flex items-center gap-2">
                        {canEditStockPrice && <ImportProductDialog />}
                        <Button variant="outline" onClick={exportProducts} disabled={isExporting} className="border-emerald-600 text-emerald-600">
                            <FileXlsIcon className="h-5 w-5" /> {isExporting ? 'Mengekspor...' : 'Export Excel'}
                        </Button>
                    </div>
                </div>

                {/* Delete Confirmation Dialog */}
                <Dialog open={!!deleteTarget} onOpenChange={() => setDeleteTarget(null)}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Hapus Merk</DialogTitle>
                        </DialogHeader>
                        <p>Apakah Anda yakin ingin menghapus merk <strong>{deleteTarget?.name}</strong>? Tindakan ini akan menghapus semua varian dan ukuran terkait.</p>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setDeleteTarget(null)}>Batal</Button>
                            <Button type="button" variant="destructive" onClick={handleDelete} disabled={deleteProductMutation.isPending}>
                                {deleteProductMutation.isPending ? 'Menghapus...' : 'Hapus'}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>

                {/* Rename Merk Dialog */}
                <Dialog open={renameOpen} onOpenChange={setRenameOpen}>
                    <DialogContent>
                        <DialogHeader><DialogTitle>Rename Merk</DialogTitle></DialogHeader>
                        <div className="space-y-2">
                            <Label htmlFor="rename-merk">Nama Merk</Label>
                            <Input id="rename-merk" value={renameName} onChange={e => setRenameName(e.target.value)} />
                        </div>
                        <DialogFooter>
                            <Button variant="outline" onClick={() => setRenameOpen(false)}>Batal</Button>
                            <Button onClick={() => renameMutation.mutate({ id: renameTarget.id, name: renameName })} disabled={renameMutation.isPending || !renameName}>
                                {renameMutation.isPending ? 'Menyimpan...' : 'Simpan'}
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>

                <DataGrid
                    dataSource={products.map((product: any) => ({
                        id: product.id,
                        productName: product.name,
                        qty: product.qty,
                    }))}
                    showBorders
                    hoverStateEnabled
                    allowColumnReordering
                    allowColumnResizing
                    columnAutoWidth
                    showRowLines
                    columnHidingEnabled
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
                    <Column
                        caption=""
                        width={160}
                        alignment='center'
                        allowFiltering={false}
                        allowSorting={false}
                        cellRender={({ data }) => (
                            <div className="flex items-center justify-center gap-1">
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <Button size="sm" variant="ghost" onClick={() => handleViewDetail(data)}>
                                            <Eye />
                                        </Button>
                                    </TooltipTrigger>
                                    <TooltipContent>Lihat Detail Merk</TooltipContent>
                                </Tooltip>
                                {canEditStockPrice && (
                                    <>
                                        <Tooltip>
                                            <TooltipTrigger asChild>
                                                <Button size="sm" variant="ghost" onClick={() => { setRenameTarget({ id: data.id, name: data.productName }); setRenameName(data.productName); setRenameOpen(true); }}>
                                                    <PencilLine />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent>Rename Merk</TooltipContent>
                                        </Tooltip>
                                        <Tooltip>
                                            <TooltipTrigger asChild>
                                                <Button size="sm" variant="ghost" onClick={() => setDeleteTarget({ id: data.id, name: data.productName })}>
                                                    <Trash className="text-red-500" />
                                                </Button>
                                            </TooltipTrigger>
                                            <TooltipContent>Hapus Merk</TooltipContent>
                                        </Tooltip>
                                    </>
                                )}
                            </div>
                        )}
                    />
                    <Column dataField="productName" caption="Merk" allowFiltering />
                    <Column dataField="qty" caption="Qty" allowFiltering={false} width={100} />
                    <Column dataField='' caption='Change Log' />
                </DataGrid>
            </CardContent>
        </Card>
    );
}
