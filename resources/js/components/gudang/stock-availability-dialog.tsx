import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useQuery } from '@tanstack/react-query';
import React from 'react';
import DataGrid, { Column, FilterRow, HeaderFilter, Pager, Paging } from 'devextreme-react/data-grid';
import { Skeleton } from '@/components/ui/skeleton';

interface StockAvailabilityDialogProps {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    variant: any;
}

export default function StockAvailabilityDialog({ open, onOpenChange, variant }: StockAvailabilityDialogProps) {
    const {
        data: variantAvailability,
        isFetching: isFetchingAvailability,
    } = useQuery({
        queryKey: ['variant-availability', variant?.id],
        queryFn: async () => {
            if (!variant) return null;
            const res = await fetch(`/gudang/variant/${variant.id}/availability`);
            const data = await res.json();
            return data.variant;
        },
        enabled: !!variant && open,
    });

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent className="min-w-[90vw]">
                <DialogHeader>
                    <DialogTitle className=''>{variant?.name}</DialogTitle>
                    <DialogDescription className='sr-only'>Ketersediaan Stok di setiap Toko per Ukuran</DialogDescription>
                </DialogHeader>
                <div className='overflow-x-auto'>
                    {isFetchingAvailability ? (
                        <div className='space-y-4'>
                            {[...Array(4)].map((_, i) => {
                                return (
                                    <div key={i} className='flex gap-6'>
                                        {[...Array(4)].map((_, j) => {
                                            return <Skeleton key={j} className="w-1/4 h-12" />
                                        })}
                                    </div>
                                )
                            }
                            )
                            }
                        </div>
                    ) : variantAvailability ? (
                        <DataGrid
                            dataSource={getStoreRows(variantAvailability)}
                            showBorders
                            columnAutoWidth
                            hoverStateEnabled
                            showRowLines
                            rowAlternationEnabled
                        >
                            <FilterRow
                                visible={true} />
                            <HeaderFilter visible={true} />
                            <Paging defaultPageSize={10} />
                            <Pager
                                visible={true}
                                allowedPageSizes={[5, 10, 20]}
                                showPageSizeSelector={true}
                                showInfo={true}
                                showNavigationButtons={true} />
                            <Column dataField="store" caption="Toko Cabang" allowFiltering />
                            <Column caption='Stok Tersedia' alignment='center'>
                                {variantAvailability.sizes.map((size) => (
                                    <Column
                                        allowFiltering={false}
                                        key={size.id}
                                        dataField={`size_${size.id}`}
                                        caption={size.size}
                                        cellRender={({ data }) => data[`size_${size.id}`] ?? 0}
                                    />
                                ))}
                            </Column>
                        </DataGrid>
                    ) : null}
                </div>
            </DialogContent>
        </Dialog>
    );
}

// Helper to transform API data to DataGrid rows
function getStoreRows(variantAvailability: any) {
    // Collect all unique stores
    const storeMap: Record<string, any> = {};
    variantAvailability.sizes.forEach((size: any) => {
        size.inventories.forEach((inv: any) => {
            if (!storeMap[inv.store]) {
                storeMap[inv.store] = { store: inv.store };
            }
            storeMap[inv.store][`size_${size.id}`] = inv.qty;
        });
    });
    return Object.values(storeMap);
}
