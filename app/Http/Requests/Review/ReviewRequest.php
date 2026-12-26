<?php

namespace App\Http\Requests\Review;

use Illuminate\Foundation\Http\FormRequest;

/** Validasi Create/Update Ulasan (FR-43, FR-45). Syarat tiket dan kepemilikan diperiksa ReviewController. */
class ReviewRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'komentar' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'rating.required' => 'Rating wajib dipilih.',
            'rating.integer' => 'Rating harus berupa angka bulat.',
            'rating.between' => 'Rating harus antara :min dan :max.',
            'komentar.required' => 'Komentar wajib diisi.',
            'komentar.string' => 'Komentar harus berupa teks.',
            'komentar.min' => 'Komentar minimal :min karakter.',
            'komentar.max' => 'Komentar maksimal :max karakter.',
        ];
    }
}
