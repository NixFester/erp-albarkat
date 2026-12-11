import { useState, useEffect } from 'react';
import { Card, CardContent } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { ChevronsUpDown, Plus, Check, X } from 'lucide-react';
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import { LogIn, LogOut } from 'lucide-react';
import { DialogDescription } from '@radix-ui/react-dialog';
import { Popover, PopoverTrigger, PopoverContent } from '@/components/ui/popover';
import { CommandDialog, Command, CommandInput, CommandList, CommandEmpty, CommandGroup, CommandItem } from '@/components/ui/command';
import { Input } from '../ui/input';
import { DatePicker } from '../ui/date-picker';
import { router, usePage } from '@inertiajs/react';
import { toast } from 'sonner';
import CreateProductDialog from './create-product-dialog';
import CreateVariantDialog from './create-variant-dialog';
import { ScrollArea } from '../ui/scroll-area';

// Types
interface Store {
    id: number;
    name: string;
}
interface ProductVariantSize {
    id: number;
    size: string;
    price: number;
    qty: number;
}
interface ProductVariant {
    id: number;
    name: string;
    ketebalan?: string;
    image?: string;
    sizes: ProductVariantSize[];
}
interface Product {
    id: number;
    name: string;
    variants: ProductVariant[];
}
interface TransferItem {
    product: Product;
    variant: ProductVariant;
    size: ProductVariantSize;
    qty: number;
}

export default function ProductTransferForm() {
    const [type, setType] = useState<'in' | 'out'>('out');
    const [targetStore, setTargetStore] = useState('');
    const [transactionDate, setTransactionDate] = useState<string>(() => {
        const d = new Date();
        d.setMinutes(d.getMinutes() - d.getTimezoneOffset());
        return d.toISOString().slice(0, 10);
    });
    // Incoming transfers (pembelian barang) only.
    const [supplierName, setSupplierName] = useState('');
    const [payments, setPayments] = useState<string[]>([]);

    const addPayment = () => setPayments((p) => [...p, '']);
    const updatePayment = (index: number, value: string) => setPayments((p) => p.map((x, i) => (i === index ? value : x)));
    const removePayment = (index: number) => setPayments((p) => p.filter((_, i) => i !== index));
    const [selected, setSelected] = useState<TransferItem[]>([]);
    const [selectedProduct, setSelectedProduct] = useState<Product | null>(null);
    const [selectedVariant, setSelectedVariant] = useState<ProductVariant | null>(null);
    const [dialogOpen, setDialogOpen] = useState(false);
    const [storePopoverOpen, setStorePopoverOpen] = useState(false);
    const [productVariantPopoverOpen, setProductVariantPopoverOpen] = useState(false);
    const [productSelectDialogOpen, setProductSelectDialogOpen] = useState(false);
    const [createProductDialogOpen, setCreateProductDialogOpen] = useState(false);
    const [createVariantDialogOpen, setCreateVariantDialogOpen] = useState(false);
    const [createSizeDialogOpen, setCreateSizeDialogOpen] = useState(false);
    const [newSize, setNewSize] = useState<{ size: string, price: string }>({ size: '', price: '' });

    const pf = new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    });

    const auth = usePage().props.auth as { user?: { role?: string } };
    const canEditStockPrice = auth?.user?.role === 'super_admin' || auth?.user?.role === 'admin_gudang';

    const queryClient = useQueryClient();

    // Fetch stores from API
    const { data: stores = [], isLoading: isLoadingStores } = useQuery({
        queryKey: ['stores'],
        queryFn: async () => {
            const res = await axios.get('/stores/json');
            return res.data;
        },
    });

    // Fetch products for select (with variants and sizes for selection)
    const { data: allProducts = [], isLoading: isLoadingAllProducts } = useQuery({
        queryKey: ['products-full'],
        queryFn: async () => {
            const res = await axios.get('/gudang/products/full');
            return res.data;
        },
    });

    const transferMutation = useMutation({
        mutationFn: async (payload: {
            type: 'in' | 'out';
            from_store_id?: number;
            to_store_id?: number;
            transaction_date?: string;
            supplier_name?: string;
            payments?: string[];
            items: {
                product_id: number;
                product_variant_id: number;
                product_variant_size_id: number;
                qty: number;
            }[];
        }) => {
            return axios.post('/gudang/transfer', payload);
        },
        onSuccess: (data) => {
            setSelected([]);
            setTargetStore('');
            setSupplierName('');
            setPayments([]);
            queryClient.invalidateQueries({ queryKey: ['products'] });

            // Show success message with transaction number if available
            const transnumber = data?.data?.transnumber;
            if (transnumber) {
                toast.success(`Transfer berhasil! No. Transaksi: ${transnumber}`);
            } else {
                toast.success('Transfer berhasil!');
            }

            router.reload();
        },
        onError: (err: unknown) => {
            if (axios.isAxiosError(err)) {
                toast.error(err.response?.data?.message || 'Gagal transfer produk');
            } else {
                toast.error('Gagal transfer produk');
            }
        },
    });

    const handleDialogClose = () => {
        setDialogOpen(false);
        setProductVariantPopoverOpen(false);
        setSelectedProduct(null);
        setSelectedVariant(null);
    };

    const handleCreateProductDialogClose = () => {
        setCreateProductDialogOpen(false);
    };

    const handleCreateVariantDialogClose = () => {
        setCreateVariantDialogOpen(false);
    };

    const onCreateProductSuccess = () => {
        queryClient.invalidateQueries({ queryKey: ['products-full'] });
        setCreateProductDialogOpen(false);
        setProductSelectDialogOpen(true)
    };

    const handleCreateVariantSuccess = () => {
        queryClient.invalidateQueries({ queryKey: ['product-detail', selectedProduct?.id] });
        setCreateVariantDialogOpen(false);
        setProductVariantPopoverOpen(true);
    };

    // Add new size mutation
    const addSizeMutation = useMutation({
        mutationFn: async (payload: { variant_id: number; size: string; price: string | number }) => {
            return axios.post('/gudang/variant-size', payload);
        },
        onSuccess: () => {
            // Reset the new size form
            setNewSize({ size: '', price: '' });
            setCreateSizeDialogOpen(false);

            // Update the product detail to include the new size
            queryClient.invalidateQueries({ queryKey: ['product-detail', selectedProduct?.id] });
            toast.success('Ukuran berhasil ditambahkan!');
        },
        onError: (err: unknown) => {
            if (axios.isAxiosError(err)) {
                toast.error(err.response?.data?.message || 'Gagal menambahkan ukuran');
            } else {
                toast.error('Gagal menambahkan ukuran');
            }
        },
    });

    const handleAddSize = () => {
        if (!selectedVariant) return;

        setCreateSizeDialogOpen(true);
    };

    const handleSizeSelect = (size: ProductVariantSize) => {
        if (selectedProduct && selectedVariant) {
            setSelected(sel => [
                ...sel,
                {
                    product: selectedProduct,
                    variant: selectedVariant,
                    size,
                    qty: 1, // Initialize qty as a number
                },
            ]);
            setDialogOpen(false); // Close the dialog
        }
    };


    const {
        data: productDetail,
        isLoading: isLoadingProductDetail,
    } = useQuery({
        queryKey: ['product-detail', selectedProduct?.id],
        queryFn: async ({ queryKey }) => {
            if (!queryKey[1]) return null;
            const res = await axios.get(`/gudang/products/${queryKey[1]}/detail`);
            return res.data; // The show method returns data under "product" key
        },
        enabled: selectedProduct != null, // Don't fetch automatically, only when triggered
    });

    // Update selectedVariant when productDetail changes (e.g., after adding a new size)
    useEffect(() => {
        if (selectedVariant && productDetail?.variants) {
            const updatedVariant = productDetail.variants.find(
                (v: ProductVariant) => v.id === selectedVariant.id
            );
            if (updatedVariant) {
                setSelectedVariant(updatedVariant);
            }
        }
    }, [productDetail, selectedVariant]);

    const handleRemoveItem = (index: number) => {
        setSelected(sel => sel.filter((_, i) => i !== index));
    };

    return (
        <>
            <Tabs value={type} onValueChange={v => setType(v as 'in' | 'out')} className='mt-6 mb-4'>
                <TabsList className="w-full flex items-center justify-center h-full gap-8">
                    <TabsTrigger value="out" className=' p-0 dark:data-[state=active]:border-primary dark:data-[state=active]:border-2 bg-card dark:bg-card dark:data-[state=active]:bg-card rounded-xl cursor-pointer'>
                        <div className='py-8 text-lg font-semibold border w-full rounded-xl'>
                            <LogOut className='inline-block mr-2 size-6' /> Barang Keluar
                        </div>
                    </TabsTrigger>
                    <TabsTrigger value="in" className=' p-0 dark:data-[state=active]:border-primary dark:data-[state=active]:border-2 bg-card dark:bg-card dark:data-[state=active]:bg-card rounded-xl cursor-pointer'>
                        <div className='py-8 text-lg font-semibold border w-full rounded-xl'>
                            <LogIn className='inline-block mr-2 size-6' /> Barang Masuk
                        </div>
                    </TabsTrigger>
                </TabsList>
            </Tabs>
            <Card>
                <CardContent className="space-y-6 p-8">
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div className="grid gap-2">
                            <Label>Tanggal Transaksi</Label>
                            <DatePicker
                                value={transactionDate}
                                onChange={setTransactionDate}
                            />
                        </div>
                    </div>

                    {type === 'out' && (
                        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div className='grid gap-2'>
                                <Label>Pilih Toko Cabang Tujuan</Label>
                                <Popover open={storePopoverOpen} onOpenChange={setStorePopoverOpen}>
                                    <PopoverTrigger asChild>
                                        <Button
                                            variant="outline"
                                            role="combobox"
                                            aria-expanded={storePopoverOpen}
                                            className="w-full justify-between hover:bg-transparent hover:text-primary"
                                        >
                                            <div className="flex gap-2 justify-start overflow-hidden">
                                                {stores.find((s: Store) => String(s.id) === targetStore)?.name || (isLoadingStores ? "Loading Toko..." : "Pilih Toko")}
                                            </div>
                                            <ChevronsUpDown className="shrink-0 opacity-50" />
                                        </Button>
                                    </PopoverTrigger>
                                    <PopoverContent className="p-0 w-96">
                                        <Command>
                                            <CommandInput placeholder="Cari Toko..." />
                                            <CommandList>
                                                <CommandEmpty className="text-sm p-2">Data tidak ditemukan</CommandEmpty>
                                                <CommandGroup>
                                                    {stores.map((store: Store) => (
                                                        <CommandItem
                                                            key={store.id}
                                                            value={store.name}
                                                            onSelect={() => {
                                                                setTargetStore(String(store.id));
                                                                setStorePopoverOpen(false);
                                                            }}
                                                        >
                                                            {store.name}
                                                            <Check
                                                                className={
                                                                    "ml-auto h-4 w-4 " +
                                                                    (targetStore === String(store.id) ? "opacity-100" : "opacity-0")
                                                                }
                                                            />
                                                        </CommandItem>
                                                    ))}
                                                </CommandGroup>
                                            </CommandList>
                                        </Command>
                                    </PopoverContent>
                                </Popover>
                            </div>
                        </div>
                    )}

                    {type === 'in' && (
                        <div className="space-y-6">
                            <div className="grid gap-2 md:max-w-md">
                                <Label>
                                    Nama Supplier <span className="font-normal text-muted-foreground">(opsional)</span>
                                </Label>
                                <Input value={supplierName} onChange={(e) => setSupplierName(e.target.value)} placeholder="Nama supplier" />
                            </div>
                            <div className="grid gap-2">
                                <Label>
                                    Pembayaran <span className="font-normal text-muted-foreground">(opsional)</span>
                                </Label>
                                {payments.map((p, index) => (
                                    <div key={index} className="flex gap-2">
                                        <Input
                                            value={p}
                                            onChange={(e) => updatePayment(index, e.target.value)}
                                            placeholder="https://... (link invoice)"
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="icon"
                                            className="shrink-0 hover:bg-destructive hover:text-destructive-foreground"
                                            onClick={() => removePayment(index)}
                                        >
                                            <X className="size-4" />
                                        </Button>
                                    </div>
                                ))}
                                <Button type="button" variant="outline" className="w-fit" onClick={addPayment}>
                                    <Plus className="mr-2 size-4" /> Tambah Pembayaran
                                </Button>
                            </div>
                        </div>
                    )}

                    <div className='grid grid-cols-1 md:grid-cols-2 gap-6'>
                        {selected.map((item, index) => (
                            <div key={index} className='flex border rounded-lg'>
                                <img
                                    src={item.variant.image || '/placeholder-image.jpg'}
                                    alt={item.variant.name}
                                    className='rounded-xl w-[200px] h-[300px] object-cover rounded-r-0'
                                    onError={(e) => {
                                        const target = e.target as HTMLImageElement;
                                        target.src = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAwIiBoZWlnaHQ9IjMwMCIgdmlld0JveD0iMCAwIDIwMCAzMDAiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+CjxyZWN0IHdpZHRoPSIyMDAiIGhlaWdodD0iMzAwIiBmaWxsPSIjRjNGNEY2Ii8+CjxwYXRoIGQ9Ik02MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MCIgZmlsbD0iIzlDQTNBRiIvPgo8dGV4dCB4PSIxMDAiIHk9IjE1MCIgZm9udC1mYW1pbHk9IkFyaWFsLCBzYW5zLXNlcmlmIiBmb250LXNpemU9IjE0IiBmaWxsPSIjNkI3MjgwIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIj5ObyBJbWFnZTwvdGV4dD4KPHN2Zz4=';
                                    }}
                                />
                                <div className='flex flex-col justify-between flex-1 p-4 h-full'>
                                    <div className="flex flex-col gap-4">
                                        <div>
                                            <div className="font-medium">{item.product.name} - {item.variant.name}{item.variant.ketebalan ? ` (${item.variant.ketebalan})` : ''}</div>
                                            <div className="text-xs text-muted-foreground">Ukuran: {item.size.size} | Harga: {pf.format(item.size.price)}</div>
                                        </div>
                                        <div className='flex items-center gap-2'>
                                            <Label className='text-sm'>Qty:</Label>
                                            <Input
                                                type="number"
                                                min={1}
                                                className="w-20 border rounded px-2 py-1 text-right"
                                                placeholder="Qty"
                                                value={item.qty.toString()} // Convert number to string for input value
                                                onChange={e => {
                                                    const val = Number(e.target.value); // Convert input value to number
                                                    setSelected(sel => sel.map((s, i) => i === index ? { ...s, qty: val } : s));
                                                }}
                                            />
                                        </div>
                                    </div>

                                    <Button
                                        variant="outline"
                                        className='hover:bg-destructive hover:text-destructive-foreground transition-colors'
                                        size="sm"
                                        onClick={() => handleRemoveItem(index)}
                                    >
                                        Hapus
                                    </Button>

                                </div>
                            </div>
                        ))}
                        <div
                            className="border-2 border-dotted border-primary rounded-xl flex flex-col items-center justify-center cursor-pointer h-[300px] w-full hover:bg-accent/30 transition gap-2"
                            onClick={() => setProductSelectDialogOpen(true)}
                        >
                            <Plus className="w-12 h-12 text-primary" />
                            <span className='text-muted-foreground'>Tambah Karpet</span>
                        </div>
                    </div>
                    <div className="flex justify-end mt-8">
                        <Button
                            disabled={
                                (type === 'out' && !targetStore) ||
                                selected.length === 0 ||
                                transferMutation.status === 'pending'
                            }
                            onClick={() => {
                                const newItems = selected.map((item) => ({
                                    product_id: item.product.id,
                                    product_variant_id: item.variant.id,
                                    product_variant_size_id: item.size.id,
                                    qty: Number(item.qty),
                                }));

                                const payload: {
                                    type: 'in' | 'out',
                                    from_store_id?: number,
                                    to_store_id?: number,
                                    transaction_date?: string,
                                    supplier_name?: string,
                                    payments?: string[],
                                    items: {
                                        product_id: number,
                                        product_variant_id: number,
                                        product_variant_size_id: number,
                                        qty: number
                                    }[]
                                } = {
                                    type,
                                    transaction_date: transactionDate,
                                    items: newItems,
                                };

                                // Outbound transfers always go to another cabang.
                                if (type === 'out') {
                                    payload.to_store_id = targetStore ? Number(targetStore) : undefined;
                                }

                                // Incoming transfers carry optional supplier + payment links (termin).
                                if (type === 'in') {
                                    if (supplierName.trim()) payload.supplier_name = supplierName.trim();
                                    const links = payments.map((p) => p.trim()).filter(Boolean);
                                    if (links.length) payload.payments = links;
                                }

                                transferMutation.mutate(payload);
                            }}
                        >
                            {transferMutation.status === 'pending' ? 'Menyimpan...' : 'Simpan'}
                        </Button>
                    </div>
                </CardContent>
            </Card>

            {/* CommandDialog for product (merk) selection, opens first */}
            <CommandDialog open={productSelectDialogOpen} onOpenChange={setProductSelectDialogOpen}>
                <CommandInput placeholder="Pilih Merk..." />
                <CommandList>
                    <CommandEmpty className="text-sm p-2">
                        {isLoadingAllProducts ? 'Loading Data Merk...' : (type === 'in' && canEditStockPrice) ? (
                            <Button
                                variant="outline"
                                className='w-full mb-2'
                                onClick={() => {
                                    setProductSelectDialogOpen(false);
                                    setCreateProductDialogOpen(true);
                                }}
                            >
                                <Plus /> Buat Merk Baru
                            </Button>
                        ) : 'Tidak ada merk ditemukan'}
                    </CommandEmpty>
                    <CommandGroup>
                        {
                            type === 'in' && canEditStockPrice && !isLoadingAllProducts &&
                            <Button
                                variant="outline"
                                className='w-full mb-2'
                                onClick={() => {
                                    setProductSelectDialogOpen(false);
                                    setCreateProductDialogOpen(true);
                                }}
                            >
                                <Plus /> Buat Merk Baru
                            </Button>
                        }
                        {!isLoadingAllProducts && allProducts.map((product: Product) => (
                            <CommandItem
                                key={product.id}
                                value={product.name}
                                onSelect={() => {
                                    setSelectedProduct(product);
                                    setSelectedVariant(null);
                                    setProductSelectDialogOpen(false);
                                    setDialogOpen(true);
                                }}
                            >
                                {product.name}
                                <Check
                                    className={
                                        "ml-auto h-4 w-4 " +
                                        (selectedProduct && selectedProduct.id === product.id ? "opacity-100" : "opacity-0")
                                    }
                                />
                            </CommandItem>
                        ))}
                    </CommandGroup>
                </CommandList>
            </CommandDialog>

            <CreateProductDialog
                open={createProductDialogOpen}
                onClose={handleCreateProductDialogClose}
                onSuccessCreate={onCreateProductSuccess}
            />


            {/* Dialog for variant/size selection, only opens after product is selected */}
            <Dialog open={dialogOpen} onOpenChange={open => {
                if (!open) handleDialogClose();
            }}>
                <DialogContent className="min-w-2xl">
                    <DialogHeader>
                        <DialogTitle>Karpet: {selectedProduct?.name}</DialogTitle>
                        <DialogDescription className="sr-only">Pilih varian dan ukuran yang ingin ditransfer</DialogDescription>
                    </DialogHeader>
                    <ScrollArea className="max-h-[90vh] p-4 space-y-6">
                        {/* Step 2: Select Variant */}
                        {
                            isLoadingProductDetail && (
                                <div className="text-sm text-muted-foreground">Memuat varian produk...</div>
                            )
                        }
                        {selectedProduct && Array.isArray(productDetail?.variants) && (
                            <div className="mb-6 max-w-md">
                                <Label>Pilih Varian</Label>
                                <Button
                                    variant="outline"
                                    className="w-full justify-between hover:bg-transparent hover:text-primary"
                                    onClick={() => setProductVariantPopoverOpen(true)}
                                >
                                    <div className="flex gap-2 justify-start overflow-hidden">
                                        {selectedVariant ? (
                                            <>
                                                {selectedVariant.ketebalan ? `${selectedVariant.name} (${selectedVariant.ketebalan})` : selectedVariant.name}
                                            </>
                                        ) : "Pilih Varian"}
                                    </div>
                                    <ChevronsUpDown className="shrink-0 opacity-50" />
                                </Button>
                                {selectedVariant && (
                                    <div className='space-y-2 mt-4'>
                                        <p className='text-sm text-muted-foreground'>Preview Varian: </p>
                                        <img
                                            src={selectedVariant.image || '/placeholder-image.jpg'}
                                            alt={selectedVariant.name}
                                            className="rounded-xl w-[200px] h-[300px] object-cover mr-2"
                                            onError={(e) => {
                                                const target = e.target as HTMLImageElement;
                                                target.src = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMjAwIiBoZWlnaHQ9IjMwMCIgdmlld0JveD0iMCAwIDIwMCAzMDAiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+CjxyZWN0IHdpZHRoPSIyMDAiIGhlaWdodD0iMzAwIiBmaWxsPSIjRjNGNEY2Ii8+CjxwYXRoIGQ9Ik02MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MEw2MCA5MCIgZmlsbD0iIzlDQTNBRiIvPgo8dGV4dCB4PSIxMDAiIHk9IjE1MCIgZm9udC1mYW1pbHk9IkFyaWFsLCBzYW5zLXNlcmlmIiBmb250LXNpemU9IjE0IiBmaWxsPSIjNkI3MjgwIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIj5ObyBJbWFnZTwvdGV4dD4KPHN2Zz4=';
                                            }}
                                        />
                                    </div>
                                )}
                                <CommandDialog open={productVariantPopoverOpen} onOpenChange={setProductVariantPopoverOpen} className='min-w-[50vw]'>
                                    <CommandInput placeholder="Cari Varian..." />
                                    <CommandList>
                                        <CommandEmpty className="text-sm p-2">
                                            {
                                                (type === 'in' && canEditStockPrice) ? (
                                                    <Button
                                                        variant="outline"
                                                        className='w-full mb-2'
                                                        onClick={() => {
                                                            setProductVariantPopoverOpen(false);
                                                            setCreateVariantDialogOpen(true);
                                                        }}
                                                    >
                                                        <Plus /> Buat Varian Baru
                                                    </Button>
                                                ) : 'Tidak ada varian ditemukan'
                                            }
                                        </CommandEmpty>
                                        <CommandGroup>
                                            {
                                                type === 'in' && canEditStockPrice && productDetail?.variants.length > 0 &&
                                                <Button
                                                    variant="outline"
                                                    className='w-full mb-2'
                                                    onClick={() => {
                                                        setProductVariantPopoverOpen(false);
                                                        setCreateVariantDialogOpen(true);
                                                    }}
                                                >
                                                    <Plus /> Buat Varian Baru
                                                </Button>
                                            }
                                            {productDetail?.variants && productDetail?.variants.map((variant: ProductVariant) => (
                                                <CommandItem
                                                    key={variant.id}
                                                    value={variant.name}
                                                    onSelect={() => {
                                                        setSelectedVariant(variant);
                                                        setProductVariantPopoverOpen(false);
                                                    }}
                                                >
                                                    <img
                                                        src={variant.image || '/placeholder-image.jpg'}
                                                        alt={variant.name}
                                                        className="rounded-xl w-[100px] h-[150px] object-cover mr-2"
                                                        onError={(e) => {
                                                            const target = e.target as HTMLImageElement;
                                                            target.src = 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMTAwIiBoZWlnaHQ9IjE1MCIgdmlld0JveD0iMCAwIDEwMCAxNTAiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+CjxyZWN0IHdpZHRoPSIxMDAiIGhlaWdodD0iMTUwIiBmaWxsPSIjRjNGNEY2Ii8+Cjx0ZXh0IHg9IjUwIiB5PSI3NSIgZm9udC1mYW1pbHk9IkFyaWFsLCBzYW5zLXNlcmlmIiBmb250LXNpemU9IjEwIiBmaWxsPSIjNkI3MjgwIiB0ZXh0LWFuY2hvcj0ibWlkZGxlIj5ObyBJbWFnZTwvdGV4dD4KPHN2Zz4=';
                                                        }}
                                                    />
                                                    {variant.ketebalan ? `${variant.name} (${variant.ketebalan})` : variant.name}
                                                    <Check
                                                        className={
                                                            "ml-auto h-4 w-4 " +
                                                            (selectedVariant && selectedVariant.id === variant.id ? "opacity-100" : "opacity-0")
                                                        }
                                                    />
                                                </CommandItem>
                                            ))}
                                        </CommandGroup>
                                    </CommandList>
                                </CommandDialog>
                            </div>
                        )}
                        <CreateVariantDialog
                            productId={selectedProduct?.id || 0}
                            open={createVariantDialogOpen}
                            onClose={handleCreateVariantDialogClose}
                            onSuccess={handleCreateVariantSuccess}
                        />
                        {/* Step 3: Select Sizes and Input Qty */}
                        {selectedVariant && (
                            selectedVariant && Array.isArray(selectedVariant.sizes) && (
                                <div className="mb-6 max-w-2xl">
                                    <Label>Pilih Ukuran & Jumlah</Label>
                                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mt-2 items-center">
                                        {selectedVariant.sizes.map((size: { id: number; size: string; price: number; qty: number }) => (
                                            <div key={size.id} className="flex items-center gap-2 border rounded-lg p-2">
                                                <div className="flex-1">
                                                    <div className="font-medium">{size.size}</div>
                                                    <div className="text-xs text-muted-foreground">Stok: {size.qty} | Harga: {pf.format(size.price)}</div>
                                                </div>
                                                <Button
                                                    disabled={type == 'out' && size.qty <= 0}
                                                    size={'sm'}
                                                    className='text-sm'
                                                    onClick={() => handleSizeSelect(size)}
                                                >Pilih</Button>
                                            </div>
                                        ))}
                                    </div>
                                    {
                                        type === 'in' && canEditStockPrice && (
                                            <div className="mt-4">
                                                <Button className='w-full' variant={'outline'} onClick={handleAddSize}>
                                                    <Plus className='mr-2' />
                                                    Tambah Ukuran Baru
                                                </Button>
                                            </div>
                                        )
                                    }
                                </div>
                            )
                        )}
                        {/* Dialog Actions */}
                        <div className="flex justify-end gap-2 mt-8">
                            <Button
                                variant="outline"
                                onClick={handleDialogClose}
                            >
                                Batal
                            </Button>
                        </div>
                    </ScrollArea>
                </DialogContent>
            </Dialog>

            {/* Dialog for adding new size */}
            <Dialog open={createSizeDialogOpen} onOpenChange={setCreateSizeDialogOpen}>
                <DialogContent className="sm:max-w-[425px]">
                    <DialogHeader className='sr-only'>
                        <DialogTitle>Tambah Ukuran Baru</DialogTitle>
                        <DialogDescription>
                            Tambahkan ukuran baru untuk varian {selectedVariant?.name}
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (!selectedVariant) return;

                            addSizeMutation.mutate({
                                variant_id: selectedVariant.id,
                                size: newSize.size,
                                price: parseFloat(newSize.price) || 0,
                            });
                        }}
                    >
                        <div className="grid gap-4 py-4">
                            <div className="grid grid-cols-4 items-center gap-4">
                                <Label htmlFor="size" className="text-right">
                                    Ukuran
                                </Label>
                                <Input
                                    id="size"
                                    name="size"
                                    className="col-span-3"
                                    value={newSize.size}
                                    onChange={(e) => setNewSize(prev => ({ ...prev, size: e.target.value }))}
                                    placeholder="e.g. 200x300"
                                    required
                                />
                            </div>
                            <div className="grid grid-cols-4 items-center gap-4">
                                <Label htmlFor="price" className="text-right">
                                    Harga
                                </Label>
                                <Input
                                    id="price"
                                    name="price"
                                    type="number"
                                    className="col-span-3"
                                    value={newSize.price}
                                    onChange={(e) => setNewSize(prev => ({ ...prev, price: e.target.value }))}
                                    placeholder="e.g. 150000"
                                    required
                                />
                            </div>
                        </div>
                        <div className="flex justify-end space-x-2">
                            <Button type="button" variant="outline" onClick={() => setCreateSizeDialogOpen(false)}>
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                disabled={addSizeMutation.status === 'pending' || !newSize.size || !newSize.price}
                            >
                                {addSizeMutation.status === 'pending' ? 'Menyimpan...' : 'Simpan'}
                            </Button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
