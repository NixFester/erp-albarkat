import PrintableInvoice from '@/components/Sales/printable-invoice';
import { Head } from '@inertiajs/react';

interface InvoiceItem {
  qty: number;
  price: number;
  subtotal: number;
  notes?: string;
  product?: { name: string };
  product_variant?: { name: string };
  product_variant_size?: { size: string };
}

interface InvoicePayment {
  created_at: string;
  amount: number;
  reference_number?: string;
  notes?: string;
  payment_method?: { name: string };
}

interface Invoice {
  invoice_number: string;
  created_at: string;
  total_amount: number;
  paid_amount: number;
  customer_name: string;
  customer_phone?: string;
  customer_address?: string;
  store_phone_number?: string;
  store_address?: string;
  store_email?: string;
  store_fax?: string;
  store_website?: string;
  notes?: string;
  items: InvoiceItem[];
  payments: InvoicePayment[];
  productTransfer?: { from_store?: { name: string; address: string } };
  fromStore?: { name: string; address: string };
}

interface Props {
  invoice: Invoice;
}

export default function PrintableSales({ invoice }: Props) {
  return (
    <>
      <Head title={`Invoice #${invoice.invoice_number} - Printable`} />
      {/* Only the print variant to keep the page clean */}
      <PrintableInvoice invoice={invoice} variant="screen" />
      <style>{`
        @media print {
          body { margin: 0; }
        }
        html, body, #app { height: 100%; background: white; }
      `}</style>
    </>
  );
}
