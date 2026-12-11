import { useState, useEffect } from 'react';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { CommandDialog, CommandEmpty, CommandGroup, CommandInput, CommandItem, CommandList } from '@/components/ui/command';
import { Check, ChevronsUpDown } from 'lucide-react';
import { useQuery } from '@tanstack/react-query';
import axios from 'axios';
import { ScrollArea } from '../ui/scroll-area';

interface Inventory {
  qty: number;
}

interface ProductVariantSize {
  id: number;
  size: string;
  price?: number;
  qty?: number; // Direct qty property from API
  inventory?: Inventory; // Optional inventory object for backward compatibility
}

interface ProductVariant {
  id: number;
  name: string;
  ketebalan?: string;
  image?: string;
  sizes: ProductVariantSize[];
}

interface Product {
  id: number;
  name: string;
  code?: string;
  variants?: ProductVariant[];
}

interface ProductSelectModalProps {
  onProductSelect: (productId: number, variantId: number, sizeId: number, qty: number) => void;
  trigger: React.ReactNode;
  storeId?: string;
}

export default function ProductSelectModal({ onProductSelect, trigger, storeId }: ProductSelectModalProps) {
  const [open, setOpen] = useState(false);
  const [productSelectDialogOpen, setProductSelectDialogOpen] = useState(false);
  const [variantPopoverOpen, setVariantPopoverOpen] = useState(false);
  const [selectedProduct, setSelectedProduct] = useState<Product | null>(null);
  const [selectedVariant, setSelectedVariant] = useState<ProductVariant | null>(null);
  const [selectedSize, setSelectedSize] = useState<ProductVariantSize | null>(null);
  const [qty, setQty] = useState(1);

  // Fetch products list (lightweight)
  const { data: allProducts = [], isLoading: isLoadingAllProducts } = useQuery({
    queryKey: ['products-full'],
    queryFn: async () => {
      const res = await axios.get('/gudang/products/full');
      return res.data;
    },
  });

  // Fetch detailed product data only when a product is selected
  const {
    data: productDetail,
    isLoading: isLoadingProductDetail,
  } = useQuery({
    queryKey: ['product-detail', selectedProduct?.id],
    queryFn: async ({ queryKey }) => {
      if (!queryKey[1]) return null;
      const res = await axios.get(`/gudang/products/${queryKey[1]}/detail`);
      return res.data;
    },
    enabled: selectedProduct != null,
  });

  // Fetch products with inventory for selected store (if storeId provided)
  const { data: storeProducts = [] } = useQuery({
    queryKey: ['sales-products', storeId],
    queryFn: async () => {
      if (!storeId) return [];
      const res = await axios.get(`/sales/products?store_id=${storeId}`);
      return res.data;
    },
    enabled: !!storeId,
  });

  const handleConfirm = () => {
    if (selectedSize && selectedProduct && selectedVariant) {
      onProductSelect(selectedProduct.id, selectedVariant.id, selectedSize.id, qty);
      resetSelection();
      setOpen(false);
    }
  };

  const resetSelection = () => {
    setSelectedProduct(null);
    setSelectedVariant(null);
    setSelectedSize(null);
    setQty(1);
    setProductSelectDialogOpen(false);
    setVariantPopoverOpen(false);
  };

  const handleSizeSelect = (size: ProductVariantSize) => {
    setSelectedSize(size);
  };

  // Use store products if available, otherwise fall back to all products
  const displayProducts = storeProducts.length > 0 ? storeProducts : allProducts;

  // Update selectedVariant when productDetail changes
  useEffect(() => {
    if (selectedVariant && productDetail?.variants) {
      const updatedVariant = productDetail.variants.find(
        (v: ProductVariant) => v.id === selectedVariant.id
      );
      if (updatedVariant) {
        setSelectedVariant(updatedVariant);
      }
    }
  }, [productDetail, selectedVariant]);

  return (
    <Dialog open={open} onOpenChange={(newOpen) => {
      if (!newOpen) resetSelection();
      setOpen(newOpen);
    }}>
      <DialogTrigger asChild>
        {trigger}
      </DialogTrigger>
      <DialogContent className="sm:max-w-[900px]">
        <DialogHeader>
          <DialogTitle>Pilih Produk</DialogTitle>
          <DialogDescription>
            Pilih produk, varian, ukuran, dan jumlah untuk ditambahkan ke invoice
          </DialogDescription>
        </DialogHeader>

        <ScrollArea className="max-h-[90vh] p-4 space-y-6">
            <div className="space-y-6">
              {/* Product Selection */}
              <div>
                <Label className="text-sm font-medium mb-2 block">Pilih Produk</Label>
                <Button
                  variant="outline"
                  className="w-full justify-between"
                  onClick={() => setProductSelectDialogOpen(true)}
                >
                  <span>{selectedProduct ? selectedProduct.name : "Pilih Produk"}</span>
                  <ChevronsUpDown className="ml-2 h-4 w-4 shrink-0 opacity-50" />
                </Button>
              </div>
              {/* Variant Selection */}
              {selectedProduct && (
                <div>
                  <Label className="text-sm font-medium mb-2 block">Pilih Varian</Label>
                  {isLoadingProductDetail ? (
                    <div className="text-sm text-muted-foreground">Memuat varian...</div>
                  ) : (
                    <>
                      <Button
                        variant="outline"
                        className="w-full justify-between"
                        onClick={() => setVariantPopoverOpen(true)}
                        disabled={!productDetail?.variants?.length}
                      >
                        <span>{selectedVariant ? selectedVariant.name : "Pilih Varian"}</span>
                        <ChevronsUpDown className="ml-2 h-4 w-4 shrink-0 opacity-50" />
                      </Button>
                      {selectedVariant && selectedVariant.image && (
                        <div className="mt-4">
                          <p className="text-sm text-muted-foreground mb-2">Preview Varian:</p>
                          <img
                            src={selectedVariant.image}
                            alt={selectedVariant.name}
                            className="rounded-xl w-[200px] h-[300px] object-cover"
                          />
                        </div>
                      )}
                    </>
                  )}
                </div>
              )}
              {/* Size Selection */}
              {selectedVariant && (
                <div>
                  <Label className="text-sm font-medium mb-2 block">Pilih Ukuran & Jumlah</Label>
                  {/* Debug info */}
                  <div className="mb-2 text-xs text-muted-foreground">
                    Debug: Total sizes: {selectedVariant.sizes.length},
                    With inventory: {selectedVariant.sizes.filter(size => (size.qty || size.inventory?.qty || 0) > 0).length}
                  </div>
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {selectedVariant.sizes
                      .filter((size: ProductVariantSize) => {
                        const availableQty = size.qty || size.inventory?.qty || 0;
                        return availableQty > 0; // Only show sizes with available stock
                      })
                      .map((size: ProductVariantSize) => (
                        <Card
                          key={size.id}
                          className={`cursor-pointer transition-all ${
                            selectedSize?.id === size.id
                              ? 'ring-2 ring-primary bg-primary/5'
                              : 'hover:bg-accent/50'
                          }`}
                          onClick={() => handleSizeSelect(size)}
                        >
                          <CardContent className="p-4">
                            <div className="flex justify-between items-start mb-2">
                              <h4 className="font-medium">{size.size}</h4>
                              <span className="text-sm text-muted-foreground">
                                Stok: {size.qty || size.inventory?.qty || 0}
                              </span>
                            </div>
                            <p className="text-sm text-muted-foreground mb-3">
                              Harga: Rp {(size.price || 0).toLocaleString('id-ID')}
                            </p>
                            {selectedSize?.id === size.id && (
                              <div className="space-y-2">
                                <Label className="text-xs">Jumlah</Label>
                                <div className="flex items-center space-x-2">
                                  <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={(e) => {
                                      e.stopPropagation();
                                      setQty(prev => Math.max(1, prev - 1));
                                    }}
                                  >
                                    -
                                  </Button>
                                  <Input
                                    type="number"
                                    min={1}
                                    max={size.qty || size.inventory?.qty || 999}
                                    value={qty}
                                    onChange={(e: React.ChangeEvent<HTMLInputElement>) => {
                                      const value = parseInt(e.target.value);
                                      const maxQty = size.qty || size.inventory?.qty || 999;
                                      if (value > 0 && value <= maxQty) {
                                        setQty(value);
                                      }
                                    }}
                                    className="w-16 text-center"
                                    onClick={(e) => e.stopPropagation()}
                                  />
                                  <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={(e) => {
                                      e.stopPropagation();
                                      const maxQty = size.qty || size.inventory?.qty || 999;
                                      setQty(prev => Math.min(maxQty, prev + 1));
                                    }}
                                  >
                                    +
                                  </Button>
                                </div>
                              </div>
                            )}
                          </CardContent>
                        </Card>
                      ))}
                  </div>
                  {selectedVariant.sizes.length === 0 && (
                    <div className="text-center py-4 text-muted-foreground">
                      Tidak ada ukuran tersedia untuk varian ini
                    </div>
                  )}
                </div>
              )}
            </div>
            <div className="flex justify-end gap-2 mt-6">
              <Button variant="outline" onClick={() => {
                resetSelection();
                setOpen(false);
              }}>
                Batal
              </Button>
              <Button
                onClick={handleConfirm}
                disabled={!selectedSize}
              >
                Tambahkan Produk
              </Button>
            </div>
        </ScrollArea>
      </DialogContent>

      {/* Product Selection Dialog */}
      <CommandDialog open={productSelectDialogOpen} onOpenChange={setProductSelectDialogOpen}>
        <CommandInput placeholder="Cari produk..." />
        <CommandList>
          <CommandEmpty>
            <div className="text-center py-4">
              <p>Tidak ada produk ditemukan</p>
              {isLoadingAllProducts && (
                <p className="text-sm text-muted-foreground mt-2">
                  Memuat data produk...
                </p>
              )}
              {!isLoadingAllProducts && displayProducts.length === 0 && (
                <p className="text-sm text-muted-foreground mt-2">
                  Tidak ada data produk tersedia
                </p>
              )}
            </div>
          </CommandEmpty>
          <CommandGroup>
            {displayProducts.map((product: Product) => (
              <CommandItem
                key={product.id}
                value={`${product.name} ${product.code || ''}`}
                onSelect={() => {
                  setSelectedProduct(product);
                  setSelectedVariant(null);
                  setSelectedSize(null);
                  setProductSelectDialogOpen(false);
                }}
              >
                <div className="flex flex-col">
                  <span>{product.name}</span>
                  {product.code && (
                    <span className="text-xs text-muted-foreground">Kode: {product.code}</span>
                  )}
                </div>
                <Check
                  className={
                    "ml-auto h-4 w-4 " +
                    (selectedProduct && selectedProduct.id === product.id ? "opacity-100" : "opacity-0")
                  }
                />
              </CommandItem>
            ))}
          </CommandGroup>
        </CommandList>
      </CommandDialog>

      {/* Variant Selection Dialog */}
      <CommandDialog open={variantPopoverOpen} onOpenChange={setVariantPopoverOpen}>
        <CommandInput placeholder="Cari varian..." />
        <CommandList>
          <CommandEmpty>Tidak ada varian ditemukan</CommandEmpty>
          <CommandGroup>
            {productDetail?.variants?.map((variant: ProductVariant) => (
              <CommandItem
                key={variant.id}
                value={variant.name}
                onSelect={() => {
                  setSelectedVariant(variant);
                  setSelectedSize(null);
                  setVariantPopoverOpen(false);
                }}
              >
                <div className="flex items-center gap-2">
                  {variant.image && (
                    <img
                      src={variant.image}
                      alt={variant.name}
                      className="w-8 h-8 rounded object-cover"
                    />
                  )}
                  <div>
                    <div>{variant.name}</div>
                    {variant.ketebalan && (
                      <div className="text-xs text-muted-foreground">
                        Ketebalan: {variant.ketebalan}
                      </div>
                    )}
                  </div>
                </div>
                <Check
                  className={
                    "ml-auto h-4 w-4 " +
                    (selectedVariant && selectedVariant.id === variant.id ? "opacity-100" : "opacity-0")
                  }
                />
              </CommandItem>
            ))}
          </CommandGroup>
        </CommandList>
      </CommandDialog>
    </Dialog>
  );
}
