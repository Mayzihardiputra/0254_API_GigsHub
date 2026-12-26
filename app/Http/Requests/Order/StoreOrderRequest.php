<?php

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi Create Pesanan (FR-32). Periode jual, kuota, dan maksimal per pesanan diperiksa OrderService
 * setelah kategori tiket dikunci.
 */
class StoreOrderRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'id_kategori_tiket' => ['required', 'integer', 'exists:ticket_categories,id_kategori_tiket'],
            'jumlah_tiket' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'id_kategori_tiket.required' => 'Kategori tiket wajib dipilih.',
            'id_kategori_tiket.integer' => 'Kategori tiket tidak valid.',
            'id_kategori_tiket.exists' => 'Kategori tiket tidak ditemukan.',
            'jumlah_tiket.required' => 'Jumlah tiket wajib diisi.',
            'jumlah_tiket.integer' => 'Jumlah tiket harus berupa angka bulat.',
            'jumlah_tiket.min' => 'Jumlah tiket minimal :min.',
        ];
    }
}
