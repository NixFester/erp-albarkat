<?php

use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantSize;
use App\Models\Store;
use App\Models\User;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    $this->main = Store::create(['name' => 'Gudang Utama', 'is_main' => true]);
    $this->branch = Store::create(['name' => 'Toko Cabang 1', 'is_main' => false]);
    $this->admin = User::factory()->create(['username' => 'gudang', 'role' => 'admin_gudang', 'store_id' => $this->main->id]);
});

function importRow(array $overrides = []): array
{
    return array_merge([
        'row' => 2,
        'merk' => 'Al-Abeer',
        'varian' => 'Klasik',
        'ketebalan' => '12mm',
        'ukuran' => '120cm x 600cm',
        'harga' => 1500000,
        'qty' => 10,
        'toko' => '',
    ], $overrides);
}

test('only warehouse admins can import', function () {
    $user = User::factory()->create(['username' => 'toko', 'role' => 'admin_toko', 'store_id' => $this->branch->id]);

    $this->actingAs($user)->postJson('/gudang/products/import', ['rows' => [importRow()]])->assertForbidden();
    $this->actingAs($user)->getJson('/gudang/products/import/stores')->assertForbidden();
});

test('dry run previews without writing', function () {
    $this->actingAs($this->admin)
        ->postJson('/gudang/products/import', ['dry_run' => true, 'rows' => [importRow()]])
        ->assertOk()
        ->assertJsonPath('summary.new', 1)
        ->assertJsonPath('rows.0.status', 'new');

    expect(Product::count())->toBe(0);
});

test('imports merk, varian, sizes and stock per store', function () {
    $rows = [
        importRow(['row' => 2]),
        importRow(['row' => 3, 'toko' => 'toko cabang 1', 'qty' => 4]),
        importRow(['row' => 4, 'ukuran' => '200cm x 300cm', 'harga' => 'Rp 2.000.000', 'qty' => '']),
        importRow(['row' => 5, 'merk' => ' al-abeer ', 'varian' => 'Modern', 'ketebalan' => '']),
    ];

    $this->actingAs($this->admin)
        ->postJson('/gudang/products/import', ['rows' => $rows])
        ->assertOk()
        ->assertJsonPath('created.products', 1)
        ->assertJsonPath('created.variants', 2)
        ->assertJsonPath('created.sizes', 3);

    $size = ProductVariantSize::where('size', '120cm x 600cm')->whereHas('variant', fn ($q) => $q->where('name', 'Klasik'))->first();
    expect(Product::count())->toBe(1)
        ->and((float) ProductVariantSize::where('size', '200cm x 300cm')->value('price'))->toBe(2000000.0)
        ->and(Inventory::where('product_variant_size_id', $size->id)->where('store_id', $this->main->id)->value('qty'))->toBe(10)
        ->and(Inventory::where('product_variant_size_id', $size->id)->where('store_id', $this->branch->id)->value('qty'))->toBe(4)
        ->and(ProductVariant::where('name', 'Modern')->value('ketebalan'))->toBeNull();
});

test('existing sizes are skipped and never overwritten', function () {
    $product = Product::create(['name' => 'Al-Abeer']);
    $variant = $product->variants()->create(['name' => 'Klasik', 'ketebalan' => '12mm']);
    $variant->sizes()->create(['size' => '120cm x 600cm', 'price' => 999]);

    $this->actingAs($this->admin)
        ->postJson('/gudang/products/import', ['rows' => [
            importRow(['row' => 2, 'ukuran' => '120CM X 600CM']),
            importRow(['row' => 3, 'ukuran' => '300cm x 400cm']),
        ]])
        ->assertOk()
        ->assertJsonPath('summary.skip', 1)
        ->assertJsonPath('created.products', 0)
        ->assertJsonPath('created.variants', 0)
        ->assertJsonPath('created.sizes', 1);

    expect((float) ProductVariantSize::where('size', '120cm x 600cm')->value('price'))->toBe(999.0);
});

test('any invalid row rejects the whole file', function () {
    $this->actingAs($this->admin)
        ->postJson('/gudang/products/import', ['rows' => [
            importRow(['row' => 2]),
            importRow(['row' => 3, 'merk' => '', 'harga' => 'abc']),
            importRow(['row' => 4, 'toko' => 'Toko Tidak Ada', 'ukuran' => 'X']),
            importRow(['row' => 5]),
            importRow(['row' => 6, 'ukuran' => '1x1', 'qty' => -1]),
        ]])
        ->assertStatus(422)
        ->assertJsonPath('summary.error', 4)
        ->assertJsonPath('rows.1.status', 'error')
        ->assertJsonPath('rows.3.message', 'Duplikat dengan baris 2');

    expect(Product::count())->toBe(0);
});

test('main warehouse aliases resolve to the main store', function () {
    $this->main->update(['name' => 'AL BARKAT PUSAT']);

    $this->actingAs($this->admin)
        ->postJson('/gudang/products/import', ['dry_run' => true, 'rows' => [
            importRow(['row' => 2, 'toko' => 'Gudang Utama']),
            importRow(['row' => 3, 'ukuran' => '1x1', 'toko' => 'PUSAT']),
        ]])
        ->assertOk()
        ->assertJsonPath('rows.0.toko', 'AL BARKAT PUSAT')
        ->assertJsonPath('rows.1.toko', 'AL BARKAT PUSAT')
        ->assertJsonPath('summary.new', 2);
});

test('stores can be referenced by code, with or without spaces', function () {
    $this->branch->update(['code' => 'JKT 01']);

    $this->actingAs($this->admin)
        ->postJson('/gudang/products/import', ['dry_run' => true, 'rows' => [
            importRow(['row' => 2, 'toko' => 'jkt 01']),
            importRow(['row' => 3, 'ukuran' => '1x1', 'toko' => 'JKT01']),
        ]])
        ->assertOk()
        ->assertJsonPath('rows.0.toko', 'Toko Cabang 1')
        ->assertJsonPath('rows.1.toko', 'Toko Cabang 1');
});

test('stores endpoint lists stores for the template', function () {
    $this->actingAs($this->admin)
        ->getJson('/gudang/products/import/stores')
        ->assertOk()
        ->assertJsonCount(2, 'stores')
        ->assertJsonPath('stores.0.name', 'Gudang Utama')
        ->assertJsonPath('default_store', 'Gudang Utama');
});
