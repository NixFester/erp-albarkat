<?php

namespace App\Filament\Pages;

use App\Filament\Support\BranchScope;
use App\Filament\Support\ExcelReportBuilder;
use App\Filament\Support\RupiahInput;
use App\Models\FinanceLookup;
use App\Models\Invoice;
use App\Models\PendingPayment;
use App\Models\Store;
use App\Services\FraudNotifier;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use UnitEnum;

class PiutangPage extends Page
{
    protected static string | UnitEnum | null $navigationGroup = 'Keuangan';

    protected static ?string $navigationLabel = 'Piutang';

    protected static ?string $title = 'Daftar Piutang';

    protected static string | BackedEnum | null $navigationIcon = 'heroicon-o-clock';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.piutang-page';

    public ?int $storeId = null;

    public string $startDate = '';

    public string $endDate = '';

    public string $selectedSummary = 'all';

    public function selectSummary(string $type): void
    {
        if ($type === 'all') {
            $this->selectedSummary = 'all';

            return;
        }

        $this->selectedSummary = $this->selectedSummary === $type ? 'all' : $type;
    }

    public static function canAccess(): bool
    {
        return in_array(Auth::user()?->role, ['super_admin', 'admin_acc', 'admin_toko'], true);
    }

    public function mount(): void
    {
        $this->storeId = BranchScope::effectiveStoreId();
        $this->startDate = now()->startOfYear()->toDateString();
        $this->endDate = now()->toDateString();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createManualPiutang')
                ->label('Catat Piutang Manual')
                ->icon('heroicon-o-plus')
                ->color('primary')
                ->visible(fn (): bool => Gate::allows('create', PendingPayment::class))
                ->form([
                    Select::make('store_id')
                        ->label('Cabang')
                        ->options(fn () => Store::orderByDesc('is_main')->orderBy('name')->pluck('name', 'id'))
                        ->default(fn () => BranchScope::defaultStoreId())
                        ->disabled(fn (): bool => ! BranchScope::canViewAllStores())
                        ->dehydrated()
                        ->required(),
                    DatePicker::make('transaction_date')
                        ->label('Tanggal Transaksi')
                        ->default(now()->toDateString())
                        ->maxDate(now()->toDateString())
                        ->required(),
                    Select::make('description_lookup_id')
                        ->label('Kategori / Deskripsi Piutang')
                        ->options(fn () => FinanceLookup::where('type', 'piutang')->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->required()
                        ->createOptionForm([
                            TextInput::make('name')
                                ->label('Nama Kategori / Debitur')
                                ->required()
                                ->maxLength(255),
                        ])
                        ->createOptionUsing(function (array $data): int {
                            $lookup = FinanceLookup::firstOrCreate([
                                'type' => 'piutang',
                                'name' => trim($data['name']),
                            ]);

                            return $lookup->id;
                        }),
                    RupiahInput::make('amount', 'Nominal Piutang')->required(),
                    Textarea::make('notes')->label('Catatan')->rows(2),
                    FileUpload::make('attachment_path')
                        ->label('Foto Nota (Opsional)')
                        ->disk('public')
                        ->directory('finance/pending')
                        ->image()
                        ->maxSize(4096),
                ])
                ->action(function (array $data): void {
                    $user = Auth::user();
                    $storeId = BranchScope::canViewAllStores($user)
                        ? (int) ($data['store_id'] ?? BranchScope::defaultStoreId($user))
                        : (int) BranchScope::defaultStoreId($user);
                    $lookup = FinanceLookup::find($data['description_lookup_id']);
                    $amount = (float) ($data['amount'] ?? 0);

                    $pending = PendingPayment::create([
                        'store_id' => $storeId,
                        'user_id' => $user?->id,
                        'type' => 'piutang',
                        'description_lookup_id' => $lookup?->id,
                        'description' => $lookup?->name ?? '',
                        'amount' => $amount,
                        'notes' => $data['notes'] ?? null,
                        'attachment_path' => $data['attachment_path'] ?? null,
                        'transaction_date' => $data['transaction_date'] ?? now()->toDateString(),
                    ]);

                    if ($pending->transaction_date && Carbon::parse($pending->transaction_date)->lt(Carbon::today())) {
                        app(FraudNotifier::class)->notifyBackdatedTransaction(
                            'Piutang Manual',
                            (string) $pending->description,
                            Carbon::parse($pending->transaction_date)->translatedFormat('d M Y'),
                            $user,
                        );
                    }

                    Notification::make()
                        ->success()
                        ->title('Piutang manual berhasil dicatat')
                        ->send();
                }),

            Action::make('export_piutang_excel')
                ->label('Export Excel Piutang')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(function () {
                    $data = $this->getPiutangData();
                    $storeName = $this->storeId
                        ? (Store::find($this->storeId)?->name ?? 'Cabang Terpilih')
                        : 'Semua Cabang';

                    $rows = [];
                    foreach ($data['invoice_piutang'] as $inv) {
                        $sisa = max(0.0, (float) $inv->total_amount - (float) $inv->paid_amount);
                        $rows[] = [
                            'Piutang Invoice',
                            ($inv->transaction_date ?? $inv->created_at)?->format('d/m/Y') ?? '-',
                            $inv->invoice_number,
                            $inv->customer_name ?: '-',
                            $inv->fromStore?->name ?? '-',
                            (float) $inv->total_amount,
                            (float) $inv->paid_amount,
                            $sisa,
                        ];
                    }

                    foreach ($data['manual_piutang'] as $manual) {
                        $rows[] = [
                            'Piutang Manual',
                            ($manual->transaction_date ?? $manual->created_at)?->format('d/m/Y') ?? '-',
                            '-',
                            $manual->description ?: '-',
                            $manual->store?->name ?? '-',
                            (float) $manual->amount,
                            0.0,
                            (float) $manual->amount,
                        ];
                    }

                    $spreadsheet = ExcelReportBuilder::build(
                        sheetTitle: 'Daftar Piutang',
                        reportTitle: 'AL-BARKAT CARPETS — LAPORAN PIUTANG PELANGGAN & MANUAL',
                        subtitle: sprintf(
                            'Dicetak: %s · Cabang: %s · Total Item: %d data',
                            now()->translatedFormat('d M Y H:i'),
                            $storeName,
                            count($rows),
                        ),
                        headers: ['Jenis', 'Tanggal', 'No. Invoice', 'Pelanggan / Deskripsi', 'Cabang', 'Total Tagihan', 'Sudah Dibayar', 'Sisa Piutang'],
                        rows: $rows,
                        options: [
                            'currencyColumns' => [5, 6, 7],
                            'totalsRow' => [
                                'TOTAL PIUTANG',
                                '',
                                '',
                                '',
                                '',
                                '',
                                '',
                                (float) $data['grand_total'],
                            ],
                        ],
                    );

                    return ExcelReportBuilder::download(
                        $spreadsheet,
                        'daftar-piutang-' . now()->format('Y-m-d') . '.xlsx',
                    );
                }),

            Action::make('export_pending_csv')
                ->label('Export CSV Utang/Piutang')
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->url(fn (): string => route('finance.export.pending', [
                    'start_date' => $this->startDate ?: now()->startOfYear()->toDateString(),
                    'end_date' => $this->endDate ?: now()->toDateString(),
                    'store_id' => $this->storeId,
                ]))
                ->openUrlInNewTab(),
        ];
    }

    public function editManualAction(): Action
    {
        return Action::make('editManual')
            ->label('Detail & Ubah Piutang Manual')
            ->icon('heroicon-o-pencil-square')
            ->modalSubmitActionLabel('Simpan Perubahan')
            ->fillForm(function (array $arguments): array {
                $record = PendingPayment::where('type', 'piutang')->findOrFail($arguments['id']);

                return [
                    'description_lookup_id' => $record->description_lookup_id,
                    'amount' => $record->amount,
                    'transaction_date' => $record->transaction_date?->toDateString() ?? $record->created_at?->toDateString(),
                    'notes' => $record->notes,
                ];
            })
            ->form([
                DatePicker::make('transaction_date')->label('Tanggal Transaksi')->required(),
                Select::make('description_lookup_id')
                    ->label('Kategori / Deskripsi')
                    ->options(fn () => FinanceLookup::where('type', 'piutang')->orderBy('name')->pluck('name', 'id'))
                    ->required(),
                RupiahInput::make('amount', 'Nominal Piutang')->required(),
                Textarea::make('notes')->label('Catatan')->rows(2),
            ])
            ->extraModalFooterActions(fn (Action $action): array => [
                Action::make('deleteFromModal')
                    ->label('Hapus Piutang')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->visible(function () use ($action): bool {
                        $id = $action->getArguments()['id'] ?? null;
                        $record = $id ? PendingPayment::where('type', 'piutang')->find($id) : null;

                        return $record ? Gate::allows('delete', $record) : false;
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Hapus Catatan Piutang Manual?')
                    ->cancelParentActions()
                    ->action(function () use ($action): void {
                        $id = $action->getArguments()['id'] ?? null;
                        $this->softDeleteManualPiutang((int) $id);
                    }),
            ])
            ->action(function (array $data, array $arguments): void {
                $record = PendingPayment::where('type', 'piutang')->findOrFail($arguments['id']);
                Gate::authorize('update', $record);

                $lookup = FinanceLookup::find($data['description_lookup_id']);
                $record->update([
                    'description_lookup_id' => $lookup?->id,
                    'description' => $lookup?->name ?? $record->description,
                    'amount' => (float) $data['amount'],
                    'transaction_date' => $data['transaction_date'],
                    'notes' => $data['notes'] ?? null,
                ]);

                $record->loadMissing('store');
                app(FraudNotifier::class)->notifyFinancialRecordModified(
                    'Piutang Manual',
                    'mengubah',
                    (string) $record->description,
                    (float) $record->amount,
                    $record->store?->name,
                    Auth::user(),
                );

                Notification::make()->success()->title('Piutang manual diperbarui')->send();
            });
    }

    public function deleteManualAction(): Action
    {
        return Action::make('deleteManual')
            ->label('Hapus')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Hapus Catatan Piutang Manual?')
            ->action(function (array $arguments): void {
                $this->softDeleteManualPiutang((int) $arguments['id']);
            });
    }

    private function softDeleteManualPiutang(int $id): void
    {
        $record = PendingPayment::where('type', 'piutang')->findOrFail($id);
        Gate::authorize('delete', $record);

        $record->loadMissing('store');
        $record->deleted_by = Auth::id();
        $record->saveQuietly();
        $record->delete();

        app(FraudNotifier::class)->notifyFinancialRecordModified(
            'Piutang Manual',
            'menghapus',
            (string) $record->description,
            (float) $record->amount,
            $record->store?->name,
            Auth::user(),
        );

        Notification::make()->success()->title('Piutang manual dihapus')->send();
    }

    /**
     * @return array<string, mixed>
     */
    public function getPiutangData(): array
    {
        $effectiveStoreId = BranchScope::canViewAllStores()
            ? ($this->storeId ?: null)
            : BranchScope::effectiveStoreId();

        $invoicePiutang = Invoice::query()
            ->with(['fromStore'])
            ->leftJoin('product_transfers', 'product_transfers.id', '=', 'invoices.product_transfer_id')
            ->where('invoices.is_cancelled', false)
            ->whereColumn('invoices.paid_amount', '<', 'invoices.total_amount')
            ->when($effectiveStoreId, function ($q) use ($effectiveStoreId) {
                $q->where(function ($sub) use ($effectiveStoreId) {
                    $sub->where('invoices.from_store_id', $effectiveStoreId)
                        ->orWhere('product_transfers.from_store_id', $effectiveStoreId);
                });
            })
            ->orderByDesc('invoices.id')
            ->get(['invoices.*']);

        $manualPiutang = PendingPayment::query()
            ->with(['store', 'user'])
            ->where('type', 'piutang')
            ->when($effectiveStoreId, fn ($q) => $q->where('store_id', $effectiveStoreId))
            ->orderByDesc('id')
            ->get();

        $totalInvoiceRemaining = $invoicePiutang->sum(fn ($inv) => max(0, (float) $inv->total_amount - (float) $inv->paid_amount));
        $totalManual = (float) $manualPiutang->sum('amount');

        return [
            'invoice_piutang' => $invoicePiutang,
            'manual_piutang' => $manualPiutang,
            'total_invoice_remaining' => $totalInvoiceRemaining,
            'total_manual' => $totalManual,
            'grand_total' => $totalInvoiceRemaining + $totalManual,
            'stores' => Store::orderByDesc('is_main')->orderBy('name')->get(['id', 'name']),
        ];
    }
}
