import { useState, useRef } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { toast } from 'sonner';
import { Trash, ImagePlus } from 'lucide-react';
import { useMutation } from '@tanstack/react-query';
import axios from 'axios';
import { ScrollArea } from '../ui/scroll-area';

interface CreateVariantDialogProps {
    productId: number;
    open: boolean;
    onClose: () => void;
    onSuccess: () => void;
}

export default function CreateVariantDialog({ productId, open, onClose, onSuccess }: CreateVariantDialogProps) {
    const [variantName, setVariantName] = useState('');
    const [ketebalan, setKetebalan] = useState('');
    const [sizes, setSizes] = useState<{ size: string; price: number | undefined }[]>([
        { size: '', price: undefined }
    ]);
    const [image, setImage] = useState<File | null>(null);
    const [previewUrl, setPreviewUrl] = useState<string | null>(null);
    const fileInputRef = useRef<HTMLInputElement>(null);

    const createVariantMutation = useMutation({
        mutationFn: async (payload: {
            name: string;
            ketebalan: string;
            sizes: { size: string; price: number | undefined }[];
            image?: File;
        }) => {
            const formData = new FormData();
            formData.append('name', payload.name);
            formData.append('ketebalan', payload.ketebalan);
            formData.append('sizes', JSON.stringify(payload.sizes));

            if (payload.image) {
                formData.append('image', payload.image);
            }

            return axios.post(`/gudang/products/${productId}/variant`, formData, {
                headers: {
                    'Content-Type': 'multipart/form-data'
                }
            });
        },
        onSuccess: () => {
            setVariantName('');
            setKetebalan('');
            setSizes([]);
            setImage(null);
            setPreviewUrl(null);
            toast.success('Varian berhasil dibuat!');
            onSuccess();
        },
        onError: (err: unknown) => {
            if (axios.isAxiosError(err)) {
                toast.error(err.response?.data?.message || 'Gagal membuat varian');
            } else {
                toast.error('Gagal membuat varian');
            }
        },
    });

    const handleAddSize = () => {
        setSizes([...sizes, { size: '', price: undefined }]);
    };

    const handleRemoveSize = (index: number) => {
        setSizes(sizes.filter((_, i) => i !== index));
    };

    const handleImageChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (file) {
            setImage(file);
            const reader = new FileReader();
            reader.onload = () => {
                setPreviewUrl(reader.result as string);
            };
            reader.readAsDataURL(file);
        }
    };

    const handleImageClick = () => {
        fileInputRef.current?.click();
    };

    const handleSubmit = () => {
        if (!variantName || sizes.length === 0) {
            toast.error('Nama varian dan ukuran harus diisi!');
            return;
        }

        createVariantMutation.mutate({
            name: variantName,
            ketebalan: ketebalan || '', // Send empty string if ketebalan is not provided
            sizes,
            image: image || undefined,
        });
    };

    return (
        <Dialog open={open} onOpenChange={onClose}>
            <DialogContent className="min-w-2xl">
                <DialogHeader>
                    <DialogTitle>Buat Varian Baru</DialogTitle>
                    <DialogDescription className='sr-only'>
                        Tambah varian baru untuk produk ini dengan ketebalan dan ukuran yang berbeda.
                    </DialogDescription>
                </DialogHeader>
                <ScrollArea className="max-h-[90vh] p-4 space-y-6">
                    <form onSubmit={(e) => {
                        e.preventDefault();
                        handleSubmit();
                    }} className="space-y-4">
                        <div className='grid gap-2'>
                            <Label htmlFor="variant-name">Nama Varian</Label>
                            <Input id="variant-name" value={variantName} onChange={(e) => setVariantName(e.target.value)} placeholder="Nama Varian" required />
                        </div>
                        <div className='grid gap-2'>
                            <Label htmlFor="ketebalan">Ketebalan (Optional)</Label>
                            <Input id="ketebalan" value={ketebalan} onChange={(e) => setKetebalan(e.target.value)} placeholder="Ketebalan (opsional)" />
                        </div>
                        <div className='grid gap-2'>
                            <Label htmlFor="image">Gambar Varian (Optional)</Label>
                            <div
                                onClick={handleImageClick}
                                className="border-2 border-dashed border-gray-300 rounded-md p-6 flex flex-col items-center justify-center cursor-pointer hover:border-gray-400 transition-colors"
                            >
                                {previewUrl ? (
                                    <div className="relative w-full">
                                        <img
                                            src={previewUrl}
                                            alt="Preview"
                                            className="max-h-40 max-w-full mx-auto rounded-md"
                                        />
                                        <Button
                                            type="button"
                                            variant="destructive"
                                            size="sm"
                                            className="absolute top-2 right-2"
                                            onClick={(e) => {
                                                e.stopPropagation();
                                                setImage(null);
                                                setPreviewUrl(null);
                                            }}
                                        >
                                            <Trash size={16} />
                                        </Button>
                                    </div>
                                ) : (
                                    <>
                                        <ImagePlus className="h-12 w-12 text-gray-400" />
                                        <p className="mt-2 text-sm text-gray-500">Klik untuk mengunggah gambar (opsional)</p>
                                    </>
                                )}
                                <Input
                                    ref={fileInputRef}
                                    id="image"
                                    type="file"
                                    accept="image/*"
                                    className="hidden"
                                    onChange={handleImageChange}
                                />
                            </div>
                        </div>
                        <div className='grid gap-4'>
                            <Label>Ukuran dan Harga</Label>
                            {sizes.map((size, index) => (
                                <div key={index} className="flex gap-2 items-center">
                                    <Input
                                        value={size.size}
                                        onChange={(e) => {
                                            const newSizes = [...sizes];
                                            newSizes[index].size = e.target.value;
                                            setSizes(newSizes);
                                        }}
                                        placeholder="Ukuran"
                                        required
                                    />
                                    <Input
                                        type="number"
                                        value={size.price}
                                        onChange={(e) => {
                                            const newSizes = [...sizes];
                                            newSizes[index].price = Number(e.target.value);
                                            setSizes(newSizes);
                                        }}
                                        placeholder="Harga"
                                        required
                                    />
                                    <Button type='button' variant="destructive" onClick={() => handleRemoveSize(index)}>
                                        <Trash/>
                                    </Button>
                                </div>
                            ))}
                            <Button variant={'outline'} type="button" onClick={handleAddSize}>Tambah Ukuran</Button>
                        </div>
                        <div className="flex justify-end gap-2 mt-8">
                            <Button variant="outline" type="button" onClick={onClose}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={createVariantMutation.status === 'pending'}>
                                {createVariantMutation.status === 'pending' ? 'Menyimpan...' : 'Simpan'}
                            </Button>
                        </div>
                    </form>
                </ScrollArea>
            </DialogContent>
        </Dialog>
    );
}
