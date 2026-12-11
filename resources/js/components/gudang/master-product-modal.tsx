import React, { useState } from 'react';

interface Variant {
  name: string;
  sizes: { size: string; price: number; qty: number }[];
}

interface Store {
  id: string;
  name: string;
}

interface MasterProductModalProps {
  open: boolean;
  onClose: () => void;
}

const stores: Store[] = [
  { id: '1', name: 'Store A' },
  { id: '2', name: 'Store B' },
];

export default function MasterProductModal({ open, onClose }: MasterProductModalProps) {
  const [name, setName] = useState('');
  const [variants, setVariants] = useState<Variant[]>([]);
  const [storeId, setStoreId] = useState('');

  if (!open) return null;

  return (
    <div className="fixed inset-0 bg-black/40 flex items-center justify-center z-50">
      <div className="bg-white rounded-lg shadow-lg p-6 w-full max-w-2xl relative">
        <button className="absolute top-2 right-2" onClick={onClose}>✕</button>
        <h2 className="text-xl font-bold mb-4">Tambah / Edit Master Product</h2>
        <form className="space-y-4">
          <div>
            <label className="block mb-1">Nama Produk</label>
            <input className="border rounded px-2 py-1 w-full" value={name} onChange={e => setName(e.target.value)} />
          </div>
          <div>
            <label className="block mb-1">Store</label>
            <select className="border rounded px-2 py-1 w-full" value={storeId} onChange={e => setStoreId(e.target.value)}>
              <option value="">Pilih Store</option>
              {stores.map(store => (
                <option key={store.id} value={store.id}>{store.name}</option>
              ))}
            </select>
          </div>
          {/* Variants and sizes UI (simplified for now) */}
          <div>
            <label className="block mb-1">Variants (nama, ukuran, harga, qty)</label>
            <div className="text-xs text-gray-500 mb-1">(UI penambahan variant & size akan dibuat lebih lanjut)</div>
            <textarea className="border rounded px-2 py-1 w-full" rows={3} placeholder="Contoh: Variant1, M, 10000, 5" />
          </div>
          <div className="flex gap-2 justify-end">
            <button type="button" className="px-4 py-2 rounded bg-gray-200" onClick={onClose}>Batal</button>
            <button type="submit" className="px-4 py-2 rounded bg-blue-600 text-white">Simpan</button>
          </div>
        </form>
      </div>
    </div>
  );
}
