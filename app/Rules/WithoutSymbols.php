<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Menolak teks yang memuat simbol !@#$%^&*(); huruf, angka, dan tanda baca biasa tetap boleh. */
class WithoutSymbols implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && strpbrk($value, '!@#$%^&*()') !== false) {
            $fail(':attribute tidak boleh memakai simbol !@#$%^&*().');
        }
    }
}
