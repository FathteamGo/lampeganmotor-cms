<?php

namespace App\Rules;

use App\Models\Vehicle;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Plat nomor harus berformat Indonesia: "D 1234 ABC".
 * Plat lama yang tidak diubah (saat edit) tidak diperiksa, supaya data
 * lama yang formatnya tidak baku tidak mengunci form.
 */
class ValidLicensePlate implements ValidationRule
{
    public function __construct(protected ?string $original = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $normalized = Vehicle::normalizeLicensePlate($value);

        if ($normalized === null) {
            return;
        }

        if ($this->original !== null && $normalized === Vehicle::normalizeLicensePlate($this->original)) {
            return;
        }

        if (! Vehicle::isValidLicensePlate($normalized)) {
            $fail('Format Plat Nomor tidak valid. Gunakan format kode wilayah, angka, huruf seri — contoh: D 1234 ABC.');
        }
    }
}
