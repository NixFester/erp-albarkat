import { type BreadcrumbItem } from '@/types';
import { Head, useForm, router } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Label } from '@/components/ui/label';
import { Card, CardContent } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle
} from '@/components/ui/dialog';
import { Switch } from '@/components/ui/switch';
import { Badge } from '@/components/ui/badge';
import AppLayout from '@/layouts/app-layout';
import { Pencil, Trash, Plus, Store, Building2, MapPin } from 'lucide-react';

import DataGrid, {
    Column,
    Paging,
    Pager,
    FilterRow,
    HeaderFilter
} from 'devextreme-react/data-grid';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Kelola Cabang',
        href: '/stores',
    },
];

type Store = {
    id: number;
    name: string;
    code: string;
    is_main: boolean;
    phone_number: string | null;
    address: string | null;
    email: string | null;
    fax: string | null;
    website: string | null;
    products_count: number;
    inventory_count: number;
    created_at: string;
};

type StoreFormData = {
    name: string;
    code: string;
    phone_number: string;
    address: string;
    email: string;
    fax: string;
    website: string;
    is_main: boolean;
};

export default function Cabang({ stores = [], totalStores = 0, totalMainStores = 0, totalBranchStores = 0 }: {
    stores: Store[],
    totalStores?: number,
    totalMainStores?: number,
    totalBranchStores?: number,
}) {
    const [isCreateDialogOpen, setIsCreateDialogOpen] = useState(false);
    const [isEditDialogOpen, setIsEditDialogOpen] = useState(false);
    const [isDeleteDialogOpen, setIsDeleteDialogOpen] = useState(false);
    const [selectedStore, setSelectedStore] = useState<Store | null>(null);

    const { data: createData, setData: setCreateData, errors: createErrors, processing: createProcessing, post } = useForm<StoreFormData>({
        name: '',
        code: '',
        phone_number: '',
        address: '',
        email: '',
        fax: '',
        website: '',
        is_main: false,
    });

    const { data: editData, setData: setEditData, errors: editErrors, processing: editProcessing, put } = useForm<StoreFormData>({
        name: '',
        code: '',
        phone_number: '',
        address: '',
        email: '',
        fax: '',
        website: '',
        is_main: false,
    });

    const handleCreate: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('stores.store'), {
            onSuccess: () => {
                setIsCreateDialogOpen(false);
                setCreateData({
                    name: '',
                    code: '',
                    phone_number: '',
                    address: '',
                    email: '',
                    fax: '',
                    website: '',
                    is_main: false,
                });
            },
        });
    };

    const handleEdit: FormEventHandler = (e) => {
        e.preventDefault();
        if (!selectedStore) return;

        put(route('stores.update', selectedStore.id), {
            onSuccess: () => {
                setIsEditDialogOpen(false);
            },
        });
    };

    const handleDelete = () => {
        if (!selectedStore) return;

        router.delete(route('stores.destroy', selectedStore.id), {
            onSuccess: () => {
                setIsDeleteDialogOpen(false);
            },
        });
    };

    const openEditDialog = (store: Store) => {
        setSelectedStore(store);
        setEditData({
            name: store.name,
            code: store.code,
            phone_number: store.phone_number || '',
            address: store.address || '',
            email: store.email || '',
            fax: store.fax || '',
            website: store.website || '',
            is_main: store.is_main,
        });
        setIsEditDialogOpen(true);
    };

    const openDeleteDialog = (store: Store) => {
        setSelectedStore(store);
        setIsDeleteDialogOpen(true);
    };

    const isMain = (store: Store) => store.is_main;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kelola Cabang" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-12 overflow-x-auto">
                <div className="grid grid-cols-3 gap-4">
                    <Card>
                        <CardContent className="flex items-center gap-3 py-4">
                            <div className="p-2 rounded-xl bg-primary/10 text-primary">
                                <Building2 className="size-6" />
                            </div>
                            <div>
                                <h2 className="text-sm font-semibold text-muted-foreground">Total Cabang</h2>
                                <p className="text-2xl font-bold">{totalStores}</p>
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center gap-3 py-4">
                            <div className="p-2 rounded-xl bg-blue-100 text-blue-600 dark:bg-blue-900/30 dark:text-blue-400">
                                <Store className="size-6" />
                            </div>
                            <div>
                                <h2 className="text-sm font-semibold text-muted-foreground">Cabang Utama</h2>
                                <p className="text-2xl font-bold">{totalMainStores}</p>
                            </div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="flex items-center gap-3 py-4">
                            <div className="p-2 rounded-xl bg-emerald-100 text-emerald-600 dark:bg-emerald-900/30 dark:text-emerald-400">
                                <MapPin className="size-6" />
                            </div>
                            <div>
                                <h2 className="text-sm font-semibold text-muted-foreground">Cabang Cabang</h2>
                                <p className="text-2xl font-bold">{totalBranchStores}</p>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <Card className="rounded-md shadow">
                    <CardContent className="space-y-4">
                        <div className="flex items-center justify-between gap-2">
                            <h1 className="text-lg font-semibold">Daftar Cabang</h1>
                            <Button onClick={() => setIsCreateDialogOpen(true)}>
                                <Plus className="h-4 w-4 mr-2" />
                                Tambah Cabang
                            </Button>
                        </div>
                        <DataGrid
                            dataSource={stores}
                            showBorders={true}
                            columnAutoWidth={true}
                            wordWrapEnabled={true}
                            hoverStateEnabled={true}
                            rowAlternationEnabled={true}
                            onRowDblClick={(e) => e.data && openEditDialog(e.data)}
                        >
                            <FilterRow visible={true} />
                            <HeaderFilter visible={true} />
                            <Paging defaultPageSize={10} />
                            <Pager
                                visible={true}
                                allowedPageSizes={[5, 10, 20, 'all']}
                                showPageSizeSelector={true}
                                showInfo={true}
                            />

                            <Column
                                width={100}
                                alignment="center"
                                cellRender={(data) => (
                                    <div className="flex justify-center gap-2">
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => openEditDialog(data.data)}
                                        >
                                            <Pencil className="h-4 w-4" />
                                            <span className="sr-only">Edit</span>
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => openDeleteDialog(data.data)}
                                        >
                                            <Trash className="h-4 w-4" />
                                            <span className="sr-only">Delete</span>
                                        </Button>
                                    </div>
                                )}
                            />
                            <Column dataField="name" caption="Nama Cabang" />
                            <Column dataField="code" caption="Kode" width={100} />
                            <Column
                                dataField="is_main"
                                caption="Tipe"
                                width={140}
                                cellRender={(data) => data.value
                                    ? <Badge variant="default">Utama</Badge>
                                    : <Badge variant="secondary">Cabang</Badge>
                                }
                            />
                            <Column dataField="phone_number" caption="Telepon" width={140} cellRender={(data) => data.value || '-'} />
                            <Column dataField="address" caption="Alamat" cellRender={(data) => data.value || '-'} />
                            <Column dataField="email" caption="Email" cellRender={(data) => data.value || '-'} />
                            <Column dataField="fax" caption="Fax" width={120} cellRender={(data) => data.value || '-'} />
                            <Column dataField="website" caption="Website" cellRender={(data) => data.value || '-'} />

                        </DataGrid>
                    </CardContent>
                </Card>

                {/* Create Store Dialog */}
                <Dialog open={isCreateDialogOpen} onOpenChange={setIsCreateDialogOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Tambah Cabang Baru</DialogTitle>
                            <DialogDescription>
                                Isi data cabang baru di bawah ini.
                            </DialogDescription>
                        </DialogHeader>

                        <form onSubmit={handleCreate} className="space-y-4">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Nama Cabang</Label>
                                <Input
                                    id="name"
                                    value={createData.name}
                                    onChange={(e) => setCreateData('name', e.target.value)}
                                    required
                                />
                                <InputError message={createErrors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="code">Kode Cabang</Label>
                                <Input
                                    id="code"
                                    value={createData.code}
                                    onChange={(e) => setCreateData('code', e.target.value)}
                                    placeholder="Contoh: CBG-01"
                                    required
                                />
                                <InputError message={createErrors.code} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="phone_number">Nomor Telepon</Label>
                                <Input
                                    id="phone_number"
                                    value={createData.phone_number}
                                    onChange={(e) => setCreateData('phone_number', e.target.value)}
                                    placeholder="08xxxxxxxxxx"
                                />
                                <InputError message={createErrors.phone_number} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="address">Alamat</Label>
                                <Textarea
                                    id="address"
                                    value={createData.address}
                                    onChange={(e) => setCreateData('address', e.target.value)}
                                    rows={3}
                                />
                                <InputError message={createErrors.address} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">Email</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    value={createData.email}
                                    onChange={(e) => setCreateData('email', e.target.value)}
                                    placeholder="contoh@email.com"
                                />
                                <InputError message={createErrors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="fax">Fax</Label>
                                <Input
                                    id="fax"
                                    value={createData.fax}
                                    onChange={(e) => setCreateData('fax', e.target.value)}
                                    placeholder="(021) xxxx xxxx"
                                />
                                <InputError message={createErrors.fax} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="website">Website</Label>
                                <Input
                                    id="website"
                                    value={createData.website}
                                    onChange={(e) => setCreateData('website', e.target.value)}
                                    placeholder="www.contoh.com"
                                />
                                <InputError message={createErrors.website} />
                            </div>

                            <div className="flex items-center gap-3">
                                <Switch
                                    id="is_main"
                                    checked={createData.is_main}
                                    onCheckedChange={(checked) => setCreateData('is_main', checked)}
                                />
                                <Label htmlFor="is_main">Jadikan sebagai cabang utama</Label>
                                <InputError message={createErrors.is_main} />
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setIsCreateDialogOpen(false)}
                                >
                                    Batal
                                </Button>
                                <Button type="submit" disabled={createProcessing}>
                                    Simpan
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Edit Store Dialog */}
                <Dialog open={isEditDialogOpen} onOpenChange={setIsEditDialogOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Edit Cabang</DialogTitle>
                            <DialogDescription>
                                Edit data cabang di bawah ini.
                            </DialogDescription>
                        </DialogHeader>

                        <form onSubmit={handleEdit} className="space-y-4">
                            <div className="grid gap-2">
                                <Label htmlFor="edit-name">Nama Cabang</Label>
                                <Input
                                    id="edit-name"
                                    value={editData.name}
                                    onChange={(e) => setEditData('name', e.target.value)}
                                    required
                                />
                                <InputError message={editErrors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="edit-code">Kode Cabang</Label>
                                <Input
                                    id="edit-code"
                                    value={editData.code}
                                    onChange={(e) => setEditData('code', e.target.value)}
                                    required
                                />
                                <InputError message={editErrors.code} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="edit-phone">Nomor Telepon</Label>
                                <Input
                                    id="edit-phone"
                                    value={editData.phone_number}
                                    onChange={(e) => setEditData('phone_number', e.target.value)}
                                />
                                <InputError message={editErrors.phone_number} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="edit-address">Alamat</Label>
                                <Textarea
                                    id="edit-address"
                                    value={editData.address}
                                    onChange={(e) => setEditData('address', e.target.value)}
                                    rows={3}
                                />
                                <InputError message={editErrors.address} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="edit-email">Email</Label>
                                <Input
                                    id="edit-email"
                                    type="email"
                                    value={editData.email}
                                    onChange={(e) => setEditData('email', e.target.value)}
                                    placeholder="contoh@email.com"
                                />
                                <InputError message={editErrors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="edit-fax">Fax</Label>
                                <Input
                                    id="edit-fax"
                                    value={editData.fax}
                                    onChange={(e) => setEditData('fax', e.target.value)}
                                    placeholder="(021) xxxx xxxx"
                                />
                                <InputError message={editErrors.fax} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="edit-website">Website</Label>
                                <Input
                                    id="edit-website"
                                    value={editData.website}
                                    onChange={(e) => setEditData('website', e.target.value)}
                                    placeholder="www.contoh.com"
                                />
                                <InputError message={editErrors.website} />
                            </div>

                            <div className="flex items-center gap-3">
                                <Switch
                                    id="edit-is_main"
                                    checked={editData.is_main}
                                    onCheckedChange={(checked) => setEditData('is_main', checked)}
                                />
                                <Label htmlFor="edit-is_main">Jadikan sebagai cabang utama</Label>
                                <InputError message={editErrors.is_main} />
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setIsEditDialogOpen(false)}
                                >
                                    Batal
                                </Button>
                                <Button type="submit" disabled={editProcessing}>
                                    Simpan
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>

                {/* Delete Store Dialog */}
                <Dialog open={isDeleteDialogOpen} onOpenChange={setIsDeleteDialogOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Hapus Cabang</DialogTitle>
                            <DialogDescription>
                                Apakah Anda yakin ingin menghapus cabang <strong>{selectedStore?.name}</strong>? Tindakan ini tidak dapat dibatalkan.
                            </DialogDescription>
                        </DialogHeader>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setIsDeleteDialogOpen(false)}
                            >
                                Batal
                            </Button>
                            <Button variant="destructive" onClick={handleDelete}>
                                Hapus
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </AppLayout>
    );
}
