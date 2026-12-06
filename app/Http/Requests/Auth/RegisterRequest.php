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
            'nama' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150'],
            'no_telepon' => ['nullable', 'regex:/^[0-9+]{8,20}$/'],
            'password' => ['required', 'string', 'min:8', 'max:64', 'confirmed'],
            'role' => ['required', Rule::in([User::ROLE_USER, User::ROLE_ORGANIZER])],
        ];
    }

    public function messages(): array
    {
        return [
            'no_telepon.regex' => 'Nomor telepon hanya boleh berisi angka (8-20 digit).',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'role.in' => 'Peran harus USER atau ORGANIZER.',
        ];
    }
}
