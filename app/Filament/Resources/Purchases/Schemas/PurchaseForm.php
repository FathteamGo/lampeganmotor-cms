<?php

namespace App\Filament\Resources\Purchases\Schemas;

use App\Models\Category;
use App\Models\Supplier;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Placeholder;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use App\Models\Vehicle;
use App\Rules\UniqueVehicleIdentifier;
use App\Rules\ValidLicensePlate;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

class PurchaseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            
            /* ================= DATA PEMBELIAN ================= */
            Section::make('Data Pembelian')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    Select::make('supplier_id')
                        ->label('Supplier')
                        ->searchable()
                        ->options(Supplier::pluck('name', 'id'))
                        ->createOptionForm([
                            TextInput::make('name')
                                ->label('Nama Supplier')
                                ->placeholder('PT. Maju Jaya Motor')
                                ->required(),
                        ])
                        ->createOptionUsing(fn ($data) =>
                            Supplier::create(['name' => $data['name']])->id
                        )
                        ->required()
                        ->placeholder('Pilih atau ketik supplier'),

                    DatePicker::make('purchase_date')
                        ->label('Tanggal Pembelian')
                        ->default(Carbon::now())
                        ->placeholder('Pilih tanggal')
                        ->required(),

                    Textarea::make('notes')
                        ->label('Catatan Pembelian')
                        ->placeholder('Tulis catatan pembelian (opsional)')
                        ->columnSpanFull(),
                ]),

            /* ================= DATA KENDARAAN ================= */
            Section::make('Data Kendaraan')
                ->description(fn($record) => $record ? '⚠️ Data kendaraan tidak dapat diubah saat edit. Untuk mengubah data kendaraan, silakan edit di menu Master Kendaraan.' : null)
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('brand_name')
                        ->label('Merek')
                        ->placeholder('Honda')
                        ->required(fn($record) => !$record)
                        ->readOnly(fn($record) => $record !== null),

                    TextInput::make('vehicle_model_name')
                        ->label('Model')
                        ->placeholder('Vario')
                        ->required(fn($record) => !$record)
                        ->readOnly(fn($record) => $record !== null),

                    TextInput::make('type_name')
                        ->label('Tipe')
                        ->placeholder('Matic')
                        ->required(fn($record) => !$record)
                        ->readOnly(fn($record) => $record !== null),

                    TextInput::make('color_name')
                        ->label('Warna')
                        ->placeholder('Hitam')
                        ->required(fn($record) => !$record)
                        ->readOnly(fn($record) => $record !== null),

                    TextInput::make('year_name')
                        ->label('Tahun')
                        ->numeric()
                        ->minValue(1900)
                        ->maxValue(now()->year + 1)
                        ->placeholder('2024')
                        ->required(fn($record) => !$record)
                        ->readOnly(fn($record) => $record !== null),

                    TextInput::make('vin')
                        ->label('Nomor Rangka')
                        ->placeholder('MH1JFH115HK123456')
                        ->required(fn($record) => !$record)
                        ->dehydrateStateUsing(fn ($state) => Vehicle::normalizeIdentifier($state) ?? $state)
                        ->rule(fn ($record) => self::notPlaceholder('Nomor Rangka', $record))
                        ->readOnly(fn($record) => $record !== null),

                    TextInput::make('engine_number')
                        ->label('Nomor Mesin')
                        ->placeholder('JFH1E1234567')
                        ->required(fn($record) => !$record)
                        ->dehydrateStateUsing(fn ($state) => Vehicle::normalizeIdentifier($state) ?? $state)
                        ->rule(fn ($record) => self::notPlaceholder('Nomor Mesin', $record))
                        ->readOnly(fn($record) => $record !== null),

                    TextInput::make('license_plate')
                        ->label('Plat Nomor')
                        ->placeholder('D 1234 ABC')
                        ->helperText('Format: D 1234 ABC. Kosongkan jika belum ada.')
                        ->maxLength(20)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn ($state, Set $set) => $set('license_plate', Vehicle::normalizeLicensePlate($state)))
                        ->dehydrateStateUsing(fn ($state) => Vehicle::normalizeLicensePlate($state))
                        ->rule(new ValidLicensePlate(), fn ($record) => $record === null)
                        ->rule(fn (Get $get, $record) => new UniqueVehicleIdentifier(
                            'license_plate', 'Plat Nomor', self::ownVehicleId($get, $record)
                        ))
                        ->readOnly(fn($record) => $record !== null),

                    Toggle::make('bpkb_pending')
                        ->label('BPKB belum ada')
                        ->helperText('Aktifkan jika BPKB belum diterima. Nomor BPKB bisa dilengkapi nanti.')
                        ->live()
                        ->dehydrated(false)
                        ->afterStateHydrated(fn (Toggle $component, $record) => $record
                            ? $component->state(blank($record->vehicle?->bpkb_number))
                            : null)
                        ->afterStateUpdated(fn ($state, Set $set) => $state ? $set('bpkb_number', null) : null)
                        ->disabled(fn ($record) => $record !== null)
                        ->inline(false),

                    TextInput::make('bpkb_number')
                        ->label('Nomor BPKB')
                        ->placeholder(fn (Get $get) => $get('bpkb_pending') ? 'BPKB belum ada' : 'A1234567890')
                        ->maxLength(50)
                        ->required(fn (Get $get, $record) => ! $record && ! $get('bpkb_pending'))
                        ->validationMessages([
                            'required' => 'Isi Nomor BPKB, atau aktifkan "BPKB belum ada".',
                        ])
                        ->disabled(fn (Get $get) => (bool) $get('bpkb_pending'))
                        ->dehydrated()
                        ->dehydrateStateUsing(fn ($state, Get $get) => $get('bpkb_pending') ? null : Vehicle::normalizeIdentifier($state))
                        ->rule(fn (Get $get, $record) => new UniqueVehicleIdentifier(
                            'bpkb_number', 'Nomor BPKB', self::ownVehicleId($get, $record)
                        ))
                        ->readOnly(fn($record) => $record !== null),

                    TextInput::make('engine_specification')
                        ->label('Spesifikasi Mesin')
                        ->placeholder('125cc, 4-Tak, SOHC')
                        ->readOnly(fn($record) => $record !== null),

                    TextInput::make('location')
                        ->label('Lokasi')
                        ->placeholder('Showroom A - Rak 2')
                        ->readOnly(fn($record) => $record !== null),

                    TextInput::make('odometer')
                        ->label('Odometer (KM)')
                        ->placeholder('12.500')
                        ->readOnly(fn($record) => $record !== null)
                        ->extraInputAttributes([
                            'oninput' => "
                                const input = this;
                                const start = input.selectionStart;
                                const oldLength = input.value.length;

                                let raw = input.value.replace(/[^0-9]/g, '');
                                let formatted = raw
                                    ? new Intl.NumberFormat('id-ID').format(raw)
                                    : '';

                                input.value = formatted;

                                const newLength = formatted.length;
                                const diff = newLength - oldLength;
                                const newPos = Math.max(start + diff, 0);

                                input.setSelectionRange(newPos, newPos);
                            "
                        ])
                        ->dehydrateStateUsing(fn($state) => $state ? preg_replace('/[^0-9]/', '', $state) : null),

                    Textarea::make('vehicle_notes')
                        ->label('Catatan Kendaraan')
                        ->placeholder('Kondisi motor, kelengkapan surat, dll')
                        ->rows(2)
                        ->columnSpanFull()
                        ->readOnly(fn($record) => $record !== null),
                ]),

            /* ================= HARGA ================= */
            Section::make('Harga Kendaraan')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('purchase_price')
                        ->label('Harga Beli Motor')
                        ->required()
                        ->prefix('Rp')
                        ->placeholder('15.500.000')
                        ->extraInputAttributes([
                            'oninput' => "
                                const input = this;
                                const start = input.selectionStart;
                                const oldLength = input.value.length;

                                let raw = input.value.replace(/[^0-9]/g, '');
                                let formatted = raw
                                    ? new Intl.NumberFormat('id-ID').format(raw)
                                    : '';

                                input.value = formatted;

                                const newLength = formatted.length;
                                const diff = newLength - oldLength;
                                const newPos = Math.max(start + diff, 0);

                                input.setSelectionRange(newPos, newPos);
                            "
                        ])
                        ->dehydrateStateUsing(fn($state) => $state ? (int) preg_replace('/[^0-9]/', '', $state) : null)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function($state, callable $set, callable $get) {
                            self::updateTotals($set, $get);
                        }),

                    TextInput::make('sale_price')
                        ->label('Harga Jual')
                        ->prefix('Rp')
                        ->placeholder('17.000.000')
                        ->extraInputAttributes([
                            'oninput' => "
                                const input = this;
                                const start = input.selectionStart;
                                const oldLength = input.value.length;

                                let raw = input.value.replace(/[^0-9]/g, '');
                                let formatted = raw
                                    ? new Intl.NumberFormat('id-ID').format(raw)
                                    : '';

                                input.value = formatted;

                                const newLength = formatted.length;
                                const diff = newLength - oldLength;
                                const newPos = Math.max(start + diff, 0);

                                input.setSelectionRange(newPos, newPos);
                            "
                        ])
                        ->dehydrateStateUsing(fn($state) => $state ? (int) preg_replace('/[^0-9]/', '', $state) : null),

                    TextInput::make('down_payment')
                        ->label('DP')
                        ->prefix('Rp')
                        ->placeholder('2.000.000')
                        ->extraInputAttributes([
                            'oninput' => "
                                const input = this;
                                const start = input.selectionStart;
                                const oldLength = input.value.length;

                                let raw = input.value.replace(/[^0-9]/g, '');
                                let formatted = raw
                                    ? new Intl.NumberFormat('id-ID').format(raw)
                                    : '';

                                input.value = formatted;

                                const newLength = formatted.length;
                                const diff = newLength - oldLength;
                                const newPos = Math.max(start + diff, 0);

                                input.setSelectionRange(newPos, newPos);
                            "
                        ])
                        ->dehydrateStateUsing(fn($state) => $state ? (int) preg_replace('/[^0-9]/', '', $state) : null),
                ]),

            /* ================= FOTO KENDARAAN ================= */
            Section::make('Foto Kendaraan')
                ->description('Upload foto kendaraan yang dibeli')
                ->description(fn ($record) => $record ? '️Kosongkan jika tidak ingin mengubah foto.' : null)
                ->columnSpanFull()
                ->schema([
                    Repeater::make('vehicle_photos')
                        ->label(false)
                        ->grid(2)
                        ->schema([
                            FileUpload::make('path')
                                ->label('Gambar')
                                ->image()
                                ->disk('public')
                                ->directory('vehicle-photos')
                                ->nullable()
                                ->required()
                                ->imageEditor()
                                ->imageEditorAspectRatios([
                                    '16:9',
                                    '4:3',
                                    '1:1',
                                ])
                                ->maxSize(5120), // 5MB

                            TextInput::make('caption')
                                ->label('Keterangan')
                                ->placeholder('Contoh: Tampak Depan, Interior, dll'),
                        ])
                        ->defaultItems(0)
                        ->addActionLabel('+ Tambah Foto')
                        ->reorderable()
                        ->collapsible()
                        ->itemLabel(fn (array $state): ?string => $state['caption'] ?? 'Foto Kendaraan')
                        ->deleteAction(fn ($action) => $action->requiresConfirmation())
                        ->columnSpanFull(),
                ]),

            /* ================= BIAYA TAMBAHAN ================= */
            Section::make('Biaya Tambahan')
                ->description('Kosongkan jika tidak ada biaya tambahan')
                ->columnSpanFull()
                ->schema([
                    Repeater::make('additionalCosts')
                        ->relationship()
                        ->label('Rincian Biaya Tambahan')
                        ->columns(2)
                        ->schema([
                            Select::make('category_id')
                                ->label('Kategori')
                                ->searchable()
                                ->options(Category::pluck('name', 'id'))
                                ->placeholder('Pilih atau buat kategori baru')
                                ->createOptionForm([
                                    TextInput::make('name')
                                        ->placeholder('Contoh: STNK, Pajak, Service')
                                        ->required(),
                                ])
                                ->createOptionUsing(fn ($data) =>
                                    Category::create(['name' => $data['name']])->id
                                )
                                ->required(),

                            TextInput::make('price')
                                ->label('Harga')
                                ->prefix('Rp')
                                ->placeholder('350.000')
                                ->required()
                                ->afterStateHydrated(function ($state, callable $set) {
                                    if ($state === null) return;
                                    $clean = (int) floatval($state);
                                    $set('price', number_format($clean, 0, ',', '.'));
                                })
                                ->extraInputAttributes([
                                    'oninput' => "
                                        const input = this;
                                        const start = input.selectionStart;
                                        const oldLength = input.value.length;

                                        let raw = input.value.replace(/[^0-9]/g, '');
                                        let formatted = raw
                                            ? new Intl.NumberFormat('id-ID').format(raw)
                                            : '';

                                        input.value = formatted;

                                        const newLength = formatted.length;
                                        const diff = newLength - oldLength;
                                        const newPos = Math.max(start + diff, 0);

                                        input.setSelectionRange(newPos, newPos);
                                    "
                                ])
                                ->dehydrateStateUsing(
                                    fn ($state) => $state
                                        ? (int) preg_replace('/[^0-9]/', '', $state)
                                        : 0
                                )
                                ->live(onBlur: true)
                                ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                    self::updateTotals($set, $get);
                                }),
                        ])
                        ->defaultItems(0)
                        ->createItemButtonLabel('+ Tambah Biaya')
                        ->deleteAction(fn ($action) => $action->requiresConfirmation()),
                ]),

            /* ================= RINGKASAN PEMBAYARAN ================= */
            Section::make('Ringkasan Pembayaran')
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('purchase_price_display')
                        ->label('Harga Motor')
                        ->readOnly()
                        ->dehydrated(false)
                        ->prefix('Rp')
                        ->extraInputAttributes([
                            'class' => 'text-blue-600 font-semibold text-right',
                        ])
                        ->default(fn(callable $get) => self::formatNumber($get('purchase_price'))),

                    TextInput::make('additional_costs_total')
                        ->label('Total Biaya Tambahan')
                        ->readOnly()
                        ->dehydrated(false)
                        ->prefix('Rp')
                        ->extraInputAttributes([
                            'class' => 'text-orange-600 font-semibold text-right',
                        ])
                        ->default(fn(callable $get) => self::formatNumber(self::calculateAdditionalTotal($get))),

                    TextInput::make('total_purchase')
                        ->label('Harga Total Pembelian')
                        ->readOnly()
                        ->dehydrated(false)
                        ->prefix('Rp')
                        ->columnSpanFull()
                        ->extraInputAttributes([
                            'class' => 'text-green-600 font-bold text-xl text-right',
                        ])
                        ->default(fn(callable $get) => self::formatNumber(self::calculateGrandTotal($get))),
                ]),
        ]);
    }

    /** Update semua total */
    private static function updateTotals(callable $set, callable $get): void
    {
        $set('purchase_price_display', self::formatNumber($get('purchase_price')));
        $set('additional_costs_total', self::formatNumber(self::calculateAdditionalTotal($get)));
        $set('total_purchase', self::formatNumber(self::calculateGrandTotal($get)));
    }

    /** Format angka ke ribuan */
    private static function formatNumber($value): string
    {
        if (!$value) return '0';
        
        if (is_string($value) && strpos($value, '.') !== false) {
            $value = preg_replace('/[^0-9]/', '', $value);
        }
        
        $clean = is_string($value) ? preg_replace('/[^0-9]/', '', $value) : $value;
        return number_format((float) $clean, 0, ',', '.');
    }

    /** Hitung total biaya tambahan */
    private static function calculateAdditionalTotal(callable $get): float
    {
        return collect($get('additionalCosts') ?? [])
            ->sum(function ($item) {
                $price = data_get($item, 'price', 0);
                $clean = is_string($price) ? preg_replace('/[^0-9]/', '', $price) : $price;
                return (float) $clean;
            });
    }

    /** Hitung total harga beli + biaya tambahan */
    private static function calculateGrandTotal(callable $get): float
    {
        $purchasePrice = $get('purchase_price');
        $clean = is_string($purchasePrice) ? preg_replace('/[^0-9]/', '', $purchasePrice) : ($purchasePrice ?? 0);
        $harga = (float) $clean;
        $tambahan = self::calculateAdditionalTotal($get);
        return $harga + $tambahan;
    }

    /**
     * ID kendaraan "milik sendiri" yang boleh memakai nomor yang sama:
     * - Edit: kendaraan dari pembelian ini.
     * - Create buyback: kendaraan lama yang cocok No. Rangka / No. Mesin-nya.
     */
    protected static function ownVehicleId(Get $get, $record): ?int
    {
        if ($record?->vehicle_id) {
            return (int) $record->vehicle_id;
        }

        $vin = Vehicle::normalizeIdentifier($get('vin'));
        $engine = Vehicle::normalizeIdentifier($get('engine_number'));

        if (! $vin && ! $engine) {
            return null;
        }

        return Vehicle::query()
            ->where(fn ($q) => $q
                ->when($vin, fn ($q) => $q->orWhere('vin', $vin))
                ->when($engine, fn ($q) => $q->orWhere('engine_number', $engine)))
            ->value('id');
    }

    /** No. Rangka / No. Mesin wajib diisi nomor asli, bukan "-" dsb. */
    protected static function notPlaceholder(string $label, $record): \Closure
    {
        return function (string $attribute, $value, \Closure $fail) use ($label, $record) {
            if (! $record && filled($value) && Vehicle::normalizeIdentifier($value) === null) {
                $fail("{$label} wajib diisi nomor yang benar, tidak boleh \"{$value}\".");
            }
        };
    }
}
