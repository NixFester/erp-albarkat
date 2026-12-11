import { useState, useEffect } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Checkbox } from '@/components/ui/checkbox';
import { HtmlEditor, Toolbar, Item } from 'devextreme-react/html-editor';
import { TrashIcon } from '@phosphor-icons/react';
import { router } from '@inertiajs/react';

interface Announcement {
    id: number;
    title: string;
    content: string;
    is_active: boolean;
    created_at: string;
    updated_at: string;
    creator: {
        id: number;
        name: string;
    };
    updater?: {
        id: number;
        name: string;
    };
}

interface AnnouncementManagementProps {
    announcements: Announcement[];
}

export default function AnnouncementManagement({ announcements }: AnnouncementManagementProps) {
    const [formData, setFormData] = useState({
        title: '',
        content: '',
        is_active: true,
    });
    const [loading, setLoading] = useState(false);
    const [deleteLoading, setDeleteLoading] = useState(false);

    // Get the single announcement (since only one is allowed)
    const existingAnnouncement = announcements.length > 0 ? announcements[0] : null;

    // Load existing announcement data into form when component mounts
    useEffect(() => {
        if (existingAnnouncement) {
            setFormData({
                title: existingAnnouncement.title,
                content: existingAnnouncement.content,
                is_active: existingAnnouncement.is_active,
            });
        } else {
            // Reset form when no announcement exists
            setFormData({
                title: '',
                content: '',
                is_active: true,
            });
        }
    }, [existingAnnouncement]);

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setLoading(true);

        try {
            const url = existingAnnouncement
                ? route('announcements.update', existingAnnouncement.id)
                : route('announcements.store');

            const method = existingAnnouncement ? 'PUT' : 'POST';

            await fetch(url, {
                method,
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '',
                },
                body: JSON.stringify(formData),
            });

            router.reload();
        } catch (error) {
            console.error('Error saving announcement:', error);
        } finally {
            setLoading(false);
        }
    };

    const handleDelete = async () => {
        if (!existingAnnouncement) return;
        if (!confirm('Apakah Anda yakin ingin menghapus pengumuman ini?')) return;

        setDeleteLoading(true);
        try {
            await fetch(route('announcements.destroy', existingAnnouncement.id), {
                method: 'DELETE',
                headers: {
                    'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '',
                },
            });
            router.reload();
        } catch (error) {
            console.error('Error deleting announcement:', error);
        } finally {
            setDeleteLoading(false);
        }
    };

    const formatDate = (dateString: string) => {
        return new Intl.DateTimeFormat('id-ID', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        }).format(new Date(dateString));
    };

    return (
        <Card>
            <CardHeader className="flex flex-row items-center justify-between">
                <div>
                    <CardTitle>Manajemen Pengumuman</CardTitle>
                    {existingAnnouncement && (
                        <p className="text-sm text-gray-600 mt-1">
                            {existingAnnouncement.updated_at !== existingAnnouncement.created_at && (
                                <span>Diperbarui: {formatDate(existingAnnouncement.updated_at)}</span>
                            )}
                        </p>
                    )}
                </div>
                {existingAnnouncement && (
                    <Button
                        variant="destructive"
                        size="sm"
                        onClick={handleDelete}
                        disabled={deleteLoading}
                    >
                        {deleteLoading ? (
                            <div className="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent mr-2" />
                        ) : (
                            <TrashIcon className="h-4 w-4 mr-2" />
                        )}
                        Hapus Pengumuman
                    </Button>
                )}
            </CardHeader>
            <CardContent>
                <form onSubmit={handleSubmit} className="space-y-6" key={existingAnnouncement?.id || 'new'}>
                    <div>
                        <Label htmlFor="title">Judul Pengumuman</Label>
                        <Input
                            id="title"
                            value={formData.title}
                            onChange={(e) => setFormData({ ...formData, title: e.target.value })}
                            placeholder="Masukkan judul pengumuman"
                            required
                            className="mt-1"
                        />
                    </div>

                    <div>
                        <Label htmlFor="content">Konten Pengumuman</Label>
                        <div className="mt-2 border rounded-md" style={{ height: '400px' }}>
                            <HtmlEditor
                                value={formData.content}
                                onValueChanged={(e) => setFormData({ ...formData, content: e.value })}
                                height="100%"
                            >
                                <Toolbar>
                                    <Item name="undo" />
                                    <Item name="redo" />
                                    <Item name="separator" />
                                    <Item name="bold" />
                                    <Item name="italic" />
                                    <Item name="underline" />
                                    <Item name="separator" />
                                    <Item name="alignLeft" />
                                    <Item name="alignCenter" />
                                    <Item name="alignRight" />
                                    <Item name="separator" />
                                    <Item name="orderedList" />
                                    <Item name="bulletList" />
                                    <Item name="separator" />
                                    <Item name="header" />
                                    <Item name="color" />
                                    <Item name="background" />
                                    <Item name="separator" />
                                    <Item name="link" />
                                </Toolbar>
                            </HtmlEditor>
                        </div>
                    </div>

                    <div className="flex items-center space-x-2">
                        <Checkbox
                            id="is_active"
                            checked={formData.is_active}
                            onCheckedChange={(checked) =>
                                setFormData({ ...formData, is_active: checked as boolean })
                            }
                        />
                        <Label htmlFor="is_active" className="text-sm">
                            Tampilkan pengumuman
                        </Label>
                    </div>

                    <div className="flex justify-end">
                        <Button type="submit" disabled={loading} size="lg">
                            {loading ? (
                                <>
                                    <div className="h-4 w-4 animate-spin rounded-full border-2 border-white border-t-transparent mr-2" />
                                    Menyimpan...
                                </>
                            ) : (
                                existingAnnouncement ? 'Perbarui Pengumuman' : 'Buat Pengumuman'
                            )}
                        </Button>
                    </div>
                </form>

                {!existingAnnouncement && (
                    <div className="mt-6 p-4 bg-blue-50 border border-blue-200 rounded-md">
                        <p className="text-sm text-blue-800">
                            <strong>Info:</strong> Anda dapat membuat satu pengumuman yang akan ditampilkan kepada semua pengguna sistem.
                            Pengumuman akan muncul di halaman utama dan dapat disembunyikan sementara oleh pengguna.
                        </p>
                    </div>
                )}
            </CardContent>
        </Card>
    );
}
