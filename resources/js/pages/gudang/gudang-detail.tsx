import { Card, CardContent } from '@/components/ui/card';
import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { Search, Plus, Trash, ArrowLeft } from 'lucide-react';
import { useState, useRef } from 'react';
import StockAvailabilityDialog from '@/components/gudang/stock-availability-dialog';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from '@/components/ui/dialog';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogDescription } from '@/components/ui/alert-dialog';
import { toast } from 'sonner';
import { Label } from '@/components/ui/label';
import { FloppyDiskIcon, PencilIcon } from '@phosphor-icons/react';

function EditableVariants({ product, mode, onCheckAvailability }: { product: any; mode: 'view' | 'edit'; onCheckAvailability: (variant: any) => void }) {
    const [addVariantOpen, setAddVariantOpen] = useState(false);
    const [addSizeOpen, setAddSizeOpen] = useState<{ [variantId: number]: boolean }>({});
    const [newVariant, setNewVariant] = useState({ name: '', ketebalan: '', image: null as File | null });
    const [newVariantPreview, setNewVariantPreview] = useState<string | null>(null);
    const [newSize, setNewSize] = useState<{ [variantId: number]: { size: string; price: string } }>({});
    const [pendingDeleteVariant, setPendingDeleteVariant] = useState<number | null>(null);
    const [pendingDeleteSize, setPendingDeleteSize] = useState<number | null>(null);
    const [editVariantOpen, setEditVariantOpen] = useState(false);
    const [editingVariant, setEditingVariant] = useState<{ id: number; name: string; ketebalan: string }>({ id: 0, name: '', ketebalan: '' });
    const [editVariantImage, setEditVariantImage] = useState<File | null>(null);
    const [editVariantPreview, setEditVariantPreview] = useState<string | null>(null);
    const [editSizeOpen, setEditSizeOpen] = useState(false);
    const [editingSize, setEditingSize] = useState<{ id: number; size: string; price: string }>({ id: 0, size: '', price: '' });
    const queryClient = useQueryClient();
    const addVariantFileRef = useRef<HTMLInputElement>(null);
    const editVariantFileRef = useRef<HTMLInputElement>(null);

    const handleImageChange = (file: File | null, setPreview: (s: string | null) => void) => {
        if (!file) { setPreview(null); return; }
        const reader = new FileReader();
        reader.onload = () => setPreview(reader.result as string);
        reader.readAsDataURL(file);
    };

    const addVariantMutation = useMutation({
        mutationFn: async (data: { name: string; ketebalan: string; image: File | null }) => {
            const formData = new FormData();
            formData.append('name', data.name);
            formData.append('ketebalan', data.ketebalan);
            formData.append('sizes', JSON.stringify([]));
            if (data.image) formData.append('image', data.image);
            await axios.post(`/gudang/products/${product.id}/variant`, formData);
        },
        onSuccess: () => {
            setAddVariantOpen(false);
            setNewVariant({ name: '', ketebalan: '', image: null });
            setNewVariantPreview(null);
            queryClient.invalidateQueries();
            router.reload({ only: ['product'] });
        },
    });

    const deleteVariantMutation = useMutation({
        mutationFn: async (id: number) => await axios.delete(`/gudang/variant/${id}`),
        onSuccess: () => { queryClient.invalidateQueries(); router.reload({ only: ['product'] }); },
    });

    const updateVariantMutation = useMutation({
        mutationFn: async ({ id, name, ketebalan, image }: { id: number; name: string; ketebalan: string; image: File | null }) => {
            const formData = new FormData();
            formData.append('_method', 'PUT');
            formData.append('name', name);
            formData.append('ketebalan', ketebalan);
            if (image) formData.append('image', image);
            await axios.post(`/gudang/variant/${id}`, formData);
        },
        onSuccess: () => {
            setEditVariantOpen(false);
            setEditVariantImage(null);
            setEditVariantPreview(null);
            queryClient.invalidateQueries();
            router.reload({ only: ['product'] });
        },
    });

    const addSizeMutation = useMutation({
        mutationFn: async ({ variantId, size, price }: { variantId: number; size: string; price: string }) => {
            await axios.post('/gudang/variant-size', { variant_id: variantId, size, price: Number(price) });
        },
        onSuccess: (_data, variables) => {
            setAddSizeOpen(o => ({ ...o, [variables.variantId]: false }));
            setNewSize(ns => ({ ...ns, [variables.variantId]: { size: '', price: '' } }));
            queryClient.invalidateQueries();
            router.reload({ only: ['product'] });
        },
    });

    const deleteSizeMutation = useMutation({
        mutationFn: async (id: number) => await axios.delete(`/gudang/variant-size/${id}`),
        onSuccess: () => { queryClient.invalidateQueries(); router.reload({ only: ['product'] }); },
    });

    const updateSizeMutation = useMutation({
        mutationFn: async ({ id, size, price }: { id: number; size: string; price: string }) => {
            await axios.put(`/gudang/variant-size/${id}`, { size, price: Number(price) });
        },
        onSuccess: () => {
            setEditSizeOpen(false);
            queryClient.invalidateQueries();
            router.reload({ only: ['product'] });
        },
    });

    const [search, setSearch] = useState('');
    const filteredVariants = product.variants.filter((variant: any) =>
        variant.name.toLowerCase().includes(search.toLowerCase())
    );

    return (
        <>
            <div className="mb-4 relative max-w-xs">
                <Input type="text" value={search} onChange={e => setSearch(e.target.value)} placeholder="Cari varian..." className="pl-10 pr-3 py-2 w-full focus:outline-none focus:ring focus:border-primary" />
                <span className="absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground"><Search size={18} /></span>
            </div>
            {mode === 'edit' && (
                <div className="flex justify-end mb-4">
                    <Button onClick={() => { setNewVariant({ name: '', ketebalan: '', image: null }); setNewVariantPreview(null); setAddVariantOpen(true); }} variant="outline"><Plus className="mr-2" />Tambah Varian</Button>
                </div>
            )}

            {/* Tambah Varian Dialog */}
            <Dialog open={addVariantOpen} onOpenChange={setAddVariantOpen}>
                <DialogContent>
                    <DialogHeader><DialogTitle>Tambah Varian</DialogTitle></DialogHeader>
                    <div className="space-y-2">
                        <Label htmlFor="add-variant-name">Nama Varian</Label>
                        <Input id="add-variant-name" value={newVariant.name} onChange={e => setNewVariant(v => ({ ...v, name: e.target.value }))} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="add-variant-ketebalan">Ketebalan</Label>
                        <Input id="add-variant-ketebalan" value={newVariant.ketebalan} onChange={e => setNewVariant(v => ({ ...v, ketebalan: e.target.value }))} />
                    </div>
                    <div className="space-y-2">
                        <Label>Gambar (opsional)</Label>
                        <div className="flex items-center gap-3">
                            <Button variant="outline" type="button" onClick={() => addVariantFileRef.current?.click()}>Pilih Gambar</Button>
                            <input ref={addVariantFileRef} type="file" accept="image/*" className="hidden" onChange={e => { const f = e.target.files?.[0] || null; setNewVariant(v => ({ ...v, image: f })); handleImageChange(f, setNewVariantPreview); }} />
                            {newVariantPreview && <img src={newVariantPreview} alt="Preview" className="h-12 w-12 object-cover rounded border" />}
                            {newVariant.image && <span className="text-sm text-muted-foreground">{newVariant.image.name}</span>}
                        </div>
                    </div>
                    <Button onClick={() => addVariantMutation.mutate(newVariant)} disabled={addVariantMutation.isPending || !newVariant.name || !newVariant.ketebalan}>
                        {addVariantMutation.isPending ? 'Menyimpan...' : 'Tambah'}
                    </Button>
                </DialogContent>
            </Dialog>

            {/* Edit Varian Dialog */}
            <Dialog open={editVariantOpen} onOpenChange={setEditVariantOpen}>
                <DialogContent>
                    <DialogHeader><DialogTitle>Edit Varian</DialogTitle></DialogHeader>
                    <div className="space-y-2">
                        <Label htmlFor="edit-variant-name">Nama Varian</Label>
                        <Input id="edit-variant-name" value={editingVariant.name} onChange={e => setEditingVariant(v => ({ ...v, name: e.target.value }))} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="edit-variant-ketebalan">Ketebalan</Label>
                        <Input id="edit-variant-ketebalan" value={editingVariant.ketebalan} onChange={e => setEditingVariant(v => ({ ...v, ketebalan: e.target.value }))} />
                    </div>
                    <div className="space-y-2">
                        <Label>Gambar (opsional, kosongkan jika tidak ingin mengubah)</Label>
                        <div className="flex items-center gap-3">
                            <Button variant="outline" type="button" onClick={() => editVariantFileRef.current?.click()}>Pilih Gambar</Button>
                            <input ref={editVariantFileRef} type="file" accept="image/*" className="hidden" onChange={e => { const f = e.target.files?.[0] || null; setEditVariantImage(f); handleImageChange(f, setEditVariantPreview); }} />
                            {editVariantPreview && <img src={editVariantPreview} alt="Preview" className="h-12 w-12 object-cover rounded border" />}
                            {editVariantImage && <span className="text-sm text-muted-foreground">{editVariantImage.name}</span>}
                        </div>
                    </div>
                    <Button onClick={() => updateVariantMutation.mutate({ ...editingVariant, image: editVariantImage })} disabled={updateVariantMutation.isPending}>
                        {updateVariantMutation.isPending ? 'Menyimpan...' : 'Simpan'}
                    </Button>
                </DialogContent>
            </Dialog>

            {/* Edit Size Dialog */}
            <Dialog open={editSizeOpen} onOpenChange={setEditSizeOpen}>
                <DialogContent>
                    <DialogHeader><DialogTitle>Edit Ukuran</DialogTitle></DialogHeader>
                    <div className="space-y-2">
                        <Label htmlFor="edit-size-size">Ukuran</Label>
                        <Input id="edit-size-size" value={editingSize.size} onChange={e => setEditingSize(v => ({ ...v, size: e.target.value }))} />
                    </div>
                    <div className="space-y-2">
                        <Label htmlFor="edit-size-price">Harga</Label>
                        <Input id="edit-size-price" type="number" value={editingSize.price} onChange={e => setEditingSize(v => ({ ...v, price: e.target.value }))} />
                    </div>
                    <Button onClick={() => updateSizeMutation.mutate(editingSize)} disabled={updateSizeMutation.isPending}>
                        {updateSizeMutation.isPending ? 'Menyimpan...' : 'Simpan'}
                    </Button>
                </DialogContent>
            </Dialog>

            <div className="space-y-4">
                {filteredVariants.map((variant: any) => (
                    <Card key={variant.id}>
                        <CardContent className='relative'>
                            {mode === 'edit' && (
                                <div className="absolute top-2 right-4 flex gap-2 z-10">
                                    <Button size="sm" variant="outline" onClick={() => { setEditingVariant({ id: variant.id, name: variant.name, ketebalan: variant.ketebalan }); setEditVariantImage(null); setEditVariantPreview(null); setEditVariantOpen(true); }}>Edit</Button>
                                    <Button size="sm" variant="destructive" onClick={() => setPendingDeleteVariant(variant.id)} disabled={deleteVariantMutation.isPending}><Trash /></Button>
                                </div>
                            )}
                            <div>
                                <div className='flex gap-8'>
                                    <img src={variant.image || "https://placehold.co/200x300"} alt={variant.id} className='rounded-xl w-[200px] h-[300px] object-cover' />
                                    <div className='space-y-4 flex-1'>
                                        <div className="font-semibold text-lg mb-2">{variant.name}</div>
                                        <div className="space-y-1">
                                            <span className='block text-sm text-primary italic'>Ketebalan</span>
                                            <span className='block font-medium text-base'>{variant.ketebalan}</span>
                                        </div>
                                        <div className="space-y-1">
                                            <div className='flex items-center gap-4'>
                                                <span className='block text-sm text-primary italic'>Ukuran & Harga</span>
                                                {mode === 'edit' && (
                                                    <div className="flex">
                                                        <div className="flex items-center gap-2 mb-2">
                                                            <Button size="sm" variant="outline" onClick={() => setAddSizeOpen(o => ({ ...o, [variant.id]: true }))}><Plus className="mr-1" />Tambah Ukuran</Button>
                                                        </div>
                                                        <Dialog open={!!addSizeOpen[variant.id]} onOpenChange={open => setAddSizeOpen(o => ({ ...o, [variant.id]: open }))}>
                                                            <DialogContent>
                                                                <DialogHeader><DialogTitle>Tambah Ukuran</DialogTitle></DialogHeader>
                                                                <Input placeholder="Ukuran" value={newSize[variant.id]?.size || ''} onChange={e => setNewSize(ns => ({ ...ns, [variant.id]: { ...ns[variant.id], size: e.target.value } }))} className="mb-2" />
                                                                <Input placeholder="Harga" type="number" value={newSize[variant.id]?.price || ''} onChange={e => setNewSize(ns => ({ ...ns, [variant.id]: { ...ns[variant.id], price: e.target.value } }))} className="mb-2" />
                                                                <Button onClick={() => addSizeMutation.mutate({ variantId: variant.id, size: newSize[variant.id]?.size || '', price: newSize[variant.id]?.price || '' })} disabled={addSizeMutation.isPending || !newSize[variant.id]?.size || !newSize[variant.id]?.price}>
                                                                    {addSizeMutation.isPending ? 'Menyimpan...' : 'Tambah'}
                                                                </Button>
                                                            </DialogContent>
                                                        </Dialog>
                                                    </div>
                                                )}
                                            </div>
                                            <div className='flex items-center gap-6 flex-wrap'>
                                                {variant.sizes.map((size: any) => (
                                                    <div key={size.id} className="flex items-center gap-2">
                                                        <div className='space-y-1'>
                                                            <div className="font-medium">{size.size}</div>
                                                            <Badge className='bg-accent text-accent-foreground w-full text-sm'>{rpFormatter.format(size.price)}</Badge>
                                                        </div>
                                                        {mode === 'edit' && (
                                                            <div className="flex gap-1">
                                                                <Button size="icon" variant="outline" onClick={(e) => { e.stopPropagation(); setEditingSize({ id: size.id, size: size.size, price: String(size.price) }); setEditSizeOpen(true); }}>
                                                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/></svg>
                                                                </Button>
                                                                <Button size="icon" variant="destructive" onClick={() => setPendingDeleteSize(size.id)} disabled={deleteSizeMutation.isPending}><Trash className="w-4 h-4" /></Button>
                                                            </div>
                                                        )}
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div className="absolute top-0 right-4 flex flex-col items-center gap-2">
                                    {mode === 'view' && (
                                        <>
                                            <Button onClick={() => onCheckAvailability(variant)} size={'lg'}>Cek Ketersediaan</Button>
                                            <div className='flex items-center gap-2'>
                                                <span className="text-xs text-muted-foreground">Total Qty: </span>
                                                <span className="font-bold text-lg">{variant.sizes.reduce((sum: number, size: any) => sum + size.qty, 0)}</span>
                                                <span className='text-xs text-muted-foreground'>pcs</span>
                                            </div>
                                        </>
                                    )}
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                ))}
            </div>

            <AlertDialog open={pendingDeleteVariant !== null} onOpenChange={open => !open && setPendingDeleteVariant(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Hapus Varian?</AlertDialogTitle>
                        <AlertDialogDescription>Ini akan berpengaruh ke stok. Apakah Anda yakin ingin menghapus varian ini?</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel onClick={() => setPendingDeleteVariant(null)}>Batal</AlertDialogCancel>
                        <AlertDialogAction onClick={() => { if (pendingDeleteVariant !== null) { deleteVariantMutation.mutate(pendingDeleteVariant); setPendingDeleteVariant(null); } }} disabled={deleteVariantMutation.isPending} className="bg-destructive text-destructive-foreground hover:bg-destructive hover:text-destructive-foreground">Hapus</AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>

            <AlertDialog open={pendingDeleteSize !== null} onOpenChange={open => !open && setPendingDeleteSize(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Hapus Ukuran?</AlertDialogTitle>
                        <AlertDialogDescription>Ini akan berpengaruh ke stok. Apakah Anda yakin ingin menghapus ukuran ini?</AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel onClick={() => setPendingDeleteSize(null)}>Batal</AlertDialogCancel>
                        <AlertDialogAction onClick={() => { if (pendingDeleteSize !== null) { deleteSizeMutation.mutate(pendingDeleteSize); setPendingDeleteSize(null); } }} disabled={deleteSizeMutation.isPending} className="bg-destructive text-destructive-foreground hover:bg-destructive hover:text-destructive-foreground">Hapus</AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}

const rpFormatter = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 0 });

export default function ProductDetail({ product }: { product: any }) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Gudang', href: '/gudang' },
        { title: product.name, href: '#' }
    ];

    const auth = usePage().props.auth as { user?: { role?: string } };
    const canEditStockPrice = auth?.user?.role === 'super_admin' || auth?.user?.role === 'admin_gudang';

    const [openDialog, setOpenDialog] = useState(false);
    const [selectedVariant, setSelectedVariant] = useState(null);
    const [mode, setMode] = useState<'view' | 'edit'>('view');
    const [deleteMerkOpen, setDeleteMerkOpen] = useState(false);

    const handleCheckAvailability = (variant: any) => {
        setSelectedVariant(variant);
        setOpenDialog(true);
    };

    const deleteMerkMutation = useMutation({
        mutationFn: async () => await axios.delete(`/gudang/products/${product.id}`),
        onSuccess: () => {
            setDeleteMerkOpen(false);
            router.visit('/gudang');
            toast.success('Merk berhasil dihapus');
        },
        onError: (err: any) => toast.error(err?.response?.data?.message || 'Gagal menghapus merk'),
    });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Detail Merk - ${product.name}`} />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-12 overflow-x-auto">
                <div className="flex items-center justify-between mb-4">
                    <div className="flex items-center gap-4">
                        <Button variant="ghost" size="sm" onClick={() => router.visit('/gudang')}>
                            <ArrowLeft className="mr-1" /> Kembali
                        </Button>
                        <h1 className="text-2xl font-bold">{product.name}</h1>
                    </div>
                    {canEditStockPrice && (
                        <div className="flex items-center gap-2">
                            <Button variant={mode === 'edit' ? 'secondary' : 'outline'} onClick={() => setMode(mode === 'edit' ? 'view' : 'edit')}>
                                {mode === 'edit' ? <FloppyDiskIcon className="mr-2 h-4 w-4" /> : <PencilIcon className="mr-2 h-4 w-4" />}
                                {mode === 'edit' ? 'Selesai Edit' : 'Edit Varian & Ukuran'}
                            </Button>
                            <Button variant="outline" onClick={() => setDeleteMerkOpen(true)} className='text-destructive hover:text-destructive-foreground hover:bg-destructive'>
                                <Trash className="mr-2 h-4 w-4" /> Hapus Merk
                            </Button>
                        </div>
                    )}
                </div>

                <EditableVariants product={product} mode={mode} onCheckAvailability={handleCheckAvailability} />
            </div>

            <StockAvailabilityDialog open={openDialog} onOpenChange={setOpenDialog} variant={selectedVariant} />

            <AlertDialog open={deleteMerkOpen} onOpenChange={setDeleteMerkOpen}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>Hapus Merk?</AlertDialogTitle>
                        <AlertDialogDescription>
                            Apakah Anda yakin ingin menghapus merk <strong>{product.name}</strong>? Seluruh varian, ukuran, dan stok akan ikut terhapus.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel onClick={() => setDeleteMerkOpen(false)}>Batal</AlertDialogCancel>
                        <AlertDialogAction onClick={() => deleteMerkMutation.mutate()} disabled={deleteMerkMutation.isPending} className="bg-destructive text-destructive-foreground hover:bg-destructive hover:text-destructive-foreground">
                            {deleteMerkMutation.isPending ? 'Menghapus...' : 'Hapus'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </AppLayout>
    );
}
