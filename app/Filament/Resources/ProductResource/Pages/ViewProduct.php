<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Filament\Support\BranchScope;
use App\Filament\Support\QtyFormatter;
use App\Models\ProductVariant;
use App\Models\Store;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Facades\Auth;

class ViewProduct extends ViewRecord
{
    protected static string $resource = ProductResource::class;

    protected string $view = 'filament.products.view-product';

    public ?int $selectedVariantId = null;

    public bool $showAvailabilityModal = false;

    public function getTitle(): string
    {
        return $this->record->name ?? 'Detail Karpet';
    }

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->icon('heroicon-o-pencil-square')
                ->label('Ubah Karpet'),
            DeleteAction::make()
                ->icon('heroicon-o-trash')
                ->label('Hapus Karpet')
                ->before(function ($record): void {
                    $record->deleted_by = Auth::id();
                    $record->saveQuietly();
                })
                ->successRedirectUrl(ProductResource::getUrl()),
            Action::make('kembali')
                ->icon('heroicon-o-arrow-left')
                ->label('Kembali ke Daftar')
                ->color('gray')
                ->url(ProductResource::getUrl()),
        ];
    }

    public function openAvailability(int $variantId): void
    {
        if (! ProductResource::canViewAllStoreStocks()) {
            return;
        }

        $this->selectedVariantId = $variantId;
        $this->showAvailabilityModal = true;
    }

    public function closeAvailability(): void
    {
        $this->showAvailabilityModal = false;
        $this->selectedVariantId = null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getAvailabilityData(): ?array
    {
        if (! ProductResource::canViewAllStoreStocks() || ! $this->selectedVariantId) {
            return null;
        }

        $variant = ProductVariant::with(['product', 'sizes.inventory.store'])->find($this->selectedVariantId);
        if (! $variant) {
            return null;
        }

        $stores = Store::orderByDesc('is_main')->orderBy('name')->get(['id', 'name', 'code']);

        $sizes = [];
        foreach ($variant->sizes as $size) {
            $byStore = [];
            foreach ($size->inventory as $inv) {
                $byStore[(int) $inv->store_id] = QtyFormatter::normalize((float) $inv->qty);
            }
            $sizes[] = [
                'id' => $size->id,
                'size' => $size->size,
                'unit' => QtyFormatter::normalizeUnit($size->unit),
                'by_store' => $byStore,
                'total' => QtyFormatter::normalize(array_sum($byStore)),
            ];
        }

        return [
            'variant_name' => $variant->name,
            'product_name' => $variant->product?->name ?? '',
            'ketebalan' => $variant->ketebalan,
            'stores' => $stores,
            'sizes' => $sizes,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getVariantCards(): array
    {
        $scopedStoreId = ProductResource::scopedStoreId();

        $this->record->loadMissing([
            'variants.sizes.inventory' => function ($q) use ($scopedStoreId) {
                if ($scopedStoreId !== null) {
                    $q->where('store_id', $scopedStoreId);
                }
            },
        ]);

        $canViewCostPrice = ProductResource::canViewCostPrice();

        return $this->record->variants->map(function ($variant) use ($canViewCostPrice) {
            return [
                'id' => $variant->id,
                'name' => $variant->name,
                'ketebalan' => $variant->ketebalan,
                'image_url' => BranchScope::attachmentUrl($variant->image),
                'sizes' => $variant->sizes->map(fn ($size) => [
                    'id' => $size->id,
                    'size' => $size->size,
                    'unit' => QtyFormatter::normalizeUnit($size->unit),
                    'original_price' => ($size->price !== null && (float) $size->price > 0) ? (float) $size->price : null,
                    'cost_price' => ($canViewCostPrice && $size->cost_price !== null) ? (float) $size->cost_price : null,
                    'qty' => QtyFormatter::normalize((float) $size->inventory->sum('qty')),
                ])->all(),
            ];
        })->all();
    }
}
