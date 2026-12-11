import AppLayout from '@/layouts/app-layout';
import { Head, router } from '@inertiajs/react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { useState } from 'react';
import { BreadcrumbItem } from '@/types';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { Label } from '@/components/ui/label';
import { X, Plus, Trash2 } from 'lucide-react';
import { formatCurrency } from '@/lib/utils';

interface Product {
  id: number;
  name: string;
  variants: ProductVariant[];
}

interface ProductVariant {
  id: number;
  name: string;
  sizes: ProductVariantSize[];
}

interface ProductVariantSize {
  id: number;
  name: string;
  price: number;
  stock: number;
}

interface Store {
  id: number;
  name: string;
}

interface PaymentMethod {
  id: number;
  name: string;
}

interface InvoiceItem {
  id: string;
  product_id: number | null;
  product_variant_id: number | null;
  product_variant_size_id: number | null;
  qty: number;
  price: number;
  product?: Product | null;
  variant?: ProductVariant | null;
  size?: ProductVariantSize | null;
}

interface Invoice {
  id: string;
  customer_name: string;
  customer_phone: string;
  customer_address: string;
  notes: string;
  from_store_id: number | null;
  items: InvoiceItem[];
}

interface Props {
  stores: Store[];
  paymentMethods: PaymentMethod[];
}

const breadcrumbs: BreadcrumbItem[] = [
  {
    title: 'Penjualan',
    href: '/sales',
  },
  {
    title: 'Bulk Create',
    href: '/sales/bulk-create',
  }
];

export default function BulkCreateSales({ stores }: Props) {
  const [invoices, setInvoices] = useState<Invoice[]>([
    createEmptyInvoice()
  ]);
  const [isSubmitting, setIsSubmitting] = useState<boolean>(false);

  // Create a new empty invoice with a unique ID
  function createEmptyInvoice(): Invoice {
    return {
      id: `invoice-${Date.now()}-${Math.floor(Math.random() * 1000)}`,
      customer_name: '',
      customer_phone: '',
      customer_address: '',
      notes: '',
      from_store_id: stores.length > 0 ? stores[0].id : null,
      items: [createEmptyItem()]
    };
  }

  // Create a new empty item with a unique ID
  function createEmptyItem(): InvoiceItem {
    return {
      id: `item-${Date.now()}-${Math.floor(Math.random() * 1000)}`,
      product_id: null,
      product_variant_id: null,
      product_variant_size_id: null,
      qty: 1,
      price: 0,
      product: null,
      variant: null,
      size: null
    };
  }

  // Add a new invoice to the list
  const addInvoice = () => {
    setInvoices([...invoices, createEmptyInvoice()]);
  };

  // Remove an invoice from the list
  const removeInvoice = (invoiceId: string) => {
    if (invoices.length <= 1) {
      alert("You need at least one invoice.");
      return;
    }
    setInvoices(invoices.filter(invoice => invoice.id !== invoiceId));
  };

  // Add a new item to an invoice
  const addItem = (invoiceId: string) => {
    setInvoices(invoices.map(invoice => {
      if (invoice.id === invoiceId) {
        return {
          ...invoice,
          items: [...invoice.items, createEmptyItem()]
        };
      }
      return invoice;
    }));
  };

  // Remove an item from an invoice
  const removeItem = (invoiceId: string, itemId: string) => {
    setInvoices(invoices.map(invoice => {
      if (invoice.id === invoiceId) {
        if (invoice.items.length <= 1) {
          alert("Each invoice needs at least one item.");
          return invoice;
        }
        return {
          ...invoice,
          items: invoice.items.filter(item => item.id !== itemId)
        };
      }
      return invoice;
    }));
  };

  // Update invoice details
  const updateInvoice = (invoiceId: string, field: string, value: string | number | null) => {
    setInvoices(invoices.map(invoice => {
      if (invoice.id === invoiceId) {
        return { ...invoice, [field]: value };
      }
      return invoice;
    }));
  };

  // Update item details
  const updateItem = (invoiceId: string, itemId: string, field: string, value: string | number | null) => {
    setInvoices(invoices.map(invoice => {
      if (invoice.id === invoiceId) {
        return {
          ...invoice,
          items: invoice.items.map(item => {
            if (item.id === itemId) {
              return { ...item, [field]: value };
            }
            return item;
          })
        };
      }
      return invoice;
    }));
  };

  // Handle form submission
  const handleSubmit = () => {
    setIsSubmitting(true);
    
    // Validate form here
    // ...

    // Submit data
    router.post(route('sales.store.bulk'), {
      invoices: invoices.map(invoice => ({
        customer_name: invoice.customer_name,
        customer_phone: invoice.customer_phone,
        customer_address: invoice.customer_address,
        notes: invoice.notes,
        from_store_id: invoice.from_store_id,
        items: invoice.items.map(item => ({
          product_id: item.product_id,
          product_variant_id: item.product_variant_id,
          product_variant_size_id: item.product_variant_size_id,
          qty: item.qty,
          price: item.price,
        }))
      }))
    }, {
      onError: (errors) => {
        console.error(errors);
        setIsSubmitting(false);
        alert("There was an error creating the invoices.");
      },
      onSuccess: () => {
        setIsSubmitting(false);
        alert("Invoices created successfully.");
      }
    });
  };

  // Calculate total for an invoice
  const calculateInvoiceTotal = (invoice: Invoice) => {
    return invoice.items.reduce((total, item) => total + (item.price * item.qty), 0);
  };

  return (
    <AppLayout breadcrumbs={breadcrumbs}>
      <Head title="Bulk Create Sales" />
      
      <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-12 overflow-x-auto">
        <div className="flex justify-between items-center mb-6">
          <h1 className="text-2xl font-bold">Bulk Create Sales Invoices</h1>
          <div className="flex gap-2">
            <Button onClick={addInvoice} className="flex items-center gap-1">
              <Plus size={16} />
              Add Invoice
            </Button>
            <Button onClick={handleSubmit} disabled={isSubmitting} className="bg-green-600 hover:bg-green-700">
              {isSubmitting ? 'Submitting...' : 'Save All Invoices'}
            </Button>
          </div>
        </div>

        <div className="space-y-6">
          {invoices.map((invoice, invoiceIndex) => (
            <Card key={invoice.id} className="shadow-md">
              <CardHeader className="bg-muted/50">
                <div className="flex justify-between items-center">
                  <CardTitle>Invoice #{invoiceIndex + 1}</CardTitle>
                  <Button 
                    variant="ghost" 
                    size="icon" 
                    onClick={() => removeInvoice(invoice.id)} 
                    className="text-red-500 hover:text-red-700"
                  >
                    <X size={18} />
                  </Button>
                </div>
              </CardHeader>
              
              <CardContent className="pt-4">
                <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 mb-4">
                  <div className="space-y-2">
                    <Label htmlFor={`customer-name-${invoice.id}`}>Customer Name *</Label>
                    <Input
                      id={`customer-name-${invoice.id}`}
                      value={invoice.customer_name}
                      onChange={(e) => updateInvoice(invoice.id, 'customer_name', e.target.value)}
                      placeholder="Enter customer name"
                    />
                  </div>
                  
                  <div className="space-y-2">
                    <Label htmlFor={`customer-phone-${invoice.id}`}>Phone</Label>
                    <Input
                      id={`customer-phone-${invoice.id}`}
                      value={invoice.customer_phone}
                      onChange={(e) => updateInvoice(invoice.id, 'customer_phone', e.target.value)}
                      placeholder="Enter phone number"
                    />
                  </div>
                  
                  <div className="space-y-2">
                    <Label htmlFor={`store-${invoice.id}`}>Store *</Label>
                    <Select 
                      value={invoice.from_store_id?.toString() || ""} 
                      onValueChange={(value) => updateInvoice(invoice.id, 'from_store_id', parseInt(value))}
                    >
                      <SelectTrigger id={`store-${invoice.id}`}>
                        <SelectValue placeholder="Select store" />
                      </SelectTrigger>
                      <SelectContent>
                        {stores.map(store => (
                          <SelectItem key={store.id} value={store.id.toString()}>
                            {store.name}
                          </SelectItem>
                        ))}
                      </SelectContent>
                    </Select>
                  </div>
                </div>
                
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                  <div className="space-y-2">
                    <Label htmlFor={`address-${invoice.id}`}>Address</Label>
                    <Textarea
                      id={`address-${invoice.id}`}
                      value={invoice.customer_address}
                      onChange={(e) => updateInvoice(invoice.id, 'customer_address', e.target.value)}
                      placeholder="Enter customer address"
                      rows={2}
                    />
                  </div>
                  
                  <div className="space-y-2">
                    <Label htmlFor={`notes-${invoice.id}`}>Notes</Label>
                    <Textarea
                      id={`notes-${invoice.id}`}
                      value={invoice.notes}
                      onChange={(e) => updateInvoice(invoice.id, 'notes', e.target.value)}
                      placeholder="Enter notes"
                      rows={2}
                    />
                  </div>
                </div>
                
                <div className="mb-4">
                  <h3 className="text-lg font-medium mb-2">Items</h3>
                  <Table>
                    <TableHeader>
                      <TableRow>
                        <TableHead>#</TableHead>
                        <TableHead>Product</TableHead>
                        <TableHead>Variant</TableHead>
                        <TableHead>Size</TableHead>
                        <TableHead>Price</TableHead>
                        <TableHead>Qty</TableHead>
                        <TableHead>Subtotal</TableHead>
                        <TableHead></TableHead>
                      </TableRow>
                    </TableHeader>
                    <TableBody>
                      {invoice.items.map((item, itemIndex) => (
                        <TableRow key={item.id}>
                          <TableCell>{itemIndex + 1}</TableCell>
                          <TableCell>
                            {/* Product selector - in real implementation this would need to fetch products */}
                            <Input 
                              type="text" 
                              placeholder="Select product..." 
                            />
                          </TableCell>
                          <TableCell>
                            {/* Variant selector */}
                            <Input 
                              type="text" 
                              placeholder="Select variant..." 
                            />
                          </TableCell>
                          <TableCell>
                            {/* Size selector */}
                            <Input 
                              type="text" 
                              placeholder="Select size..." 
                            />
                          </TableCell>
                          <TableCell>
                            <Input 
                              type="number" 
                              value={item.price}
                              onChange={(e) => updateItem(invoice.id, item.id, 'price', parseFloat(e.target.value) || 0)}
                              className="w-24" 
                            />
                          </TableCell>
                          <TableCell>
                            <Input 
                              type="number" 
                              value={item.qty}
                              onChange={(e) => updateItem(invoice.id, item.id, 'qty', parseInt(e.target.value) || 1)}
                              min="1"
                              className="w-16" 
                            />
                          </TableCell>
                          <TableCell>
                            {formatCurrency(item.price * item.qty)}
                          </TableCell>
                          <TableCell>
                            <Button 
                              variant="ghost" 
                              size="icon" 
                              onClick={() => removeItem(invoice.id, item.id)}
                              className="text-red-500 hover:text-red-700"
                            >
                              <Trash2 size={16} />
                            </Button>
                          </TableCell>
                        </TableRow>
                      ))}
                    </TableBody>
                  </Table>
                  
                  <div className="mt-2 flex justify-between">
                    <Button 
                      variant="outline" 
                      size="sm" 
                      onClick={() => addItem(invoice.id)}
                      className="flex items-center gap-1"
                    >
                      <Plus size={16} />
                      Add Item
                    </Button>
                    
                    <div className="text-right">
                      <p className="text-lg font-medium">
                        Total: {formatCurrency(calculateInvoiceTotal(invoice))}
                      </p>
                    </div>
                  </div>
                </div>
              </CardContent>
            </Card>
          ))}
        </div>
        
        <div className="mt-6 flex justify-between">
          <Button onClick={addInvoice} className="flex items-center gap-1">
            <Plus size={16} />
            Add Another Invoice
          </Button>
          <Button onClick={handleSubmit} disabled={isSubmitting} className="bg-green-600 hover:bg-green-700">
            {isSubmitting ? 'Submitting...' : 'Save All Invoices'}
          </Button>
        </div>
      </div>
    </AppLayout>
  );
}
