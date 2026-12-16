<?php

use App\Models\Vehicle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Bersihkan isian "-", "0", "TIDAK ADA", dll. di plat nomor & nomor BPKB
 * menjadi NULL, supaya tidak bentrok dengan index UNIQUE.
 */
return new class extends Migration
{
    public function up(): void
    {
        $placeholders = array_values(array_filter(Vehicle::EMPTY_IDENTIFIER_PLACEHOLDERS, fn ($v) => $v !== ''));

        foreach (['license_plate', 'bpkb_number'] as $column) {
            DB::table('vehicles')
                ->where(function ($q) use ($column, $placeholders) {
                    $q->whereIn(DB::raw("UPPER(TRIM({$column}))"), $placeholders)
                      ->orWhereRaw("TRIM({$column}) = ''");
                })
                ->update([$column => null]);
        }
    }

    public function down(): void
    {
        // Tidak dikembalikan: "-" memang tidak boleh ada di kolom UNIQUE.
    }
};
