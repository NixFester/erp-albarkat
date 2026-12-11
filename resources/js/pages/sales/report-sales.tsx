import AppLayout from '@/layouts/app-layout';
import { Head, router } from '@inertiajs/react';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { format } from 'date-fns';
import { Button } from '@/components/ui/button';
import { BreadcrumbItem } from '@/types';
import { useState } from 'react';
import { Input } from '@/components/ui/input';
import { BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, Legend, ResponsiveContainer } from 'recharts';
import { formatCurrency } from '@/lib/utils';
import { PieChart, Pie, Cell } from 'recharts';

interface PaymentMethodStat {
  name: string;
  total_amount: number;
  invoice_count: number;
}

interface DailySale {
  date: string;
  total_sales: number;
  total_paid: number;
  invoice_count: number;
}

interface TotalStats {
  invoice_count: number;
  total_sales: number;
  total_paid: number;
  total_unpaid: number;
  payment_status: {
    unpaid: number;
    partial: number;
    paid: number;
  };
}

interface Props {
  dailySales: DailySale[];
  paymentMethodStats: PaymentMethodStat[];
  totalStats: TotalStats;
  filters: {
    start_date: string;
    end_date: string;
  };
}

const breadcrumbs: BreadcrumbItem[] = [
  {
    title: 'Penjualan',
    href: '/sales',
  },
  {
    title: 'Laporan',
    href: '/sales/report',
  }
];

export default function ReportSales({ dailySales, paymentMethodStats, totalStats, filters }: Props) {
  const [dateRange, setDateRange] = useState<{
    from: Date | null;
    to: Date | null;
  }>({
    from: filters.start_date ? new Date(filters.start_date) : new Date(new Date().setDate(new Date().getDate() - 30)),
    to: filters.end_date ? new Date(filters.end_date) : new Date(),
  });
  
  const applyFilters = () => {
    router.get(route('sales.report'), {
      start_date: dateRange.from ? format(dateRange.from, 'yyyy-MM-dd') : undefined,
      end_date: dateRange.to ? format(dateRange.to, 'yyyy-MM-dd') : undefined,
    });
  };
  
  // Colors for pie chart
  const COLORS = ['#0088FE', '#00C49F', '#FFBB28', '#FF8042', '#A569BD', '#5DADE2'];

  // Transform daily sales data for better display
  const chartData = dailySales.map(item => ({
    date: format(new Date(item.date), 'dd MMM'),
    'Total Sales': Number(item.total_sales),
    'Total Paid': Number(item.total_paid),
    'Invoices': Number(item.invoice_count)
  }));

  // Transform payment method stats for pie chart
  const pieData = paymentMethodStats.map(item => ({
    name: item.name,
    value: Number(item.total_amount)
  }));

  // Status counts for pie chart
  const statusData = [
    { name: 'Paid', value: totalStats.payment_status.paid || 0 },
    { name: 'Partial', value: totalStats.payment_status.partial || 0 },
    { name: 'Unpaid', value: totalStats.payment_status.unpaid || 0 }
  ];

  return (
    <>
      <Head title="Sales Report" />
      <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-12 overflow-x-auto">
        <div className="mb-6 flex items-center justify-between">
          <h1 className="text-2xl font-bold">Sales Report</h1>
          <div className="flex items-center gap-4">
            <div className="flex items-center space-x-2">
              <Input 
                type="date" 
                value={filters.start_date}
                onChange={(e) => setDateRange({ from: e.target.value ? new Date(e.target.value) : null, to: dateRange.to })}
              />
              <span>to</span>
              <Input 
                type="date" 
                value={filters.end_date}
                onChange={(e) => setDateRange({ from: dateRange.from, to: e.target.value ? new Date(e.target.value) : null })}
              />
            </div>
            <Button onClick={applyFilters}>
              Apply Filter
            </Button>
          </div>
        </div>

        {/* Summary Cards */}
        <div className="grid grid-cols-1 gap-4 md:grid-cols-4 mb-6">
          <Card>
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-muted-foreground">Total Invoices</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold">{totalStats.invoice_count}</div>
            </CardContent>
          </Card>
          
          <Card>
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-muted-foreground">Total Sales</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold">{formatCurrency(totalStats.total_sales)}</div>
            </CardContent>
          </Card>
          
          <Card>
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-muted-foreground">Total Paid</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold text-green-600">{formatCurrency(totalStats.total_paid)}</div>
            </CardContent>
          </Card>
          
          <Card>
            <CardHeader className="pb-2">
              <CardTitle className="text-sm font-medium text-muted-foreground">Total Unpaid</CardTitle>
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold text-red-600">{formatCurrency(totalStats.total_unpaid)}</div>
            </CardContent>
          </Card>
        </div>

        {/* Charts */}
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
          {/* Daily Sales Chart */}
          <Card>
            <CardHeader>
              <CardTitle>Daily Sales</CardTitle>
              <CardDescription>
                Sales data from {dateRange.from ? format(dateRange.from, 'dd MMM yyyy') : 'N/A'} to {dateRange.to ? format(dateRange.to, 'dd MMM yyyy') : 'N/A'}
              </CardDescription>
            </CardHeader>
            <CardContent>
              <div className="h-[350px]">
                <ResponsiveContainer width="100%" height="100%">
                  <BarChart
                    data={chartData}
                    margin={{
                      top: 5,
                      right: 30,
                      left: 20,
                      bottom: 5,
                    }}
                  >
                    <CartesianGrid strokeDasharray="3 3" />
                    <XAxis dataKey="date" />
                    <YAxis />
                    <Tooltip formatter={(value) => formatCurrency(typeof value === 'string' ? parseFloat(value) : Number(value))} />
                    <Legend />
                    <Bar dataKey="Total Sales" fill="#8884d8" />
                    <Bar dataKey="Total Paid" fill="#82ca9d" />
                  </BarChart>
                </ResponsiveContainer>
              </div>
            </CardContent>
          </Card>

          {/* Payment Methods Chart */}
          <Card>
            <CardHeader>
              <CardTitle>Payment Methods</CardTitle>
              <CardDescription>
                Distribution of payment methods used
              </CardDescription>
            </CardHeader>
            <CardContent>
              <div className="h-[350px]">
                <ResponsiveContainer width="100%" height="100%">
                  <PieChart>
                    <Pie
                      data={pieData}
                      cx="50%"
                      cy="50%"
                      labelLine={false}
                      outerRadius={80}
                      fill="#8884d8"
                      dataKey="value"
                      label={({name, percent}) => `${name}: ${(percent * 100).toFixed(0)}%`}
                    >
                      {pieData.map((entry, index) => (
                        <Cell key={`cell-${index}`} fill={COLORS[index % COLORS.length]} />
                      ))}
                    </Pie>
                    <Tooltip formatter={(value) => formatCurrency(typeof value === 'string' ? parseFloat(value) : Number(value))} />
                    <Legend />
                  </PieChart>
                </ResponsiveContainer>
              </div>
            </CardContent>
          </Card>
        </div>

        {/* Payment Status Chart and Method Details */}
        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          {/* Payment Status */}
          <Card>
            <CardHeader>
              <CardTitle>Payment Status</CardTitle>
              <CardDescription>
                Distribution of invoice payment statuses
              </CardDescription>
            </CardHeader>
            <CardContent>
              <div className="h-[350px]">
                <ResponsiveContainer width="100%" height="100%">
                  <PieChart>
                    <Pie
                      data={statusData}
                      cx="50%"
                      cy="50%"
                      labelLine={false}
                      outerRadius={80}
                      fill="#8884d8"
                      dataKey="value"
                      label={({name, percent}) => `${name}: ${(percent * 100).toFixed(0)}%`}
                    >
                      <Cell fill="#4ade80" /> {/* Paid - Green */}
                      <Cell fill="#facc15" /> {/* Partial - Yellow */}
                      <Cell fill="#f87171" /> {/* Unpaid - Red */}
                    </Pie>
                    <Tooltip />
                    <Legend />
                  </PieChart>
                </ResponsiveContainer>
              </div>
            </CardContent>
          </Card>

          {/* Payment Methods Details */}
          <Card>
            <CardHeader>
              <CardTitle>Payment Methods Details</CardTitle>
              <CardDescription>
                Details of payment methods used in the selected period
              </CardDescription>
            </CardHeader>
            <CardContent>
              <div className="space-y-4">
                {paymentMethodStats.map((method, index) => (
                  <div key={index} className="border-b pb-3">
                    <div className="flex justify-between font-medium">
                      <span>{method.name}</span>
                      <span>{formatCurrency(method.total_amount)}</span>
                    </div>
                    <div className="text-sm text-muted-foreground">
                      Used in {method.invoice_count} invoices
                    </div>
                  </div>
                ))}
              </div>
            </CardContent>
          </Card>
        </div>
      </div>
    </>
  );
}

ReportSales.layout = (page: React.ReactNode) => <AppLayout children={page} breadcrumbs={breadcrumbs} />;
