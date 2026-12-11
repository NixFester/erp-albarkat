import { useState, FormEvent } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { toast } from 'sonner';
import { useMutation } from '@tanstack/react-query';
import axios from 'axios';
import { ScrollArea } from '../ui/scroll-area';

interface CreateProductDialogProps {
    open: boolean;
    onClose: () => void;
    onSuccessCreate: () => void;
}

export default function CreateProductDialog({ open, onClose, onSuccessCreate }: CreateProductDialogProps) {
    const [name, setName] = useState('');

    const createNewProductMutation = useMutation({
        mutationFn: async (payload: {
            name: string;
            variants: {
                name: string;
                ketebalan: string;
                sizes: {
                    size: string;
                    price: number;
                }[];
            }[];
        }) => {
            return axios.post('/gudang/products', payload);
        },
        onSuccess: () => {
            setName('');
            toast.success('Merk berhasil dibuat!');
            onSuccessCreate()
        },
        onError: (err: unknown) => {
            if (axios.isAxiosError(err)) {
                toast.error(err.response?.data?.message || 'Gagal membuat merk');
            } else {
                toast.error('Gagal membuat merk');
            }
        },
    });

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        createNewProductMutation.mutate({
            name,
            variants: [],
        });
    };

    return (
        <Dialog open={open} onOpenChange={onClose}>
            <DialogContent className="min-w-2xl">
                <DialogHeader className='sr-only'>
                    <DialogTitle>Buat Merk Baru</DialogTitle>
                    <DialogDescription className='sr-only'>Form untuk membuat merk baru</DialogDescription>
                </DialogHeader>
                <ScrollArea className="max-h-[90vh] p-4 space-y-6">
                    <form onSubmit={handleSubmit} className="grid gap-2">
                        <div>
                            <Label htmlFor='name-merk'>Nama Merk</Label>
                            <Input id='name-merk' value={name} onChange={(e) => setName(e.target.value)} placeholder="Nama Merk" required />
                        </div>
                        <div className="flex justify-end gap-2 mt-2">
                            <Button variant="outline" type="button" onClick={onClose}>
                                Batal
                            </Button>
                            <Button type="submit" disabled={createNewProductMutation.status === 'pending'}>
                                {createNewProductMutation.status === 'pending' ? 'Menyimpan...' : 'Simpan'}
                            </Button>
                        </div>
                    </form>
                </ScrollArea>
            </DialogContent>
        </Dialog>
    );
}
