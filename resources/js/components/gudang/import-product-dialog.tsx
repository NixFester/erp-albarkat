import { DownloadSimpleIcon, FileXlsIcon, UploadSimpleIcon } from '@phosphor-icons/react';
import { useQueryClient } from '@tanstack/react-query';
import axios from 'axios';
import ExcelJS from 'exceljs';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '../ui/badge';
import { Button } from '../ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '../ui/dialog';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '../ui/table';

type ImportStore = { id: number; name: string; code: string | null; is_main: boolean };

type ImportRow = {
    row: number;
    merk: string;
    varian: string;
    ketebalan: string;
    ukuran: string;
    harga: string | number | null;
    qty: string | number | null;
    toko: string;
};

type ResultRow = ImportRow & { status: 'new' | 'skip' | 'error'; message: string };
type Summary = { total: number; new: number; skip: number; error: number };
type ImportResponse = { summary: Summary; rows: ResultRow[]; message?: string };

const MAX_ROWS = 2000;
const TEMPLATE_SHEET = 'Template';

// Header text in the template -> field. Matched case-insensitively, "*" ignored.
const COLUMNS: { header: string; key: keyof Omit<ImportRow, 'row'>; required: boolean; width: number; note: string }[] = [
    { header: 'MERK', key: 'merk', required: true, width: 24, note: 'Nama merk karpet. Merk yang sudah ada akan dipakai ulang.' },
    { header: 'VARIAN', key: 'varian', required: true, width: 22, note: 'Nama varian/motif di bawah merk.' },
    { header: 'KETEBALAN', key: 'ketebalan', required: false, width: 14, note: 'Opsional. Hanya dipakai saat varian baru dibuat.' },
    { header: 'UKURAN', key: 'ukuran', required: true, width: 18, note: 'Contoh: 120cm x 600cm. Satu baris = satu ukuran.' },
    { header: 'HARGA', key: 'harga', required: true, width: 16, note: 'Harga jual per ukuran, angka tanpa titik/Rp.' },
    { header: 'QTY', key: 'qty', required: false, width: 10, note: 'Stok awal. Kosong = 0.' },
    { header: 'TOKO / CABANG', key: 'toko', required: false, width: 28, note: 'Pilih nama dari daftar atau ketik KODE toko (lihat sheet Daftar Toko). Kosong = toko akun Anda.' },
];

const normHeader = (v: string) => v.replace(/\*/g, '').replace(/\s+/g, ' ').trim().toUpperCase();

function cellValue(cell: ExcelJS.Cell): string | number | null {
    const v = cell.value;
    if (v === null || v === undefined) return null;
    if (typeof v === 'number' || typeof v === 'string') return v;
    if (typeof v === 'boolean') return String(v);
    if (v instanceof Date) return v.toISOString().slice(0, 10);
    if (typeof v === 'object') {
        if ('result' in v) return (v.result as string | number | null) ?? null;
        if ('richText' in v) return v.richText.map((t) => t.text).join('');
        if ('text' in v) return String(v.text);
    }
    return cell.text || null;
}

async function parseWorkbook(file: File): Promise<ImportRow[]> {
    const workbook = new ExcelJS.Workbook();
    await workbook.xlsx.load(await file.arrayBuffer());
    const ws = workbook.getWorksheet(TEMPLATE_SHEET) ?? workbook.worksheets[0];
    if (!ws) throw new Error('File Excel tidak memiliki sheet.');

    // Locate the header row (first 10 rows) by its MERK column
    let headerRow = 0;
    const colIndex: Partial<Record<keyof Omit<ImportRow, 'row'>, number>> = {};
    for (let r = 1; r <= Math.min(10, ws.rowCount); r++) {
        const row = ws.getRow(r);
        const found: typeof colIndex = {};
        row.eachCell((cell, col) => {
            const text = normHeader(String(cellValue(cell) ?? ''));
            const match = COLUMNS.find((c) => text === c.header || (c.key === 'toko' && text.startsWith('TOKO')));
            if (match && !found[match.key]) found[match.key] = col;
        });
        if (found.merk) {
            headerRow = r;
            Object.assign(colIndex, found);
            break;
        }
    }

    const missing = COLUMNS.filter((c) => c.required && !colIndex[c.key]).map((c) => c.header);
    if (!headerRow || missing.length) {
        throw new Error(`Kolom wajib tidak ditemukan: ${missing.join(', ') || 'MERK'}. Gunakan template yang disediakan.`);
    }

    const rows: ImportRow[] = [];
    for (let r = headerRow + 1; r <= ws.rowCount; r++) {
        const row = ws.getRow(r);
        const get = (key: keyof Omit<ImportRow, 'row'>) => (colIndex[key] ? cellValue(row.getCell(colIndex[key]!)) : null);
        const item: ImportRow = {
            row: r,
            merk: String(get('merk') ?? '').trim(),
            varian: String(get('varian') ?? '').trim(),
            ketebalan: String(get('ketebalan') ?? '').trim(),
            ukuran: String(get('ukuran') ?? '').trim(),
            harga: get('harga'),
            qty: get('qty'),
            toko: String(get('toko') ?? '').trim(),
        };
        const isEmpty =
            !item.merk && !item.varian && !item.ketebalan && !item.ukuran && (item.harga ?? '') === '' && (item.qty ?? '') === '' && !item.toko;
        if (!isEmpty) rows.push(item);
    }
    return rows;
}

async function downloadTemplate() {
    const { data } = await axios.get<{ stores: ImportStore[]; default_store: string | null }>(route('gudang.products.import.stores'));
    const stores = data.stores ?? [];

    const workbook = new ExcelJS.Workbook();
    const header = { bold: true, name: 'Calibri', size: 11 } as const;
    const fill = (argb: string): ExcelJS.Fill => ({ type: 'pattern', pattern: 'solid', fgColor: { argb } });
    const border: Partial<ExcelJS.Borders> = { top: { style: 'thin' }, left: { style: 'thin' }, bottom: { style: 'thin' }, right: { style: 'thin' } };

    // Sheet 1: the template to fill
    const ws = workbook.addWorksheet(TEMPLATE_SHEET, { views: [{ state: 'frozen', ySplit: 1, activeCell: 'A2' }] });
    ws.columns = COLUMNS.map((c) => ({ header: c.required ? `${c.header}*` : c.header, width: c.width }));
    ws.getRow(1).height = 22;
    ws.getRow(1).eachCell((cell, col) => {
        const c = COLUMNS[col - 1];
        cell.font = header;
        cell.fill = fill(c.required ? 'FFD1E7DD' : 'FFE9ECEF');
        cell.border = border;
        cell.alignment = { vertical: 'middle', horizontal: 'center' };
        cell.note = c.note;
    });
    const lastRow = MAX_ROWS + 1;
    ws.getColumn(5).numFmt = '#,##0';
    ws.getColumn(6).numFmt = '0';
    for (let r = 2; r <= lastRow; r++) {
        ws.getCell(r, 5).dataValidation = {
            type: 'decimal',
            operator: 'greaterThanOrEqual',
            formulae: [0],
            allowBlank: true,
            showErrorMessage: true,
            errorTitle: 'HARGA',
            error: 'HARGA harus angka ≥ 0',
        };
        ws.getCell(r, 6).dataValidation = {
            type: 'whole',
            operator: 'greaterThanOrEqual',
            formulae: [0],
            allowBlank: true,
            showErrorMessage: true,
            errorTitle: 'QTY',
            error: 'QTY harus bilangan bulat ≥ 0',
        };
        if (stores.length) {
            ws.getCell(r, 7).dataValidation = {
                type: 'list',
                allowBlank: true,
                formulae: [`'Daftar Toko'!$A$2:$A$${stores.length + 1}`],
                showErrorMessage: true,
                errorStyle: 'warning',
                errorTitle: 'TOKO / CABANG',
                error: 'Bukan nama dari daftar. Lanjutkan jika ini KODE toko (lihat sheet Daftar Toko).',
            };
        }
    }

    // Sheet 2: instructions + example
    const guide = workbook.addWorksheet('Petunjuk');
    guide.columns = [{ width: 22 }, { width: 22 }, { width: 14 }, { width: 18 }, { width: 14 }, { width: 8 }, { width: 26 }];
    const lines = [
        'PETUNJUK IMPORT BARANG',
        '',
        '1. Isi data di sheet "Template", mulai baris 2. Jangan ubah judul kolom di baris 1.',
        '2. Satu baris = satu ukuran. Untuk beberapa ukuran / varian, ulangi MERK dan VARIAN di baris berikutnya.',
        '3. Kolom bertanda * wajib diisi. HARGA dan QTY diisi angka saja (tanpa titik ribuan atau "Rp").',
        '4. MERK dan VARIAN yang sudah ada akan dipakai ulang (tidak dibuat ganda). Huruf besar/kecil diabaikan.',
        '5. Ukuran yang sudah ada di master barang akan DILEWATI — harga & stoknya tidak diubah.',
        `6. TOKO / CABANG: pilih nama dari daftar, atau ketik KODE toko (sheet "Daftar Toko"). Jika kosong, stok masuk ke toko akun Anda${data.default_store ? ` (${data.default_store})` : ''}.`,
        '7. Upload file di menu Gudang → Import Excel. Anda akan melihat pratinjau sebelum data disimpan.',
        `8. Maksimal ${MAX_ROWS} baris per file. Jika ada baris yang error, tidak ada data yang disimpan.`,
        '',
        'CONTOH PENGISIAN',
    ];
    lines.forEach((text, i) => {
        const cell = guide.getCell(i + 1, 1);
        cell.value = text;
        if (i === 0 || text === 'CONTOH PENGISIAN') cell.font = { ...header, size: i === 0 ? 14 : 11 };
    });
    const exHeader = guide.getRow(lines.length + 1);
    COLUMNS.forEach((c, i) => {
        const cell = exHeader.getCell(i + 1);
        cell.value = c.required ? `${c.header}*` : c.header;
        cell.font = header;
        cell.fill = fill('FFD1E7DD');
        cell.border = border;
    });
    const sampleStore = stores[0]?.name ?? '';
    [
        ['Al-Abeer', 'Motif Klasik', '12mm', '120cm x 600cm', 1500000, 10, sampleStore],
        ['Al-Abeer', 'Motif Klasik', '12mm', '200cm x 300cm', 2000000, 5, sampleStore],
        ['Al-Abeer', 'Motif Modern', '10mm', '120cm x 600cm', 1600000, 0, ''],
    ].forEach((values, i) => {
        const row = guide.getRow(lines.length + 2 + i);
        values.forEach((v, c) => {
            const cell = row.getCell(c + 1);
            cell.value = v;
            cell.border = border;
            if (c === 4) cell.numFmt = '#,##0';
        });
    });

    // Sheet 3: store list used by the TOKO dropdown
    const storeSheet = workbook.addWorksheet('Daftar Toko');
    storeSheet.columns = [
        { header: 'TOKO / CABANG', width: 30 },
        { header: 'KODE', width: 10 },
        { header: 'GUDANG UTAMA', width: 14 },
    ];
    storeSheet.getRow(1).font = header;
    stores.forEach((s) => storeSheet.addRow([s.name, s.code ?? '', s.is_main ? 'Ya' : '']));

    const buffer = await workbook.xlsx.writeBuffer();
    const blob = new Blob([buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = 'template_import_barang.xlsx';
    a.click();
    window.URL.revokeObjectURL(url);
}

const STATUS_BADGE: Record<ResultRow['status'], { label: string; className: string }> = {
    new: { label: 'Baru', className: 'bg-emerald-100 text-emerald-700 border-emerald-200 dark:bg-emerald-950 dark:text-emerald-300' },
    skip: { label: 'Dilewati', className: 'bg-amber-100 text-amber-700 border-amber-200 dark:bg-amber-950 dark:text-amber-300' },
    error: { label: 'Error', className: 'bg-red-100 text-red-700 border-red-200 dark:bg-red-950 dark:text-red-300' },
};

export default function ImportProductDialog() {
    const queryClient = useQueryClient();
    const fileInput = useRef<HTMLInputElement>(null);
    const [open, setOpen] = useState(false);
    const [fileName, setFileName] = useState('');
    const [rows, setRows] = useState<ImportRow[]>([]);
    const [preview, setPreview] = useState<ImportResponse | null>(null);
    const [onlyProblems, setOnlyProblems] = useState(false);
    const [busy, setBusy] = useState<'template' | 'parse' | 'import' | null>(null);
    const [error, setError] = useState<string | null>(null);

    const reset = () => {
        setFileName('');
        setRows([]);
        setPreview(null);
        setError(null);
        setOnlyProblems(false);
        if (fileInput.current) fileInput.current.value = '';
    };

    const handleTemplate = async () => {
        setBusy('template');
        try {
            await downloadTemplate();
        } catch {
            toast.error('Gagal membuat template');
        } finally {
            setBusy(null);
        }
    };

    const handleFile = async (file: File | undefined) => {
        if (!file) return;
        reset();
        setFileName(file.name);
        if (!/\.xlsx$/i.test(file.name)) {
            setError('Format file harus .xlsx (Excel). Gunakan template yang disediakan.');
            return;
        }
        setBusy('parse');
        try {
            const parsed = await parseWorkbook(file);
            if (!parsed.length) throw new Error('Tidak ada data barang di file.');
            if (parsed.length > MAX_ROWS) throw new Error(`File berisi ${parsed.length} baris. Maksimal ${MAX_ROWS} baris per import.`);
            const { data } = await axios.post<ImportResponse>(route('gudang.products.import'), { dry_run: true, rows: parsed });
            setRows(parsed);
            setPreview(data);
            setOnlyProblems(data.summary.error > 0);
        } catch (e) {
            const message = axios.isAxiosError(e) ? e.response?.data?.message : e instanceof Error ? e.message : null;
            setError(message || 'Gagal membaca file');
        } finally {
            setBusy(null);
        }
    };

    const handleImport = async () => {
        setBusy('import');
        setError(null);
        try {
            const { data } = await axios.post<ImportResponse>(route('gudang.products.import'), { rows });
            toast.success(data.message || 'Import berhasil');
            queryClient.invalidateQueries({ queryKey: ['products'] });
            setOpen(false);
            reset();
        } catch (e) {
            const res = axios.isAxiosError(e) ? (e.response?.data as ImportResponse | undefined) : undefined;
            if (res?.summary) setPreview(res);
            setError(res?.message || 'Gagal mengimport barang');
        } finally {
            setBusy(null);
        }
    };

    const summary = preview?.summary;
    const shown = (preview?.rows ?? []).filter((r) => !onlyProblems || r.status !== 'new');
    const canImport = !!summary && summary.error === 0 && summary.new > 0 && busy === null;

    return (
        <>
            <Button variant="outline" onClick={() => setOpen(true)} className="border-sky-600 text-sky-600">
                <UploadSimpleIcon className="h-5 w-5" /> Import Excel
            </Button>

            <Dialog
                open={open}
                onOpenChange={(o) => {
                    if (busy !== 'import') {
                        setOpen(o);
                        if (!o) reset();
                    }
                }}
            >
                <DialogContent className="flex max-h-[90vh] flex-col sm:max-w-5xl">
                    <DialogHeader>
                        <DialogTitle>Import Barang dari Excel</DialogTitle>
                        <DialogDescription>
                            Tambah banyak merk, varian, dan ukuran sekaligus. Unduh template, isi datanya, lalu upload. Data dicek dulu sebelum
                            disimpan.
                        </DialogDescription>
                    </DialogHeader>

                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                        <Button variant="outline" onClick={handleTemplate} disabled={busy !== null}>
                            <DownloadSimpleIcon className="h-5 w-5" /> {busy === 'template' ? 'Menyiapkan...' : 'Download Template'}
                        </Button>
                        <input
                            ref={fileInput}
                            type="file"
                            accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            className="hidden"
                            onChange={(e) => handleFile(e.target.files?.[0])}
                        />
                        <Button onClick={() => fileInput.current?.click()} disabled={busy !== null}>
                            <FileXlsIcon className="h-5 w-5" />{' '}
                            {busy === 'parse' ? 'Memeriksa file...' : fileName ? 'Ganti File' : 'Pilih File Excel'}
                        </Button>
                        {fileName && <span className="truncate text-sm text-muted-foreground">{fileName}</span>}
                    </div>

                    {error && (
                        <div className="rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900 dark:bg-red-950 dark:text-red-300">
                            {error}
                        </div>
                    )}

                    {summary && (
                        <>
                            <div className="flex flex-wrap items-center gap-2 text-sm">
                                <span className="text-muted-foreground">{summary.total} baris:</span>
                                <Badge variant="outline" className={STATUS_BADGE.new.className}>
                                    {summary.new} baru
                                </Badge>
                                <Badge variant="outline" className={STATUS_BADGE.skip.className}>
                                    {summary.skip} dilewati
                                </Badge>
                                <Badge variant="outline" className={STATUS_BADGE.error.className}>
                                    {summary.error} error
                                </Badge>
                                <label className="ml-auto flex cursor-pointer items-center gap-2 text-muted-foreground">
                                    <input type="checkbox" checked={onlyProblems} onChange={(e) => setOnlyProblems(e.target.checked)} />
                                    Hanya tampilkan yang dilewati / error
                                </label>
                            </div>

                            <div className="min-h-0 flex-1 overflow-auto rounded-md border">
                                <Table>
                                    <TableHeader className="sticky top-0 bg-background">
                                        <TableRow>
                                            <TableHead className="w-14">Baris</TableHead>
                                            <TableHead>Merk</TableHead>
                                            <TableHead>Varian</TableHead>
                                            <TableHead>Ketebalan</TableHead>
                                            <TableHead>Ukuran</TableHead>
                                            <TableHead className="text-right">Harga</TableHead>
                                            <TableHead className="text-right">Qty</TableHead>
                                            <TableHead>Toko</TableHead>
                                            <TableHead>Status</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {shown.map((r) => (
                                            <TableRow
                                                key={`${r.row}-${r.toko}`}
                                                className={r.status === 'error' ? 'bg-red-50/60 dark:bg-red-950/30' : undefined}
                                            >
                                                <TableCell>{r.row}</TableCell>
                                                <TableCell>{r.merk}</TableCell>
                                                <TableCell>{r.varian}</TableCell>
                                                <TableCell>{r.ketebalan}</TableCell>
                                                <TableCell>{r.ukuran}</TableCell>
                                                <TableCell className="text-right">
                                                    {r.harga !== null && r.harga !== '' && !isNaN(Number(r.harga))
                                                        ? Number(r.harga).toLocaleString('id-ID')
                                                        : String(r.harga ?? '')}
                                                </TableCell>
                                                <TableCell className="text-right">{String(r.qty ?? '')}</TableCell>
                                                <TableCell>{r.toko}</TableCell>
                                                <TableCell className="whitespace-normal">
                                                    <Badge variant="outline" className={STATUS_BADGE[r.status].className}>
                                                        {STATUS_BADGE[r.status].label}
                                                    </Badge>
                                                    <div className="mt-1 text-xs text-muted-foreground">{r.message}</div>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                        {!shown.length && (
                                            <TableRow>
                                                <TableCell colSpan={9} className="py-6 text-center text-muted-foreground">
                                                    Tidak ada baris bermasalah.
                                                </TableCell>
                                            </TableRow>
                                        )}
                                    </TableBody>
                                </Table>
                            </div>

                            {summary.error > 0 && (
                                <p className="text-sm text-red-600">
                                    Perbaiki baris yang error di file Excel, lalu upload ulang. Tidak ada data yang disimpan selama masih ada error.
                                </p>
                            )}
                        </>
                    )}

                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => {
                                setOpen(false);
                                reset();
                            }}
                            disabled={busy === 'import'}
                        >
                            Batal
                        </Button>
                        <Button onClick={handleImport} disabled={!canImport}>
                            {busy === 'import' ? 'Mengimport...' : `Import ${summary?.new ?? 0} Barang`}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
