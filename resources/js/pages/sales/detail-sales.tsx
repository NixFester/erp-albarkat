import { useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Head, useForm, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { ArrowLeftIcon, PrinterIcon, BanIcon } from 'lucide-react';
import { Separator } from '@/components/ui/separator';
import { DataGrid, Column } from 'devextreme-react/data-grid';
import { formatCurrency, formatDate } from '@/lib/utils';
import {
  Dialog, DialogContent, DialogDescription, DialogFooter,
  DialogHeader, DialogTitle, DialogTrigger
} from '@/components/ui/dialog';
import { BreadcrumbItem } from '@/types';
import PrintableInvoice from '@/components/Sales/printable-invoice';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import InputError from '@/components/input-error';
import { CopyIcon, EyeIcon, EyeSlashIcon, WhatsappLogoIcon } from '@phosphor-icons/react';
import { toast } from 'sonner';

interface PaymentMethod {
  id: number;
  name: string;
}

interface PaymentDescription {
  id: number;
  name: string;
}

interface User {
  id: number;
  name: string;
}

interface ProductVariantSize {
  id: number;
  size: string;
}

interface ProductVariant {
  id: number;
  name: string;
  ketebalan?: string;
}

interface Product {
  id: number;
  name: string;
}

interface InvoiceItem {
  id: number;
  product: Product;
  product_variant: ProductVariant;
  product_variant_size: ProductVariantSize;
  qty: number;
  price: number;
  subtotal: number;
  notes?: string;
}

interface Payment {
  id: number;
  payment_method: PaymentMethod;
  amount: number;
  reference_number?: string;
  notes?: string;
  created_at: string;
  user: User;
}

interface Invoice {
  id: number;
  invoice_number: string;
  customer_name: string;
  customer_phone?: string;
  customer_address?: string;
  store_phone_number?: string;
  store_address?: string;
  store_email?: string;
  store_fax?: string;
  store_website?: string;
  notes?: string;
  created_at: string;
  total_amount: number;
  paid_amount: number;
  payment_status: 'unpaid' | 'partial' | 'paid';
  is_cancelled?: boolean;
  cancelled_at?: string;
  user: User;
  items: InvoiceItem[];
  payments: Payment[];
  cancelledByUser?: User;
}

interface Props {
  invoice: Invoice;
  paymentMethods: PaymentMethod[];
  paymentDescriptions?: PaymentDescription[];
  shareUrl?: string;
}

const breadcrumbs: BreadcrumbItem[] = [
  {
    title: 'Penjualan',
    href: '/sales',
  },
  {
    title: 'Detail Invoice',
    href: '#',
  }
];

export default function Show({ invoice, paymentMethods = [], paymentDescriptions = [], shareUrl }: Props) {
  const [paymentDialogOpen, setPaymentDialogOpen] = useState(false);
  const [previewOpen, setPreviewOpen] = useState(false);
  const [cancelDialogOpen, setCancelDialogOpen] = useState(false);
  const [cancelling, setCancelling] = useState(false);

  const { data, setData, post, processing, errors, reset } = useForm({
    payment_method_id: '1',
    amount: '',
    payment_description: ''
  });

  const balanceDue = invoice.total_amount - invoice.paid_amount;
  const isFullyPaid = balanceDue <= 0;
  const isCancelled = invoice.is_cancelled ?? false;

  const handleAddPayment = (e: React.FormEvent) => {
    e.preventDefault();

    post(route('sales.payment.add', invoice.id), {
      onSuccess: () => {
        setPaymentDialogOpen(false);
        reset();
      }
    });
  };

  const handleCancel = () => {
    setCancelling(true);
    router.post(route('sales.cancel', invoice.id), {}, {
      onFinish: () => setCancelling(false),
    });
  };

  const getStatusBadge = (status: 'unpaid' | 'partial' | 'paid') => {
    const statusClasses = {
      unpaid: "bg-red-100 text-red-800",
      partial: "bg-yellow-100 text-yellow-800",
      paid: "bg-green-100 text-green-800"
    };
    const statusLabels = {
      unpaid: "Belum Bayar",
      partial: "Belum Lunas",
      paid: "Lunas"
    };

    return (
      <span className={`px-2 py-1 rounded-full text-xs font-medium ${statusClasses[status]}`}>
        {statusLabels[status]}
      </span>
    );
  };

  // No iframe; preview renders PrintableInvoice directly

  return (
    <>
      <Head title={`Invoice #${invoice.invoice_number}`} />
      {/* Print-only invoice markup (hidden on screen, visible on print) */}
      <div className="hidden print:block">
        <PrintableInvoice invoice={invoice} variant="print" />
      </div>
      <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-12 overflow-x-auto print:hidden">
        <div className="mb-6 flex items-center justify-between">
          <div className="flex items-center">
            <Button variant="ghost" className="mr-2" asChild>
              <a href={route('sales.index')}>
                <ArrowLeftIcon className="h-4 w-4 mr-2" />
                Kembali
              </a>
            </Button>
            <h1 className="text-2xl font-bold">Invoice #{invoice.invoice_number}</h1>
          </div>
          <div className="flex items-center space-x-2">
            {shareUrl && (
              <>
                <Button variant="outline" asChild>
                  <a
                    href={`https://wa.me/?text=${encodeURIComponent(shareUrl)}`}
                    target="_blank"
                    rel="noopener noreferrer"
                  >
                   <WhatsappLogoIcon/> Share WhatsApp
                  </a>
                </Button>
                <Button
                  variant="outline"
                  type="button"
                  onClick={() => {
                    navigator.clipboard.writeText(shareUrl)
                    toast.success('URL berhasil disalin')
                  }}
                >
                  <CopyIcon/>
                  Copy Link
                </Button>
              </>
            )}
            <Button
              variant="outline"
              onClick={() => setPreviewOpen((v) => !v)}
            >
              {previewOpen ? <EyeSlashIcon/> : <EyeIcon/>}
              {previewOpen ? 'Hide Preview' : 'Preview Invoice'}
            </Button>
            <Button
              variant="outline"
              onClick={() => {
                // Use browser print functionality
                window.print();
              }}
            >
              <PrinterIcon className="h-4 w-4 mr-2" />
              Cetak Invoice
            </Button>

            {!isFullyPaid && (
              <Dialog open={paymentDialogOpen} onOpenChange={setPaymentDialogOpen}>
                <DialogTrigger asChild>
                  <Button>Tambah Pembayaran</Button>
                </DialogTrigger>
                <DialogContent>
                  <DialogHeader>
                    <DialogTitle>Tambah Pembayaran</DialogTitle>
                    <DialogDescription>
                      Tambahkan pembayaran untuk invoice #{invoice.invoice_number}
                    </DialogDescription>
                  </DialogHeader>

                  <form onSubmit={handleAddPayment} className="space-y-4 mt-4">
                    <div className="grid grid-cols-2 gap-4">
                      <div className="space-y-2">
                        <Label htmlFor="payment_method_id">Metode Pembayaran</Label>
                        <Select
                          value={data.payment_method_id}
                          onValueChange={(value) => setData('payment_method_id', value)}
                        >
                          <SelectTrigger id="payment_method_id">
                            <SelectValue placeholder="Pilih metode" />
                          </SelectTrigger>
                          <SelectContent>
                            {paymentMethods.map((method: PaymentMethod) => (
                              <SelectItem key={method.id} value={String(method.id)}>
                                {method.name}
                              </SelectItem>
                            ))}
                          </SelectContent>
                        </Select>
                        <InputError message={errors.payment_method_id} />
                      </div>

                      <div className="space-y-2">
                        <Label htmlFor="amount">Jumlah</Label>
                        <Input
                          id="amount"
                          type="number"
                          step="0.01"
                          min="0.01"
                          max={balanceDue}
                          value={data.amount}
                          onChange={(e) => setData('amount', e.target.value)}
                          placeholder="Jumlah"
                        />
                        <InputError message={errors.amount} />
                      </div>
                    </div>

                    <div className="space-y-2">
                      <Label htmlFor="payment_description">Keterangan</Label>
                      <Select
                        value={data.payment_description}
                        onValueChange={(value) => setData('payment_description', value)}
                      >
                        <SelectTrigger id="payment_description">
                          <SelectValue placeholder="Pilih keterangan" />
                        </SelectTrigger>
                        <SelectContent>
                          {paymentDescriptions.map((desc) => (
                            <SelectItem key={desc.id} value={desc.name}>
                              {desc.name}
                            </SelectItem>
                          ))}
                        </SelectContent>
                      </Select>
                      <InputError message={errors.payment_description} />
                    </div>

                    <DialogFooter>
                      <Button type="submit" disabled={processing}>Tambah Pembayaran</Button>
                    </DialogFooter>
                  </form>
                </DialogContent>
              </Dialog>
            )}

            {!isCancelled && (
              <Dialog open={cancelDialogOpen} onOpenChange={setCancelDialogOpen}>
                <DialogTrigger asChild>
                  <Button variant="destructive">
                    <BanIcon className="h-4 w-4 mr-2" />
                    Cancel Invoice
                  </Button>
                </DialogTrigger>
                <DialogContent>
                  <DialogHeader>
                    <DialogTitle>Cancel Invoice</DialogTitle>
                    <DialogDescription>
                      Apakah Anda yakin ingin membatalkan invoice <strong>#{invoice.invoice_number}</strong>?
                      Tindakan ini akan mengembalikan stok barang dan menandai invoice sebagai batal.
                    </DialogDescription>
                  </DialogHeader>
                  <DialogFooter>
                    <Button variant="outline" onClick={() => setCancelDialogOpen(false)}>
                      Batal
                    </Button>
                    <Button variant="destructive" onClick={handleCancel} disabled={cancelling}>
                      {cancelling ? 'Processing...' : 'Ya, Cancel Invoice'}
                    </Button>
                  </DialogFooter>
                </DialogContent>
              </Dialog>
            )}
          </div>
        </div>

        {previewOpen && (
          <div className="border rounded-md p-4 bg-white">
            <div className="overflow-auto">
              <PrintableInvoice invoice={invoice} withPrint={false} />
            </div>
          </div>
        )}

        <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
          {/* Invoice Details */}
          <Card className="lg:col-span-1">
            <CardHeader>
              <CardTitle>Detail Invoice</CardTitle>
            </CardHeader>
            <CardContent className="space-y-4">
              {isCancelled && (
                <div className="bg-red-50 dark:bg-red-950/20 border border-red-200 dark:border-red-800 rounded-md p-3 text-sm">
                  <p className="font-semibold text-red-700 dark:text-red-400">Invoice Dibatalkan</p>
                  <p className="text-red-600 dark:text-red-300">
                    {invoice.cancelled_at ? `Dibatalkan pada ${formatDate(invoice.cancelled_at)}` : 'Telah dibatalkan'}
                    {invoice.cancelledByUser ? ` oleh ${invoice.cancelledByUser.name}` : ''}
                  </p>
                </div>
              )}

              <div className="flex justify-between">
                <span className="text-muted-foreground">Status Invoice:</span>
                <span>{getStatusBadge(invoice.payment_status)}</span>
              </div>

              <div className="flex justify-between">
                <span className="text-muted-foreground">Tanggal:</span>
                <span>{formatDate(invoice.created_at)}</span>
              </div>

              <div className="flex justify-between">
                <span className="text-muted-foreground">Dibuat oleh:</span>
                <span>{invoice.user?.name || 'N/A'}</span>
              </div>

              <Separator />

              <div>
                <h3 className="font-medium mb-2">Pelanggan:</h3>
                <div className="text-sm">
                  <p className="font-medium">{invoice.customer_name}</p>
                  {invoice.customer_phone && <p>{invoice.customer_phone}</p>}
                  {invoice.customer_address && <p>{invoice.customer_address}</p>}
                </div>
              </div>

              {invoice.notes && (
                <>
                  <Separator />
                  <div>
                    <h3 className="font-medium mb-2">Catatan:</h3>
                    <p className="text-sm">{invoice.notes}</p>
                  </div>
                </>
              )}

              <Separator />

              <div className="space-y-2">
                <div className="flex justify-between">
                  <span>Total Invoice:</span>
                  <span className="font-bold">{formatCurrency(invoice.total_amount)}</span>
                </div>

                <div className="flex justify-between">
                  <span>Total Dibayar:</span>
                  <span className="font-bold text-green-600">{formatCurrency(invoice.paid_amount)}</span>
                </div>

                <div className="flex justify-between">
                  <span>Sisa:</span>
                  <span className={`font-bold ${balanceDue > 0 ? 'text-red-600' : ''}`}>
                    {formatCurrency(balanceDue)}
                  </span>
                </div>
              </div>
            </CardContent>
          </Card>

          {/* Main Content */}
          <div className="space-y-6 lg:col-span-2">
            {/* Invoice Items */}
            <Card>
              <CardHeader>
                <CardTitle>Item Invoice</CardTitle>
                <CardDescription>Daftar produk dalam invoice ini</CardDescription>
              </CardHeader>
              <CardContent>
                <div className="divide-y">
                  {/* Header row */}
                  <div className="grid grid-cols-7 gap-2 px-3 py-2 text-xs font-medium text-muted-foreground">
                    <div className="col-span-2">Produk</div>
                    <div className="col-span-1 text-right">Qty</div>
                    <div className="col-span-1 text-right">Harga</div>
                    <div className="col-span-1 text-right">Subtotal</div>
                    <div className="col-span-2">Catatan</div>
                  </div>
                  {invoice.items.map((item) => (
                    <div key={item.id} className="grid grid-cols-7 gap-2 px-3 py-2 items-center">
                      <div className="col-span-2 space-x-2">
                        <span className='text-muted-foreground'>{item.product.name}</span> <span>-</span>
                        <span>{item.product_variant.name}</span> <span>-</span>
                        <span className='text-xs'>
                          {item.product_variant_size.size}
                          {item.product_variant.ketebalan ? ` (${item.product_variant.ketebalan})` : ''}
                        </span>
                      </div>
                      <div className="col-span-1 text-right">{item.qty}</div>
                      <div className="col-span-1 text-right">{formatCurrency(item.price)}</div>
                      <div className="col-span-1 text-right font-medium">{formatCurrency(item.subtotal)}</div>
                      <div className="col-span-2 text-sm text-muted-foreground">
                        {item.notes || '-'}
                      </div>
                    </div>
                  ))}
                  {/* Footer total */}
                  <div className="flex justify-end px-3 py-2 text-sm">
                    <div className="flex items-center gap-2">
                      <span className="font-medium">Total:</span>
                      <span className="font-semibold">{formatCurrency(invoice.total_amount)}</span>
                    </div>
                  </div>
                </div>
              </CardContent>
            </Card>

            {/* Payment History */}
            <Card>
              <CardHeader>
                <CardTitle>Riwayat Pembayaran</CardTitle>
                <CardDescription>Daftar pembayaran untuk invoice ini</CardDescription>
              </CardHeader>
              <CardContent>
                {invoice.payments.length > 0 ? (
                  <div className="rounded-md border">
                    <DataGrid
                      dataSource={invoice.payments}
                      showBorders={true}
                      allowColumnReordering={true}
                    >
                      <Column dataField="created_at" caption="Tanggal" dataType="datetime" format="dd/MM/yyyy HH:mm" />
                      <Column
                        caption="Metode & Ket. Pembayaran"
                        cellRender={({ data }: { data: Payment }) => (
                          <div className="flex items-center gap-2">
                            <span className="text-sm font-medium">{data.payment_method.name}</span>
                            -
                            {data.notes && <span className="text-sm">{data.notes}</span>}
                          </div>
                        )}
                      />
                      <Column
                        dataField="amount"
                        caption="Jumlah"
                        dataType="number"
                        format="currency"
                        alignment="right"
                      />
                      <Column dataField="user.name" caption="Dicatat oleh" />
                    </DataGrid>
                  </div>
                ) : (
                  <p className="text-center py-4 text-muted-foreground">Belum ada pembayaran</p>
                )}
              </CardContent>
            </Card>
          </div>
        </div>
      </div>
    </>
  );
}

Show.layout = (page: React.ReactNode) => <AppLayout children={page} breadcrumbs={breadcrumbs} />;
