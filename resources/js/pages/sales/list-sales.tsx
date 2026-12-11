import { Card, CardContent } from '@/components/ui/card';
import { Head, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { InvoiceIcon, HandCoinsIcon, PlusIcon, MegaphoneIcon } from '@phosphor-icons/react';
import { useMemo, useState } from 'react';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import SalesGrid, { InvoiceRow as SalesInvoiceRow, Stats as SalesStats, Store as SalesStore, User as SalesUser } from '@/components/Sales/SalesGrid';
import ExpensesGrid, { ExpenseRow } from '@/components/Sales/ExpensesGrid';
import { CreateSalesForm } from '@/pages/sales/create-sales';
import type { Props as CreateProps } from '@/pages/sales/create-sales';
import { formatCurrency } from '@/lib/utils';
import AnnouncementManagement from '@/components/announcements/AnnouncementManagement';
import AnnouncementDisplay from '@/components/announcements/AnnouncementDisplay';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Penjualan',
        href: '#'
    },
    {
        title: 'Invoices',
    href: '/sales',
    },
];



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

export default function Index({
    invoices,
    stats,
    stores = [],
    user,
    expenses = [],
    createStores = [],
    paymentMethods = [],
    paymentDescriptions = [],
    isSuperAdmin = false,
    announcements = [],
    allAnnouncements = []
}: {
    invoices: SalesInvoiceRow[],
    stats: SalesStats,
    stores?: SalesStore[],
    user: SalesUser,
    expenses?: ExpenseRow[],
    createStores?: CreateProps['stores'],
    paymentMethods?: CreateProps['paymentMethods'],
    paymentDescriptions?: CreateProps['paymentDescriptions'],
    isSuperAdmin?: boolean,
    announcements?: Announcement[],
    allAnnouncements?: Announcement[]
}) {
    const [tab, setTab] = useState<'penjualan' | 'pengeluaran' | 'buat' | 'pengumuman'>('penjualan');
    const [statsMode, setStatsMode] = useState<'nominal' | 'qty'>('nominal');
    const totalExpense = useMemo(() => expenses.reduce((sum, r) => sum + Number(r.total || 0), 0), [expenses]);

    const deleteExpense = async (id: number) => {
        // call finance expenses delete route and reload all props for consistency
        try {
            await fetch(route('finance.expenses.delete', { id }), {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '', 'Accept': 'application/json' },
            });
            router.reload();
        } catch {
            // ignore; errors will be shown by backend flash if any
        }
    };

    return (
        <>
            <Head title="Penjualan" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-12 overflow-x-auto">
                {/* Display announcements for non-superadmin users */}
                {!isSuperAdmin && announcements.length > 0 && (
                    <AnnouncementDisplay announcements={announcements} />
                )}

                <Tabs value={tab} onValueChange={(v) => setTab(v as 'penjualan' | 'pengeluaran' | 'buat' | 'pengumuman')} className="mb-4">
                    <TabsList className='flex w-full gap-4 h-full'>
                        <TabsTrigger value="penjualan" className='flex-1 cursor-pointer data-[state=active]:bg-transparent dark:data-[state=active]:bg-transparent data-[state=active]:shadow-none data-[state=active]:border-none px-0'>
                            <Card className={`w-full hover:bg-primary hover:text-primary-foreground transition-colors ${tab === 'penjualan' ? 'bg-primary text-primary-foreground' : ''}`}>
                                <CardContent className='relative flex items-center justify-between pr-20'>
                                    <div className={`p-2 rounded-xl bg-background text-primary`}>
                                        <InvoiceIcon className='size-6' />
                                    </div>
                                    <div className='flex flex-col items-end gap-1'>
                                        <div className='flex items-center gap-2'>
                                            <span className='block'>Total Penjualan</span>
                                        </div>
                                        <span className='block font-semibold text-2xl'>
                                            {statsMode === 'nominal' ? formatCurrency(stats.total_sales) : (`${stats.total_qty ?? 0} Pcs`)}
                                        </span>
                                    </div>
                                    <div className="absolute right-4 top-1/2 -translate-y-1/2 flex flex-col items-center gap-2 text-xs text-muted-foreground">
                                        <div
                                            role="switch"
                                            aria-checked={statsMode === 'nominal'}
                                            tabIndex={0}
                                            onClick={(e) => { e.stopPropagation(); setStatsMode(statsMode === 'nominal' ? 'qty' : 'nominal'); }}
                                            onKeyDown={(e) => {
                                                if (e.key === 'Enter' || e.key === ' ') {
                                                    e.preventDefault();
                                                    e.stopPropagation();
                                                    setStatsMode(statsMode === 'nominal' ? 'qty' : 'nominal');
                                                }
                                            }}
                                            className={`inline-flex h-[1.15rem] w-8 shrink-0 items-center rounded-full border border-transparent shadow-xs transition-all outline-none rotate-90 origin-center cursor-pointer focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 ${statsMode === 'nominal' ? 'bg-green-700' : 'bg-input dark:bg-input/80'}`}
                                            aria-label="Toggle nominal/qty"
                                        >
                                            <div className={`bg-white pointer-events-none block size-4 rounded-full ring-0 transition-transform ${statsMode === 'nominal' ? 'translate-x-[calc(100%-2px)]' : 'translate-x-0'}`} />
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                        </TabsTrigger>
                        <TabsTrigger value="pengeluaran" className='flex-1 cursor-pointer data-[state=active]:bg-transparent dark:data-[state=active]:bg-transparent data-[state=active]:shadow-none data-[state=active]:border-none px-0'>
                            <Card className={`w-full hover:bg-primary hover:text-primary-foreground transition-colors ${tab === 'pengeluaran' ? 'bg-primary text-primary-foreground' : ''}`}>
                                <CardContent className='flex items-center justify-between'>
                                    <div className={`p-2 rounded-xl bg-background text-primary`}>
                                        <HandCoinsIcon className='size-6' />
                                    </div>
                                    <div className='flex flex-col items-end gap-2'>
                                        <span className='block'>Total Pengeluaran</span>
                                        <span className='block font-semibold text-2xl'>{formatCurrency(totalExpense)}</span>
                                    </div>
                                </CardContent>
                            </Card>
                        </TabsTrigger>
                        {user?.role === 'super_admin' && (
                            <>
                                <TabsTrigger value="pengumuman" className='flex-1 cursor-pointer data-[state=active]:bg-transparent dark:data-[state=active]:bg-transparent data-[state=active]:shadow-none data-[state=active]:border-none px-0'>
                                    <Card className={`w-full hover:bg-primary hover:text-primary-foreground transition-colors ${tab === 'pengumuman' ? 'bg-primary text-primary-foreground' : ''}`}>
                                        <CardContent className='flex items-center justify-between'>
                                            <div className={`p-2 rounded-xl bg-background text-primary`}>
                                                <MegaphoneIcon className='size-6' />
                                            </div>
                                            <div className='flex flex-col items-end gap-2'>
                                                <span className='block font-semibold text-2xl py-3'>Pengumuman</span>
                                            </div>
                                        </CardContent>
                                    </Card>
                                </TabsTrigger>
                                <TabsTrigger value="buat" className='flex-1 cursor-pointer data-[state=active]:bg-transparent dark:data-[state=active]:bg-transparent data-[state=active]:shadow-none data-[state=active]:border-none px-0'>
                                    <Card className={`w-full hover:bg-primary hover:text-primary-foreground transition-colors ${tab === 'buat' ? 'bg-primary text-primary-foreground' : ''}`}>
                                        <CardContent className='flex items-center justify-between'>
                                            <div className={`p-2 rounded-xl bg-background text-primary`}>
                                                <PlusIcon className='size-6' />
                                            </div>
                                            <div className='flex flex-col items-end gap-2'>
                                                <span className='block font-semibold text-2xl py-3'>Input Penjualan</span>
                                            </div>
                                        </CardContent>
                                    </Card>
                                </TabsTrigger>
                            </>
                        )}
                        {user?.role === 'admin_toko' && (
                            <TabsTrigger value="buat" className='flex-1 cursor-pointer data-[state=active]:bg-transparent dark:data-[state=active]:bg-transparent data-[state=active]:shadow-none data-[state=active]:border-none px-0'>
                                <Card className={`w-full hover:bg-primary hover:text-primary-foreground transition-colors ${tab === 'buat' ? 'bg-primary text-primary-foreground' : ''}`}>
                                    <CardContent className='flex items-center justify-between'>
                                        <div className={`p-2 rounded-xl bg-background text-primary`}>
                                            <PlusIcon className='size-6' />
                                        </div>
                                        <div className='flex flex-col items-end gap-2'>
                                            <span className='block font-semibold text-2xl py-3'>Input Penjualan</span>
                                        </div>
                                    </CardContent>
                                </Card>
                            </TabsTrigger>
                        )}
                    </TabsList>

                    <TabsContent value="penjualan">
                        <SalesGrid invoices={invoices} stats={stats} stores={stores} user={user} showHeaderCard={false} statsMode={statsMode} onChangeStatsMode={setStatsMode} />
                    </TabsContent>
                    <TabsContent value="pengeluaran">
                        <ExpensesGrid rows={expenses} onDelete={deleteExpense} stores={stores} user={user} />
                    </TabsContent>
                    {user?.role === 'super_admin' && (
                        <>
                            <TabsContent value="pengumuman">
                                <AnnouncementManagement announcements={allAnnouncements} />
                            </TabsContent>
                            <TabsContent value="buat">
                                <CreateSalesForm stores={createStores} paymentMethods={paymentMethods} paymentDescriptions={paymentDescriptions} />
                            </TabsContent>
                        </>
                    )}
                    {user?.role === 'admin_toko' && (
                        <TabsContent value="buat">
                            <CreateSalesForm stores={createStores} paymentMethods={paymentMethods} paymentDescriptions={paymentDescriptions} />
                        </TabsContent>
                    )}
                </Tabs>
            </div>
        </>
    );
}

Index.layout = (page: React.ReactNode) => <AppLayout children={page} breadcrumbs={breadcrumbs} />;
