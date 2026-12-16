<?php

namespace App\Rules;

use App\Models\Vehicle;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validasi unik untuk nomor identitas kendaraan (vin, engine_number,
 * license_plate, bpkb_number) yang menormalkan nilai dulu, sama seperti
 * mutator di model Vehicle. Isian seperti "-" dianggap kosong dan dilewati,
 * sehingga tidak pernah memicu UniqueConstraintViolation di database.
 */
class UniqueVehicleIdentifier implements ValidationRule
{
    public function __construct(
        protected string $column,
        protected string $label,
        protected ?int $ignoreVehicleId = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $isPlate = $this->column === 'license_plate';

        $normalized = $isPlate
            ? Vehicle::normalizeLicensePlate($value)
            : Vehicle::normalizeIdentifier($value);

        if ($normalized === null) {
            return;
        }

        $owner = Vehicle::with('vehicleModel')
            // Plat dibandingkan tanpa spasi: "D4253YX" lama = "D 4253 YX" baru.
            ->when(
                $isPlate,
                fn ($q) => $q->whereRaw("REPLACE(license_plate, ' ', '') = ?", [str_replace(' ', '', $normalized)]),
                fn ($q) => $q->where($this->column, $normalized),
            )
            ->when($this->ignoreVehicleId, fn ($q) => $q->whereKeyNot($this->ignoreVehicleId))
            ->first();

        if ($owner) {
            $fail(sprintf(
                '%s "%s" sudah dipakai motor lain (%s, No. Rangka %s). Periksa kembali, atau kosongkan jika belum ada.',
                $this->label,
                $normalized,
                trim(($owner->vehicleModel?->name ?? 'Motor') . ' ' . ($owner->license_plate ?? '')),
                $owner->vin,
            ));
        }
    }
}
