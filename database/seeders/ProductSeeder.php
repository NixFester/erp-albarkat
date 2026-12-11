<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Store;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantSize;
use App\Models\Inventory;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        $products = [
            'Al-Abeer',
            'Al Mubarak',
            'Abstract',
            'Afghan Beljik',
            'Irani',
            'Vintage Minimalist',
        ];
        $sizes = [
            ['size' => '120cm x 600cm', 'price' => 1500000],
            ['size' => '120cm x 1200cm', 'price' => 2500000],
            ['size' => '200cm x 300cm', 'price' => 2000000],
        ];
        $images = [
            'al-abeer.jpg',
            'afghan-beljik.jpeg',
            'abstrak.jpg',
            'qatar.jpg',
            'vintage.jpeg'
        ];
        $variantsCount = 2;
        $ketebalanOptions = ['14mm', '16mm'];

        // Create products only once
        $productMap = [];
        foreach ($products as $productName) {
            $product = Product::firstOrCreate(['name' => $productName]);
            $productMap[$productName] = $product;
        }

        // Create variants only once per product
        $variantMap = [];
        foreach ($products as $productName) {
            $product = $productMap[$productName];
            for ($v = 1; $v <= $variantsCount; $v++) {
                $variantName = $productName . ' ' . $v;
                $image = $images[array_rand($images)];
                $variant = ProductVariant::firstOrCreate([
                    'product_id' => $product->id,
                    'name' => $variantName,
                ], [
                    'ketebalan' => $ketebalanOptions[($v-1)%count($ketebalanOptions)],
                    'image' => '/images/' . $image,
                ]);
                $variantMap[$productName][$variantName] = $variant;
            }
        }

        // Create sizes only once per variant
        $variantSizeMap = [];
        foreach ($products as $productName) {
            for ($v = 1; $v <= $variantsCount; $v++) {
                $variantName = $productName . ' ' . $v;
                $variant = $variantMap[$productName][$variantName];
                foreach ($sizes as $size) {
                    $variantSize = ProductVariantSize::firstOrCreate([
                        'product_variant_id' => $variant->id,
                        'size' => $size['size'],
                        'price' => $size['price'],
                    ]);
                    $variantSizeMap[$variant->id][$size['size']] = $variantSize;
                }
            }
        }

        foreach (Store::all() as $store) {
            foreach ($products as $productName) {
                for ($v = 1; $v <= $variantsCount; $v++) {
                    $variantName = $productName . ' ' . $v;
                    $variant = $variantMap[$productName][$variantName];
                    foreach ($sizes as $size) {
                        $variantSize = $variantSizeMap[$variant->id][$size['size']];
                        $randomQty = rand(1, 20); // randomize qty between 1 and 20
                        Inventory::firstOrCreate([
                            'product_variant_size_id' => $variantSize->id,
                            'store_id' => $store->id,
                        ], [
                            'qty' => $randomQty,
                        ]);
                    }
                }
            }
        }
    }
}
