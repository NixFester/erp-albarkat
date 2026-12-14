@php
    $record = $getRecord();
    $changes = $record->attribute_changes?->toArray() ?? [];
    $old = $changes['old'] ?? [];
    $new = $changes['attributes'] ?? [];
    $keys = array_unique(array_merge(array_keys($old), array_keys($new)));
@endphp

<div class="overflow-x-auto rounded-lg border border-slate-200 bg-white">
    <table class="min-w-full divide-y divide-slate-200 text-sm">
        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase text-slate-600">
            <tr>
                <th class="px-4 py-3">Kolom</th>
                <th class="px-4 py-3">Nilai Sebelum</th>
                <th class="px-4 py-3">Nilai Sesudah</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($keys as $key)
                @php
                    $oldVal = $old[$key] ?? null;
                    $newVal = $new[$key] ?? null;
                    $fmt = fn ($v) => is_array($v) ? json_encode($v) : (is_bool($v) ? ($v ? 'Ya' : 'Tidak') : ($v === null ? '-' : (string) $v));
                @endphp
                <tr>
                    <td class="px-4 py-2.5 font-semibold text-slate-900">{{ $key }}</td>
                    <td class="px-4 py-2.5 text-slate-600">{{ $fmt($oldVal) }}</td>
                    <td class="px-4 py-2.5 font-medium text-emerald-800">{{ $fmt($newVal) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="px-4 py-6 text-center text-slate-500">
                        Tidak ada detail perubahan kolom yang tercatat.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
