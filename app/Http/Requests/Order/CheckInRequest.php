<?php

namespace App\Http\Requests\Order;

use Illuminate\Foundation\Http\FormRequest;

/** Validasi check-in E-Ticket (FR-40). */
class CheckInRequest extends FormRequest
{
    /** Kode diketik manual di pintu masuk, jadi huruf kecil dan spasi di ujung tetap diterima. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('kode_eticket'))) {
            $this->merge(['kode_eticket' => strtoupper(trim($this->input('kode_eticket')))]);
        }
    }

    public function rules(): array
    {
        return [
            'kode_eticket' => ['required', 'string', 'max:40'],
            // Event yang sedang dibuka Organizer; bila diisi, E-Ticket event lain ditolak.
            'id_event' => ['nullable', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'kode_eticket.required' => 'Kode E-Ticket wajib diisi.',
            'kode_eticket.string' => 'Kode E-Ticket harus berupa teks.',
            'kode_eticket.max' => 'Kode E-Ticket maksimal :max karakter.',
            'id_event.integer' => 'Event tidak valid.',
        ];
    }
}
