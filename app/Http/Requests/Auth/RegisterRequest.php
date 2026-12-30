<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Keunikan email diperiksa di controller agar dapat mengembalikan HTTP 409 (FR-03). */
    public function rules(): array
    {
        return [
            // Hanya huruf dan spasi (boleh . ' - untuk nama seperti "M. Rizki"); tanpa angka/simbol.
            'nama' => ['required', 'string', 'max:100', "regex:/^[\pL .'-]+$/u"],
            // Simbol yang diizinkan hanya @ . _ - (disamakan dengan validasi aplikasi Android).
            'email' => ['required', 'email', 'max:150', 'regex:/^[A-Za-z0-9._-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}$/'],
            // Hanya angka 0-9, 8-20 digit.
            'no_telepon' => ['nullable', 'regex:/^[0-9]{8,20}$/'],
            // Hanya huruf dan angka, 8-20 karakter.
            'password' => ['required', 'string', 'min:8', 'max:20', 'regex:/^[A-Za-z0-9]+$/D', 'confirmed'],
            'role' => ['required', Rule::in([User::ROLE_USER, User::ROLE_ORGANIZER])],
        ];
    }

    public function messages(): array
    {
        return [
            'nama.regex' => 'Nama hanya boleh berisi huruf dan spasi (tanpa simbol atau angka).',
            'email.regex' => 'Format email tidak valid. Simbol yang diperbolehkan hanya @ . _ -',
            'no_telepon.regex' => 'Nomor telepon hanya boleh berisi angka (8-20 digit).',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.max' => 'Kata sandi maksimal 20 karakter.',
            'password.regex' => 'Kata sandi hanya boleh berisi huruf dan angka (tanpa simbol atau spasi).',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'role.in' => 'Peran harus USER atau ORGANIZER.',
        ];
    }
}
