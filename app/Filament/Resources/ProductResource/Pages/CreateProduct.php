<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Filament\Resources\SupplierPurchaseResource;
use App\Filament\Support\BranchScope;
use App\Filament\Support\QtyFormatter;
use App\Models\Product;
use App\Models\ProductVariantSize;
use App\Models\Store;
use App\Services\InventoryService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected static ?string $title = 'Tambah Karpet Baru';

    public bool $fromPurchase = false;

    public ?int $existingProductId = null;

    public ?int $duplicateProductId = null;

    public ?string $duplicateProductName = null;

    /**
     * @var array<int>
     */
    public array $existingSizeIdsBeforeEdit = [];

    public ?int $resolvedStockStoreId = null;

    /**
     * @var array<int, bool>
     */
    protected array $appliedStockSizeIds = [];

    public function mount(): void
    {
        $this->fromPurchase = request()->boolean('from_purchase') && session()->has('supplier_purchase_draft');

        parent::mount();
    }

    public function defaultForm(Schema $schema): Schema
    {
        $existingRecord = $this->existingProductId
            ? Product::find($this->existingProductId)
            : null;

        return parent::defaultForm($schema)
            ->model($existingRecord ?? $this->getModel())
            ->operation($existingRecord ? 'edit' : 'create');
    }

    public function getTitle(): string|Htmlable
    {
        if ($this->existingProductId !== null) {
            return 'Ubah / Tambah Varian Merk Karpet';
        }

        if ($this->fromPurchase) {
            return 'Tambah Karpet Baru (Untuk Pembelian Supplier)';
        }

        return 'Tambah Karpet Baru';
    }

    public function canCreateAnother(): bool
    {
        if ($this->fromPurchase || $this->existingProductId !== null) {
            return false;
        }

        return parent::canCreateAnother();
    }

    protected function getCreateFormAction(): Action
    {
        $action = parent::getCreateFormAction();

        if ($this->fromPurchase) {
            return $action->label('Simpan & Gunakan di Pembelian');
        }

        if ($this->existingProductId !== null) {
            return $action->label('Simpan Perubahan Merk');
        }

        return $action;
    }

    protected function getCancelFormAction(): Action
    {
        if ($this->fromPurchase) {
            return Action::make('cancel')
                ->label('Kembali ke Beli dari Supplier')
                ->url(SupplierPurchaseResource::getUrl('create', ['returned_from_product' => 1]))
                ->color('gray');
        }

        return parent::getCancelFormAction();
    }

    public function checkDuplicateBrand(?string $brandName): void
    {
        $normalized = mb_strtolower(trim((string) $brandName));

        if ($normalized === '') {
            $this->duplicateProductId = null;
            $this->duplicateProductName = null;

            return;
        }

        $existing = Product::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [$normalized])
            ->first();

        if (! $existing) {
            return;
        }

        if ($this->existingProductId !== null && (int) $existing->id === (int) $this->existingProductId) {
            return;
        }

        $this->duplicateProductId = (int) $existing->id;
        $this->duplicateProductName = $existing->name;

        $this->mountAction('confirmExistingBrand');
    }

    public function confirmExistingBrandAction(): Action
    {
        return Action::make('confirmExistingBrand')
            ->requiresConfirmation()
            ->modalIcon('heroicon-o-exclamation-triangle')
            ->modalIconColor('warning')
            ->color('warning')
            ->modalHeading('Merk Karpet Sudah Terdaftar')
            ->modalDescription(fn (): string => "Merk karpet \"{$this->duplicateProductName}\" sudah ada di database. Apakah Anda ingin menggunakan merk ini dan mengisi detail varian serta ukurannya secara otomatis (mode edit)?")
            ->modalSubmitActionLabel('Ya, Gunakan & Edit Merk Ini')
            ->modalCancelAction(false)
            ->extraModalFooterActions([
                Action::make('rejectExistingBrand')
                    ->label('Tidak, Masukkan Merk Lain')
                    ->color('gray')
                    ->cancelParentActions()
                    ->action(fn () => $this->rejectExistingBrand()),
            ])
            ->action(fn () => $this->adoptExistingBrand());
    }

    public function adoptExistingBrand(): void
    {
        if (! $this->duplicateProductId) {
            return;
        }

        $existing = Product::with('variants.sizes')->find($this->duplicateProductId);
        if (! $existing) {
            return;
        }

        $this->existingSizeIdsBeforeEdit = $existing->variants
            ->flatMap->sizes
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $this->existingProductId = (int) $existing->id;
        $this->duplicateProductName = $existing->name;

        $currentStockStoreId = $this->data['stock_store_id']
            ?? ProductResource::scopedStoreId()
            ?? BranchScope::defaultStoreId();

        $this->form->model($existing)->operation('edit')->fill([
            ...$existing->attributesToArray(),
            'stock_store_id' => $currentStockStoreId,
        ]);

        Notification::make()
            ->info()
            ->title('Detail merk otomatis dimuat')
            ->body("Anda sekarang berada di mode edit untuk merk \"{$existing->name}\". Tambahkan atau ubah varian/ukuran lalu simpan.")
            ->send();
    }

    public function rejectExistingBrand(): void
    {
        $this->data['name'] = '';
        $this->duplicateProductId = null;
        $this->duplicateProductName = null;

        Notification::make()
            ->warning()
            ->title('Silakan masukkan merk karpet lain')
            ->body('Nama merk yang Anda masukkan sudah terdaftar. Silakan ketik nama merk karpet lain yang berbeda.')
            ->send();
    }

    protected function beforeValidate(): void
    {
        $this->appliedStockSizeIds = [];
        $this->resolvedStockStoreId = $this->resolveStockStoreId($this->data['stock_store_id'] ?? null);
    }

    protected function beforeCreate(): void
    {
        if ($this->existingProductId !== null) {
            return;
        }

        $normalized = mb_strtolower(trim((string) ($this->data['name'] ?? '')));
        if ($normalized === '') {
            return;
        }

        $existing = Product::query()
            ->whereRaw('LOWER(TRIM(name)) = ?', [$normalized])
            ->first();

        if ($existing) {
            $this->duplicateProductId = (int) $existing->id;
            $this->duplicateProductName = $existing->name;

            $this->mountAction('confirmExistingBrand');

            $this->halt();
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $this->resolvedStockStoreId = $this->resolveStockStoreId($data['stock_store_id'] ?? null);
        unset($data['stock_store_id']);

        $data['name'] = trim((string) ($data['name'] ?? ''));

        if ($this->existingProductId !== null) {
            $product = Product::findOrFail($this->existingProductId);
            $product->update([
                'name' => $data['name'] !== '' ? $data['name'] : $product->name,
            ]);

            return $product;
        }

        return parent::handleRecordCreation($data);
    }

    protected function afterCreate(): void
    {
        if (! $this->fromPurchase && ! session()->has('supplier_purchase_draft')) {
            return;
        }

        $product = $this->record->fresh(['variants.sizes']);
        if (! $product) {
            return;
        }

        $allSizes = $product->variants
            ->flatMap->sizes
            ->sortByDesc('id')
            ->values();

        $newSize = $allSizes->first(
            fn ($size): bool => ! in_array((int) $size->id, $this->existingSizeIdsBeforeEdit, true)
        ) ?? $allSizes->first();

        if ($newSize) {
            session([
                'supplier_purchase_new_size_id' => (int) $newSize->id,
                'supplier_purchase_new_product_name' => $product->name,
            ]);
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->existingProductId !== null
            ? 'Data merk karpet berhasil diperbarui'
            : 'Karpet baru berhasil ditambahkan';
    }

    protected function getRedirectUrl(): string
    {
        if ($this->fromPurchase || session()->has('supplier_purchase_draft')) {
            return SupplierPurchaseResource::getUrl('create', ['returned_from_product' => 1]);
        }

        if (! ProductResource::canView($this->record)) {
            return SupplierPurchaseResource::getUrl();
        }

        return parent::getRedirectUrl();
    }

    protected function resolveStockStoreId(mixed $selectedStoreId): ?int
    {
        if (! ProductResource::canInputInitialStock($this)) {
            return null;
        }

        if (ProductResource::canViewAllStoreStocks()) {
            $storeId = is_numeric($selectedStoreId) ? (int) $selectedStoreId : null;

            if ($storeId && Store::whereKey($storeId)->exists()) {
                return $storeId;
            }

            return BranchScope::defaultStoreId();
        }

        return ProductResource::scopedStoreId();
    }

    public function applyInitialStock(ProductVariantSize $size, mixed $rawQty): void
    {
        if (! ProductResource::canInputInitialStock($this) || ! $this->resolvedStockStoreId) {
            return;
        }

        $sizeId = (int) $size->id;
        if (isset($this->appliedStockSizeIds[$sizeId])) {
            return;
        }

        $qty = QtyFormatter::parse($rawQty);
        if ($qty <= 0) {
            return;
        }

        $this->appliedStockSizeIds[$sizeId] = true;

        app(InventoryService::class)->increment($this->resolvedStockStoreId, $sizeId, $qty);
    }
}
