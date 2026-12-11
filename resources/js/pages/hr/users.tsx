import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler, useState } from 'react';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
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
import AppLayout from '@/layouts/app-layout';
import { Pencil as Pencil2Icon, Trash as TrashIcon, UsersRound, UserPlus } from 'lucide-react';
import { RoleBadge } from '@/components/role-badge';

// DevExtreme imports
import DataGrid, {
    Column,
    Paging,
    Pager,
    FilterRow,
    HeaderFilter
} from 'devextreme-react/data-grid';
import Combobox from '@/components/ui/combobox';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Kelola Pengguna',
        href: '/hr/users',
    },
];

// Local User type to avoid dependency on '@/types'
type User = {
    id: number;
    name: string;
    email: string;
    username?: string | null;
    role?: string | null;
    store_id?: number | null;
};

type UserFormData = {
    name: string;
    email: string;
    username: string;
    password: string;
    password_confirmation: string;
    role: string;
    store_id: string | null;
};

export default function Users({ users = [], stores = [], totalUsers = 0 }: {
    users: User[],
    stores: { id: number, name: string }[],
    totalUsers?: number,
    totalAdmins?: number,
    totalSuperAdmins?: number
}) {
    const [isCreateDialogOpen, setIsCreateDialogOpen] = useState(false);
    const [isEditDialogOpen, setIsEditDialogOpen] = useState(false);
    const [isDeleteDialogOpen, setIsDeleteDialogOpen] = useState(false);
    const [selectedUser, setSelectedUser] = useState<User | null>(null);

    // Create user form
    const { data: createData, setData: setCreateData, errors: createErrors, processing: createProcessing, post } = useForm<UserFormData>({
        name: '',
        email: '',
        username: '',
        password: '',
        password_confirmation: '',
        role: 'user',
        store_id: null,
    });

    // Edit user form
    const { data: editData, setData: setEditData, errors: editErrors, processing: editProcessing, put } = useForm<UserFormData>({
        name: '',
        email: '',
        username: '',
        password: '',
        password_confirmation: '',
        role: '',
        store_id: null,
    });

    const handleCreate: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('hr.users.store'), {
            onSuccess: () => {
                setIsCreateDialogOpen(false);
                setCreateData({
                    name: '',
                    email: '',
                    username: '',
                    password: '',
                    password_confirmation: '',
                    role: 'user',
                    store_id: null,
                });
            },
        });
    };

    const handleEdit: FormEventHandler = (e) => {
        e.preventDefault();
        if (!selectedUser) return;

        put(route('hr.users.update', selectedUser.id), {
            onSuccess: () => {
                setIsEditDialogOpen(false);
            },
        });
    };

    const handleDelete = () => {
        if (!selectedUser) return;

        fetch(route('hr.users.destroy', selectedUser.id), {
            method: 'DELETE',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                'Content-Type': 'application/json',
                'Accept': 'application/json',
            },
        }).then(() => {
            setIsDeleteDialogOpen(false);
            window.location.reload();
        });
    };

    const openEditDialog = (user: User) => {
        setSelectedUser(user);
        setEditData({
            name: user.name,
            email: user.email,
            username: user.username || '',
            password: '',
            password_confirmation: '',
            role: user.role || 'user',
            store_id: user.store_id ? String(user.store_id) : null,
        });
        setIsEditDialogOpen(true);
    };

    const openDeleteDialog = (user: User) => {
        setSelectedUser(user);
        setIsDeleteDialogOpen(true);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Kelola Pengguna" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-12 overflow-x-auto">
                <Card>
                    <CardContent className="flex items-center justify-between py-4">
                        <div className="flex items-center gap-3">
                            <div className="p-2 rounded-xl bg-primary/10 text-primary">
                                <UsersRound className="size-6" />
                            </div>
                            <div>
                                <h2 className="text-lg font-semibold">Total Pengguna</h2>
                                <p className="text-2xl font-bold">{totalUsers}</p>
                            </div>
                        </div>
                        <Card
                            className="w-16 h-16 cursor-pointer hover:bg-primary hover:text-primary-foreground transition-colors"
                            onClick={() => setIsCreateDialogOpen(true)}
                        >
                            <CardContent className="flex items-center justify-center p-0 h-full">
                                <UserPlus className="size-8" />
                            </CardContent>
                        </Card>
                    </CardContent>
                </Card>

                <Card className="rounded-md shadow">
                    <CardContent className="space-y-4">
                        <div className="flex items-center justify-between gap-2">
                            <h1 className="text-lg font-semibold">Daftar Pengguna</h1>
                        </div>
                        <DataGrid
                            dataSource={users}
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
                                width={120}
                                alignment="center"
                                cellRender={(data) => (
                                    <div className="flex justify-center gap-2">
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => openEditDialog(data.data)}
                                        >
                                            <Pencil2Icon className="h-4 w-4" />
                                            <span className="sr-only">Edit</span>
                                        </Button>
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            onClick={() => openDeleteDialog(data.data)}
                                        >
                                            <TrashIcon className="h-4 w-4" />
                                            <span className="sr-only">Delete</span>
                                        </Button>
                                    </div>
                                )}
                            />
                            <Column dataField="name" caption="Nama" />
                            <Column dataField="email" caption="Email" />
                            <Column dataField="username" caption="Username" cellRender={(data) => data.value || '-'} />
                            <Column
                                dataField="store_id"
                                caption="Toko"
                                cellRender={(data) => {
                                    const storeId = data.value;
                                    if (!storeId) return '-';
                                    const store = stores.find(s => s.id === storeId);
                                    return store ? store.name : `Toko #${storeId}`;
                                }}
                            />
                            <Column
                                dataField="role"
                                caption="Peran"
                                cellRender={(data) => (
                                    <RoleBadge role={data.value || 'user'} />
                                )}
                            />
                        </DataGrid>
                    </CardContent>
                </Card>

                {/* Create User Dialog */}
                <Dialog open={isCreateDialogOpen} onOpenChange={setIsCreateDialogOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Tambah Pengguna Baru</DialogTitle>
                            <DialogDescription>
                                Isi data pengguna baru di bawah ini.
                            </DialogDescription>
                        </DialogHeader>

                        <form onSubmit={handleCreate} className="space-y-4">
                            <div className="grid gap-2">
                                <Label htmlFor="name">Nama</Label>
                                <Input
                                    id="name"
                                    value={createData.name}
                                    onChange={(e) => setCreateData('name', e.target.value)}
                                    required
                                />
                                <InputError message={createErrors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="email">Email</Label>
                                <Input
                                    id="email"
                                    type="email"
                                    value={createData.email}
                                    onChange={(e) => setCreateData('email', e.target.value)}
                                    required
                                />
                                <InputError message={createErrors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="username">Username</Label>
                                <Input
                                    id="username"
                                    value={createData.username}
                                    onChange={(e) => setCreateData('username', e.target.value)}
                                    required
                                />
                                <InputError message={createErrors.username} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password">Password</Label>
                                <Input
                                    id="password"
                                    type="password"
                                    value={createData.password}
                                    onChange={(e) => setCreateData('password', e.target.value)}
                                    required
                                />
                                <InputError message={createErrors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="password_confirmation">Konfirmasi Password</Label>
                                <Input
                                    id="password_confirmation"
                                    type="password"
                                    value={createData.password_confirmation}
                                    onChange={(e) => setCreateData('password_confirmation', e.target.value)}
                                    required
                                />
                                <InputError message={createErrors.password_confirmation} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="role">Peran</Label>
                                <Select
                                    value={createData.role}
                                    onValueChange={(value) => setCreateData('role', value)}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pilih peran" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="super_admin">
                                            <div className="flex items-center gap-2">
                                                <RoleBadge role="super_admin" showLabel={false} size="sm" />
                                                Super Admin
                                            </div>
                                        </SelectItem>
                                        <SelectItem value="admin_gudang">
                                            <div className="flex items-center gap-2">
                                                <RoleBadge role="admin_gudang" showLabel={false} size="sm" />
                                                Admin Gudang
                                            </div>
                                        </SelectItem>
                                        <SelectItem value="admin_acc">
                                            <div className="flex items-center gap-2">
                                                <RoleBadge role="admin_acc" showLabel={false} size="sm" />
                                                Admin Keuangan
                                            </div>
                                        </SelectItem>
                                        <SelectItem value="admin_toko">
                                            <div className="flex items-center gap-2">
                                                <RoleBadge role="admin_toko" showLabel={false} size="sm" />
                                                Admin Toko
                                            </div>
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={createErrors.role} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="store_id">Toko</Label>
                                <Combobox
                                    value={createData.store_id ? String(createData.store_id) : 'null'}
                                    onChange={(v) => setCreateData('store_id', v === 'null' ? null : v)}
                                    options={stores.map(store => ({ value: String(store.id), label: store.name }))}
                                    placeholder="Pilih toko"
                                />
                                <InputError message={createErrors.store_id} />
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

                {/* Edit User Dialog */}
                <Dialog open={isEditDialogOpen} onOpenChange={setIsEditDialogOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Edit Pengguna</DialogTitle>
                            <DialogDescription>
                                Edit data pengguna di bawah ini.
                            </DialogDescription>
                        </DialogHeader>

                        <form onSubmit={handleEdit} className="space-y-4">
                            <div className="grid gap-2">
                                <Label htmlFor="edit-name">Nama</Label>
                                <Input
                                    id="edit-name"
                                    value={editData.name}
                                    onChange={(e) => setEditData('name', e.target.value)}
                                    required
                                />
                                <InputError message={editErrors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="edit-email">Email</Label>
                                <Input
                                    id="edit-email"
                                    type="email"
                                    value={editData.email}
                                    onChange={(e) => setEditData('email', e.target.value)}
                                    required
                                />
                                <InputError message={editErrors.email} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="edit-username">Username</Label>
                                <Input
                                    id="edit-username"
                                    value={editData.username}
                                    onChange={(e) => setEditData('username', e.target.value)}
                                    required
                                />
                                <InputError message={editErrors.username} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="edit-password">Password (kosongkan jika tidak ingin mengubah)</Label>
                                <Input
                                    id="edit-password"
                                    type="password"
                                    value={editData.password}
                                    onChange={(e) => setEditData('password', e.target.value)}
                                />
                                <InputError message={editErrors.password} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="edit-role">Peran</Label>
                                <Select
                                    value={editData.role}
                                    onValueChange={(value) => setEditData('role', value)}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="Pilih peran" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="super_admin">
                                            <div className="flex items-center gap-2">
                                                <RoleBadge role="super_admin" showLabel={false} size="sm" />
                                                Super Admin
                                            </div>
                                        </SelectItem>
                                        <SelectItem value="admin_gudang">
                                            <div className="flex items-center gap-2">
                                                <RoleBadge role="admin_gudang" showLabel={false} size="sm" />
                                                Admin Gudang
                                            </div>
                                        </SelectItem>
                                        <SelectItem value="admin_acc">
                                            <div className="flex items-center gap-2">
                                                <RoleBadge role="admin_acc" showLabel={false} size="sm" />
                                                Admin Keuangan
                                            </div>
                                        </SelectItem>
                                        <SelectItem value="user">
                                            <div className="flex items-center gap-2">
                                                <RoleBadge role="user" showLabel={false} size="sm" />
                                                User
                                            </div>
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={editErrors.role} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="edit-store">Toko</Label>
                                <Combobox
                                    value={editData.store_id ? String(editData.store_id) : 'null'}
                                    onChange={(v) => setEditData('store_id', v === 'null' ? null : v)}
                                    options={stores.map(store => ({ value: String(store.id), label: store.name }))}
                                    placeholder="Pilih toko"
                                />
                                <InputError message={editErrors.store_id} />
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

                {/* Delete User Dialog */}
                <Dialog open={isDeleteDialogOpen} onOpenChange={setIsDeleteDialogOpen}>
                    <DialogContent>
                        <DialogHeader>
                            <DialogTitle>Hapus Pengguna</DialogTitle>
                            <DialogDescription>
                                Apakah Anda yakin ingin menghapus pengguna ini? Tindakan ini tidak dapat dibatalkan.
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
