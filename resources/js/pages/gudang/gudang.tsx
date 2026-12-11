import MasterProductGrid from '@/components/gudang/master-product-grid';
import ProductTransferForm from '@/components/gudang/product-transfer-form';
import StockOutGrid from '@/components/gudang/stock-out-grid';
import StockInGrid from '@/components/gudang/stock-in-grid';
import { Card, CardContent } from '@/components/ui/card';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import AppLayout from '@/layouts/app-layout';
import { BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { BoxArrowDownIcon, BoxArrowUpIcon, PackageIcon, PlusIcon } from '@phosphor-icons/react';

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Gudang',
        href: '/gudang',
    },
];

interface Store { id: number; name: string }
interface User { id: number; name: string; store?: { id: number; is_main: boolean } }

const VALID_TABS = ['master-product', 'stock-out', 'stock-in', 'add-new'] as const;

export default function Gudang({ totalProduct = 0, totalOutgoing = 0, totalIncoming = 0, stores = [], user }: { totalProduct?: number; totalOutgoing?: number; totalIncoming?: number; stores?: Store[]; user: User }) {
    const [tab, setTab] = useState(() => {
        if (typeof window === 'undefined') return 'master-product';
        const param = new URLSearchParams(window.location.search).get('tab');
        return param && (VALID_TABS as readonly string[]).includes(param) ? param : 'master-product';
    });

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Gudang" />
            <div className="flex h-full flex-1 flex-col gap-4 rounded-xl p-12 overflow-x-auto">
                <Tabs value={tab} onValueChange={setTab} className="mb-4">
                    <TabsList className='flex w-full gap-4 h-full'>
                        <TabsTrigger value="master-product" className='flex-1 cursor-pointer data-[state=active]:bg-transparent dark:data-[state=active]:bg-transparent data-[state=active]:shadow-none data-[state=active]:border-none px-0'>
                            <Card className={`w-full hover:bg-primary hover:text-primary-foreground transition-colors ${tab === 'master-product' ? 'bg-primary text-primary-foreground' : ''}`}>
                                <CardContent className='flex items-center justify-between'>
                                    <div className={`p-2 rounded-xl bg-background text-primary`}>
                                        <PackageIcon className='size-6' />
                                    </div>
                                    <div className='flex flex-col items-end gap-2'>
                                        <span className='block'>Total Karpet</span>
                                        <span className='block font-semibold text-2xl'>{totalProduct}</span>
                                    </div>
                                </CardContent>
                            </Card>
                        </TabsTrigger>
                        <TabsTrigger value="stock-out" className='flex-1 cursor-pointer data-[state=active]:bg-transparent dark:data-[state=active]:bg-transparent data-[state=active]:shadow-none data-[state=active]:border-none px-0'>
                            <Card className={`w-full hover:bg-primary hover:text-primary-foreground transition-colors ${tab === 'stock-out' ? 'bg-primary text-primary-foreground' : ''}`}>
                                <CardContent className='flex items-center justify-between'>
                                    <div className={`p-2 rounded-xl bg-background text-primary`}>
                                        <BoxArrowUpIcon className='size-6' />
                                    </div>
                                    <div className='flex flex-col items-end gap-2'>
                                        <span className='block'>Barang Keluar</span>
                                        <span className='block font-semibold text-2xl'>{totalOutgoing}</span>
                                    </div>
                                </CardContent>
                            </Card>
                        </TabsTrigger>
                        <TabsTrigger value="stock-in" className='flex-1 cursor-pointer data-[state=active]:bg-transparent dark:data-[state=active]:bg-transparent data-[state=active]:shadow-none data-[state=active]:border-none px-0'>
                            <Card className={`w-full hover:bg-primary hover:text-primary-foreground transition-colors ${tab === 'stock-in' ? 'bg-primary text-primary-foreground' : ''}`}>
                                <CardContent className='flex items-center justify-between'>
                                    <div className={`p-2 rounded-xl bg-background text-primary`}>
                                        <BoxArrowDownIcon className='size-6' />
                                    </div>
                                    <div className='flex flex-col items-end gap-2'>
                                        <span className='block'>Barang Masuk</span>
                                        <span className='block font-semibold text-2xl'>{totalIncoming}</span>
                                    </div>
                                </CardContent>
                            </Card>
                        </TabsTrigger>
                        <TabsTrigger value="add-new" className='cursor-pointer data-[state=active]:bg-transparent dark:data-[state=active]:bg-transparent data-[state=active]:shadow-none data-[state=active]:border-none px-0 w-30 min-w-30 max-w-30 h-30 min-h-30 max-h-30 aspect-square shrink-0'>
                            <Card className={`h-full w-full flex items-center justify-center hover:bg-primary hover:text-primary-foreground transition-colors ${tab === 'add-new' ? 'bg-primary text-primary-foreground' : ''}`}>
                                <CardContent className='flex items-center justify-center p-0'>
                                    <PlusIcon className='size-8' />
                                </CardContent>
                            </Card>
                        </TabsTrigger>
                    </TabsList>
                    <TabsContent value="master-product">
                        <MasterProductGrid />
                    </TabsContent>
                    <TabsContent value="stock-out">
                        <StockOutGrid stores={stores} user={user} />
                    </TabsContent>
                    <TabsContent value="stock-in">
                        <StockInGrid stores={stores} user={user} />
                    </TabsContent>
                    <TabsContent value="add-new">
                        <ProductTransferForm />
                    </TabsContent>
                </Tabs>
            </div>
        </AppLayout>
    );
}
