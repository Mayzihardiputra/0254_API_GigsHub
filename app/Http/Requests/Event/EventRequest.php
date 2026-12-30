<?php

namespace App\Http\Requests\Event;

use App\Models\Event;
use App\Rules\WithoutSymbols;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * Validasi Create (POST /api/events) dan Update (PUT /api/events/{event}) event (FR-11, FR-12, FR-15).
 */
class EventRequest extends FormRequest
{
    /** Batas jadwal: event paling jauh 2 tahun dari hari ini dan berlangsung paling lama 14 hari. */
    private const MAX_YEARS_AHEAD = 2;
    private const MAX_DURATION_DAYS = 14;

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
        return [
            'judul' => ['required', 'string', 'max:150', new WithoutSymbols],
            'deskripsi' => ['required', 'string', 'max:5000', new WithoutSymbols],
            'genre' => ['required', 'string', 'max:50', new WithoutSymbols],
            'nama_venue' => ['required', 'string', 'max:150', new WithoutSymbols],
            'kota' => ['required', 'string', 'max:100', new WithoutSymbols],
            'alamat_venue' => ['required', 'string', 'max:255', new WithoutSymbols],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'poster_url' => ['nullable', 'url:http,https', 'max:255'],
            'status' => $this->isUpdate()
                ? ['sometimes', 'required', Rule::in(Event::STATUSES)]
                : ['nullable', Rule::in([Event::DRAFT, Event::PUBLISHED])],
        ];
    }

    /** Validasi jadwal (FR-12) dan transisi status pada Update (FR-15). */
    public function after(): array
    {
        return [
            fn (Validator $validator) => $this->validateSchedule($validator),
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

    /** Saat Update, tanggal yang tidak diubah tetap diterima agar event lama masih bisa diperbarui. */
    private function validateSchedule(Validator $validator): void
    {
        if ($validator->errors()->has('tanggal_mulai')) {
            return;
        }

        $event = $this->event();
        $mulai = Carbon::parse($this->input('tanggal_mulai'));
        $startChanged = ! $event?->tanggal_mulai->equalTo($mulai);

        if ($startChanged && $mulai->lte(now())) {
            $validator->errors()->add('tanggal_mulai', 'Tanggal mulai harus setelah waktu sekarang.');
        } elseif ($startChanged && $mulai->gt(now()->addYearsNoOverflow(self::MAX_YEARS_AHEAD)->endOfDay())) {
            $validator->errors()->add(
                'tanggal_mulai',
                sprintf('Tanggal mulai maksimal %d tahun dari hari ini.', self::MAX_YEARS_AHEAD)
            );
        }

        if ($validator->errors()->has('tanggal_selesai')) {
            return;
        }

        $selesai = Carbon::parse($this->input('tanggal_selesai'));
        $endChanged = ! $event?->tanggal_selesai->equalTo($selesai);

        if (($startChanged || $endChanged) && $selesai->gt($mulai->copy()->addDays(self::MAX_DURATION_DAYS)->endOfDay())) {
            $validator->errors()->add(
                'tanggal_selesai',
                sprintf('Tanggal selesai maksimal %d hari setelah tanggal mulai.', self::MAX_DURATION_DAYS)
            );
        }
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
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.',
            'status.in' => $this->isUpdate()
                ? 'Status harus DRAFT, PUBLISHED, SELESAI, atau DIBATALKAN.'
                : 'Status event baru harus DRAFT atau PUBLISHED.',
        ];
    }
}
