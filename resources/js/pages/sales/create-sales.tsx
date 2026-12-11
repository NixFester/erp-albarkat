import { useState, useEffect } from 'react';
import { Head, useForm, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { DatePicker } from '@/components/ui/date-picker';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
// import { Separator } from '@/components/ui/separator';
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog';
import { formatCurrency } from '@/lib/utils';
import { PlusIcon, TrashIcon } from 'lucide-react';
import ProductSelectModal from '@/components/Sales/product-select-modal';
import InputError from '@/components/input-error';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';

interface Store {
    id: number;
    name: string;
}

interface ProductVariantSize {
    id: number;
    size: string;
    price: number;
    inventory?: {
        qty: number;
    };
}

interface ProductVariant {
    id: number;
    name: string;
    sizes: ProductVariantSize[];
}

interface Product {
    id: number;
    name: string;
    code: string;
    variants: ProductVariant[];
}

interface PaymentMethod {
    id: number;
    name: string;
}

interface PaymentDescription {
    id: number;
    name: string;
}

interface InvoiceItem {
    product_id: number;
    product_variant_id: number;
    product_variant_size_id: number;
    qty: number;
    price: number;
    originalPrice: number;
    subtotal: number;
    product_name: string;
    variant_name: string;
    size: string;
    max_qty?: number;
    notes?: string;
}

interface Payment {
    payment_method_id: string;
    amount: number;
    reference_number: string;
    notes: string;
}

export interface Props {
    stores: Store[];
    paymentMethods: PaymentMethod[];
    paymentDescriptions?: PaymentDescription[];
}

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Penjualan',
        href: '#',
    },
    {
        title: 'Invoices',
    href: '/sales',
    },
    {
        title: 'Buat Invoice',
        href: '/sales/create',
    }
];

export function CreateSalesForm({ stores, paymentMethods, paymentDescriptions = [] }: Props) {
    const [items, setItems] = useState<InvoiceItem[]>([]);
    const [payments, setPayments] = useState<Payment[]>([
        { payment_method_id: "1", amount: 0, reference_number: "", notes: "" }
    ]);
    const [products, setProducts] = useState<Product[]>([]);
    const [totalAmount, setTotalAmount] = useState<number>(0);
    const [isSubmitting, setIsSubmitting] = useState<boolean>(false);
    const [alertDialog, setAlertDialog] = useState<{ open: boolean; title: string; description?: string; confirm?: boolean; onConfirm?: () => void }>({ open: false, title: '', description: '', confirm: false });

    const [remarks, setRemarks] = useState<string>("");

    const showAlertDialog = (title: string, description?: string) => {
        setAlertDialog({ open: true, title, description, confirm: false });
    };

    const showConfirmDialog = (title: string, description: string, onConfirm: () => void) => {
        setAlertDialog({ open: true, title, description, confirm: true, onConfirm });
    };

    // Local (not UTC) YYYY-MM-DD for the default transaction date.
    const todayLocal = () => {
        const d = new Date();
        d.setMinutes(d.getMinutes() - d.getTimezoneOffset());
        return d.toISOString().slice(0, 10);
    };

    // Define form data type
    type FormData = {
        customer_name: string;
        customer_phone: string;
        customer_address: string;
        notes: string;
        from_store_id: string;
        transaction_date: string;
    };

    const { data, setData, processing, errors } = useForm<FormData>({
        customer_name: "",
        customer_phone: "",
        customer_address: "",
        notes: "",
        from_store_id: stores.length > 0 ? String(stores[0].id) : "",
        transaction_date: todayLocal(),
    });

    useEffect(() => {
        // Calculate total amount whenever items change
        const itemsTotal = items.reduce((sum, item) => sum + (item.qty * item.price), 0);
        setTotalAmount(itemsTotal);
    }, [items]);

    useEffect(() => {
        if (data.from_store_id) {
            // Fetch products for selected store
            fetch(route('sales.products', { store_id: data.from_store_id }))
                .then(res => res.json())
                .then(data => setProducts(data))
                .catch(error => console.error('Error fetching products:', error));
        }
    }, [data.from_store_id]);

    const addItem = (productId: number, variantId: number, sizeId: number, quantity = 1) => {
        // Find product, variant and size information
        const product = products.find(p => p.id === productId);
        if (!product) return;

        const variant = product.variants.find(v => v.id === variantId);
        if (!variant) return;

        const size = variant.sizes.find(s => s.id === sizeId);
        if (!size) return;

        // Check inventory
        const inventory = size.inventory;
        if (!inventory || inventory.qty < quantity) {
            showAlertDialog('Stock tidak cukup', `Tersedia: ${inventory ? inventory.qty : 0}`);
            return;
        }

        // Check if we already have this item
        const existingItemIndex = items.findIndex(item =>
            item.product_id === productId &&
            item.product_variant_id === variantId &&
            item.product_variant_size_id === sizeId
        );

        if (existingItemIndex >= 0) {
            // Update existing item
            const newItems = [...items];
            const newQty = newItems[existingItemIndex].qty + quantity;

            // Check if new quantity exceeds stock
            if (inventory.qty < newQty) {
                showAlertDialog('Qty melebihi stok', `Total qty (${newQty}) > stok tersedia (${inventory.qty})`);
                return;
            }

            newItems[existingItemIndex].qty = newQty;
            newItems[existingItemIndex].subtotal = newItems[existingItemIndex].qty * newItems[existingItemIndex].price;
            setItems(newItems);
        } else {
            // Add new item
            const newItem = {
                product_id: productId,
                product_variant_id: variantId,
                product_variant_size_id: sizeId,
                qty: quantity,
                price: size.price || 0,
                originalPrice: size.price || 0,
                subtotal: quantity * (size.price || 0),
                product_name: product.name,
                variant_name: variant.name,
                size: size.size,
                max_qty: inventory ? inventory.qty : 0
            };
            setItems([...items, newItem]);
        }
    };

    const removeItem = (index: number) => {
        const newItems = [...items];
        newItems.splice(index, 1);
        setItems(newItems);
    };

    // Removed unused add/remove payment method helpers to keep the component lean

    const updatePayment = (index: number, field: keyof Payment, value: string | number) => {
        const newPayments = [...payments];
        // Handle the type correctly based on the field
        if (field === 'amount') {
            newPayments[index][field] = Number(value);
        } else {
            newPayments[index][field] = String(value);
        }
        setPayments(newPayments);
    };

    const startSubmit = (finalPayments: Payment[], kembalian = 0) => {
        // Set submitting state
        setIsSubmitting(true);

        console.log('Submitting form with items:', items);
        console.log('Submitting form with payments:', finalPayments);
        if (kembalian > 0) {
            console.log('Kembalian:', kembalian);
        }

        // Ensure the selected payment description (remarks) is saved into the first payment's notes
        const paymentsWithNotes = (finalPayments || []).map((p, idx) => ({
            ...p,
            notes: p.notes || (idx === 0 && remarks ? remarks : p.notes)
        }));

        router.post(route('sales.store'), {
            customer_name: data.customer_name,
            customer_phone: data.customer_phone,
            customer_address: data.customer_address,
            notes: data.notes,
            from_store_id: data.from_store_id,
            transaction_date: data.transaction_date,
            items: items,
            payments: paymentsWithNotes
            // eslint-disable-next-line @typescript-eslint/no-explicit-any
        } as any, {
            onSuccess: () => {
                setItems([]);
                setPayments([{ payment_method_id: "1", amount: 0, reference_number: "", notes: "" }]);
                setIsSubmitting(false);
            },
            onError: (errors: Record<string, string>) => {
                console.error('Submission errors:', errors);
                if (errors.items) {
                    showAlertDialog('Error dengan items', String(errors.items));
                }
                setIsSubmitting(false);
            },
            onFinish: () => {
                setIsSubmitting(false);
            }
        });
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        // Prevent double submission
        if (isSubmitting || processing) {
            return;
        }

        // Basic validation
        if (!data.customer_name.trim()) {
            showAlertDialog('Validasi Gagal', 'Nama Pelanggan harus diisi');
            return;
        }

        // Conditional validation based on payment description
        const isLunas = remarks === 'Lunas';
        if (!isLunas) {
            if (!data.customer_phone.trim()) {
                showAlertDialog('Validasi Gagal', 'No. WA harus diisi untuk pembayaran DP atau Angsuran');
                return;
            }
            if (!data.customer_address.trim()) {
                showAlertDialog('Validasi Gagal', 'Alamat harus diisi untuk pembayaran selain Lunas');
                return;
            }
        }

        if (items.length === 0) {
            showAlertDialog('Validasi Gagal', 'Invoice harus memiliki minimal satu item');
            return;
        }

        // Check if any payment amount is invalid
        const totalPaymentAmount = payments.reduce((sum, payment) => sum + Number(payment.amount || 0), 0);
        const paymentValidation = payments.every(payment => {
            return !isNaN(payment.amount) && Number(payment.amount) >= 0;
        });

        if (!paymentValidation) {
            showAlertDialog('Validasi Gagal', 'Jumlah pembayaran tidak valid');
            return;
        }

        // If Lunas is selected, payment amount must be >= total amount
        if (isLunas && totalPaymentAmount < totalAmount) {
            showAlertDialog('Validasi Gagal', `Untuk pembayaran Lunas, jumlah bayar (${formatCurrency(totalPaymentAmount)}) harus lebih dari atau sama dengan total harga (${formatCurrency(totalAmount)})`);
            return;
        }

        // Handle overpayment - calculate change
        // Overpayment confirmation
        if (totalPaymentAmount > totalAmount) {
            const kembalian = totalPaymentAmount - totalAmount;
            showConfirmDialog(
                'Kelebihan Pembayaran',
                `Total pembayaran (${formatCurrency(totalPaymentAmount)}) melebihi total invoice (${formatCurrency(totalAmount)}). Kembalian: ${formatCurrency(kembalian)}. Lanjutkan?`,
                () => {
                    const adjusted = [...payments];
                    const lastPaymentIndex = adjusted.length - 1;
                    if (lastPaymentIndex >= 0) {
                        adjusted[lastPaymentIndex].amount = adjusted[lastPaymentIndex].amount - kembalian;
                    }
                    startSubmit(adjusted, kembalian);
                }
            );
            return;
        }

        // Confirm if no payment is added
    if (totalPaymentAmount <= 0) {
            showConfirmDialog(
                'Tanpa Pembayaran',
                'Tidak ada pembayaran yang ditambahkan. Invoice akan disimpan sebagai belum dibayar. Lanjutkan?',
        // Send no payments so backend won't create zero-amount payment records
        () => startSubmit([])
            );
            return;
        }

        // Proceed normally
        startSubmit(payments);
    };

    return (
        <>
            <Head title="Buat Invoice Baru" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl overflow-x-auto">
                <form onSubmit={handleSubmit}>
                    <div className="grid grid-cols-1 gap-6">
                        {/* Customer Details */}
                        <Card className="lg:col-span-1">
                            <CardHeader>
                                <CardTitle>Data Pembeli</CardTitle>
                                <CardDescription>Informasi data pelanggan untuk penjualan</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                <div className="grid w-full items-center gap-2 md:max-w-xs">
                                    <Label htmlFor="transaction_date">Tanggal Transaksi</Label>
                                    <DatePicker
                                        id="transaction_date"
                                        value={data.transaction_date}
                                        onChange={value => setData('transaction_date', value)}
                                    />
                                    <InputError message={errors.transaction_date} />
                                </div>
                                <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                                    {/* Left column: Nama & No. WA stacked */}
                                    <div className="space-y-5">
                                        <div className="grid w-full items-center gap-2">
                                            <Label htmlFor="customer_name">Nama</Label>
                                            <Input
                                                id="customer_name"
                                                value={data.customer_name}
                                                onChange={e => setData('customer_name', e.target.value)}
                                                placeholder="Nama pelanggan"
                                            />
                                            <InputError message={errors.customer_name} />
                                        </div>
                                        <div className="grid w-full items-center gap-2">
                                            <Label htmlFor="customer_phone">No. WA</Label>
                                            <Input
                                                id="customer_phone"
                                                value={data.customer_phone}
                                                onChange={e => setData('customer_phone', e.target.value)}
                                                placeholder="Nomor WhatsApp"
                                            />
                                            <InputError message={errors.customer_phone} />
                                        </div>
                                    </div>
                                    {/* Right column: Alamat aligned with top */}
                                    <div className="grid w-full items-start gap-2">
                                        <Label htmlFor="customer_address">Alamat</Label>
                                        <Textarea
                                            id="customer_address"
                                            value={data.customer_address}
                                            onChange={e => setData('customer_address', e.target.value)}
                                            placeholder="Alamat pelanggan"
                                            className="min-h-32"
                                        />
                                        <InputError message={errors.customer_address} />
                                    </div>
                                </div>
                            </CardContent>
                        </Card>

                        {/* Detail Order */}
                        <Card>
                            <CardHeader>
                                <CardTitle>Detail Order</CardTitle>
                                <CardDescription>Daftar produk dalam invoice</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <div className="divide-y">
                                    {/* Header row */}
                                    <div className="grid grid-cols-7 gap-2 px-3 py-2 text-xs font-medium text-muted-foreground">
                                        <div className="col-span-2">Produk</div>
                                        <div className="col-span-1 text-right">Qty</div>
                                        <div className="col-span-1">Harga Jual</div>
                                        <div className="col-span-1 text-right">Subtotal</div>
                                        <div className="col-span-1">Catatan</div>
                                        <div className="col-span-1 text-right">Aksi</div>
                                    </div>
                                    { items.length === 0 && (
                                        <div className="grid grid-cols-7 gap-2 px-3 py-6 items-center">
                                            <div className="col-span-7 text-center space-x-2">
                                                <span className='text-muted-foreground text-sm'>Belum ada produk</span>
                                            </div>
                                        </div>
                                    )}
                                    {items.map((it, idx) => (
                                        <div key={`${it.product_id}-${it.product_variant_id}-${it.product_variant_size_id}`} className="grid grid-cols-7 gap-2 px-3 py-2 items-center">
                                            <div className="col-span-2 space-x-2">
                                                <span className='text-muted-foreground'>{it.product_name}</span> <span>-</span>
                                                <span>{it.variant_name}</span> <span>-</span>
                                                <span className='text-xs'>{it.size}</span></div>
                                            <div className="col-span-1 text-right">{it.qty}</div>
                        <div className="col-span-1">
                                                <Input
                                                    type="number"
                            min={it.originalPrice}
                                                    step={0.01}
                                                    value={it.price}
                                                    onChange={(e) => {
                                                        const val = Number(e.target.value || 0);
                                                        const updated = [...items];
                                                        updated[idx] = { ...updated[idx], price: val, subtotal: val * updated[idx].qty };
                                                        setItems(updated);
                                                    }}
                                                />
                                            </div>
                                            <div className="col-span-1 text-right font-medium">{formatCurrency(it.qty * it.price)}</div>
                                            <div className="col-span-1">
                                                <Input
                                                    placeholder="Catatan item"
                                                    value={it.notes ?? ''}
                                                    onChange={(e) => {
                                                        const updated = [...items];
                                                        updated[idx] = { ...updated[idx], notes: e.target.value };
                                                        setItems(updated);
                                                    }}
                                                />
                                            </div>
                                            <div className="col-span-1 flex justify-end">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() => removeItem(idx)}
                                                    title="Hapus"
                                                >
                                                    <TrashIcon className="h-4 w-4 text-red-500" />
                                                </Button>
                                            </div>
                                        </div>
                                    ))}
                                    <ProductSelectModal
                                        storeId={data.from_store_id}
                                        onProductSelect={(productId: number, variantId: number, sizeId: number, qty: number) => {
                                            addItem(productId, variantId, sizeId, qty);
                                        }}
                                        trigger={
                                            <button
                                                type="button"
                                                className="w-full h-12 my-4 flex items-center justify-center border-2 border-dashed bg-primary/5 border-primary text-primary-foreground hover:bg-primary transition-all rounded-xl"
                                                disabled={!data.from_store_id}
                                                title={data.from_store_id ? 'Tambah item' : 'Gudang tidak tersedia'}
                                            >
                                                <PlusIcon className="h-6 w-6 mr-2" />
                                            </button>
                                        }
                                    />
                                    {/* Footer total */}
                                    <div className="flex justify-end px-3 py-2 text-sm">
                                        <div className="flex items-center gap-2">
                                            <span className="font-medium">Total:</span>
                                            <span className="font-semibold">{formatCurrency(totalAmount)}</span>
                                        </div>
                                    </div>
                                </div>
                                {/* Items validation error would be handled manually */}
                            </CardContent>
                        </Card>

                        {/* Detail Pembayaran */}
                        <Card>
                            <CardHeader>
                                <CardTitle>Detail Pembayaran</CardTitle>
                                <CardDescription>Informasi pembayaran untuk invoice</CardDescription>
                            </CardHeader>
                            <CardContent>


                                {/* Metode Pembayaran + Jumlah Bayar */}
                                <div className="space-y-4">
                                        <div className="grid grid-cols-4 w-full items-center gap-2">
                                            <Label htmlFor="metode_pembayaran">Metode Pembayaran</Label>
                                            <Select
                                                value={payments[0]?.payment_method_id ?? ''}
                                                onValueChange={(value) => {
                                                    updatePayment(0, 'payment_method_id', value);
                                                }}
                                            >
                                                <SelectTrigger id="metode_pembayaran" className='col-span-3'>
                                                    <SelectValue placeholder="Pilih metode" />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {paymentMethods.map(method => (
                                                        <SelectItem key={method.id} value={String(method.id)}>
                                                            {method.name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                        <div className="grid grid-cols-4 w-full items-center gap-2">
                                            <Label htmlFor="jumlah_bayar">Jumlah Bayar</Label>
                                            <Input
                                                id="jumlah_bayar"
                                                className='col-span-3'
                                                type="number"
                                                min={0}
                                                step={0.01}
                                                value={payments[0]?.amount ?? 0}
                                                onChange={(e) => updatePayment(0, 'amount', e.target.value)}
                                                placeholder="0"
                                            />
                                        </div>
                                    </div>

                                {/* Keterangan */}
                                <div className="grid w-full grid-cols-4 items-center gap-2 mt-5">
                                    <Label htmlFor="keterangan">Keterangan</Label>
                                    <Select value={remarks || undefined} onValueChange={setRemarks}>
                                        <SelectTrigger id="keterangan" className='col-span-3'>
                                            <SelectValue placeholder="Pilih keterangan" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {paymentDescriptions.map(d => (
                                                <SelectItem key={d.id} value={d.name}>{d.name}</SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                            </CardContent>
                        </Card>
                        {/* Action Buttons */}
                        <div className="flex items-center justify-between">
                            <div>
                                <Button
                                    type="button"
                                    variant="destructive"
                                    onClick={() => window.history.back()}
                                >
                                    Batalkan
                                </Button>
                            </div>
                            <div className="flex items-center gap-2">
                                <Button
                                    type="submit"
                                    variant="outline"
                                    disabled={processing || isSubmitting}
                                >
                                    {(processing || isSubmitting) ? 'Menyimpan...' : 'Simpan'}
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={processing || isSubmitting}
                                >
                                    {(processing || isSubmitting) ? 'Menyimpan...' : 'Simpan & Cetak'}
                                </Button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            {/* Global Alert/Confirm Dialog */}
            <AlertDialog open={alertDialog.open} onOpenChange={(open) => setAlertDialog((prev) => ({ ...prev, open }))}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{alertDialog.title}</AlertDialogTitle>
                        {alertDialog.description && (
                            <AlertDialogDescription>{alertDialog.description}</AlertDialogDescription>
                        )}
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        {alertDialog.confirm ? (
                            <>
                                <AlertDialogCancel onClick={() => setAlertDialog((prev) => ({ ...prev, open: false }))}>Batal</AlertDialogCancel>
                                <AlertDialogAction
                                    onClick={() => {
                                        setAlertDialog((prev) => ({ ...prev, open: false }))
                                        if (alertDialog.onConfirm) {
                                            alertDialog.onConfirm()
                                        }
                                    }}
                                >
                                    Lanjutkan
                                </AlertDialogAction>
                            </>
                        ) : (
                            <AlertDialogAction onClick={() => setAlertDialog((prev) => ({ ...prev, open: false }))}>Tutup</AlertDialogAction>
                        )}
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}

// Default page component wraps the reusable form (keeps Inertia layout behavior)
export default function Create(props: Props) {
    return <CreateSalesForm {...props} />;
}

Create.layout = (page: React.ReactNode) => <AppLayout children={page} breadcrumbs={breadcrumbs} />;
