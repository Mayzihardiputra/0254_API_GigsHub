<?php

namespace App\Http\Requests\Event;

use App\Models\Event;
use App\Support\ApiResponse;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * Validasi Create (POST /api/events) dan Update (PUT /api/events/{event}) event (FR-11, FR-12, FR-15).
 */
class EventRequest extends FormRequest
{
    private function event(): ?Event
    {
        $event = $this->route('event');

        return $event instanceof Event ? $event : null;
    }

    private function isUpdate(): bool
    {
        return $this->event() !== null;
    }

    /** Update hanya boleh dilakukan Organizer pemilik event (NFR-14). */
    public function authorize(): bool
    {
        return ! $this->isUpdate() || $this->event()->isOwnedBy($this->user('api'));
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(ApiResponse::error('Anda tidak memiliki akses ke event ini.', 403));
    }

    public function rules(): array
    {
        $tanggalMulai = ['required', 'date'];
        if (! $this->isUpdate()) {
            // Event baru harus dijadwalkan di masa depan; saat update tanggal lama tetap boleh dipertahankan.
            $tanggalMulai[] = 'after:now';
        }

        return [
            'judul' => ['required', 'string', 'max:150'],
            'deskripsi' => ['required', 'string', 'max:5000'],
            'genre' => ['required', 'string', 'max:50'],
            'nama_venue' => ['required', 'string', 'max:150'],
            'kota' => ['required', 'string', 'max:100'],
            'alamat_venue' => ['required', 'string', 'max:255'],
            'tanggal_mulai' => $tanggalMulai,
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'poster_url' => ['nullable', 'url:http,https', 'max:255'],
            'status' => $this->isUpdate()
                ? ['sometimes', 'required', Rule::in(Event::STATUSES)]
                : ['nullable', Rule::in([Event::DRAFT, Event::PUBLISHED])],
        ];
    }

    /** Validasi transisi status pada Update (FR-15). */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $event = $this->event();
                $status = $this->input('status');

                if ($event && is_string($status) && in_array($status, Event::STATUSES, true)
                    && ! $event->canTransitionTo($status)) {
                    $validator->errors()->add(
                        'status',
                        "Status event tidak dapat diubah dari {$event->status} menjadi {$status}."
                    );
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'judul' => 'Judul',
            'deskripsi' => 'Deskripsi',
            'genre' => 'Genre',
            'nama_venue' => 'Nama venue',
            'kota' => 'Kota',
            'alamat_venue' => 'Alamat venue',
            'tanggal_mulai' => 'Tanggal mulai',
            'tanggal_selesai' => 'Tanggal selesai',
            'poster_url' => 'URL poster',
            'status' => 'Status',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'string' => ':attribute harus berupa teks.',
            'max' => ':attribute maksimal :max karakter.',
            'date' => ':attribute bukan tanggal yang valid.',
            'url' => ':attribute harus berupa URL yang diawali http:// atau https://.',
            'tanggal_mulai.after' => 'Tanggal mulai harus setelah waktu sekarang.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.',
            'status.in' => $this->isUpdate()
                ? 'Status harus DRAFT, PUBLISHED, SELESAI, atau DIBATALKAN.'
                : 'Status event baru harus DRAFT atau PUBLISHED.',
        ];
    }
}
