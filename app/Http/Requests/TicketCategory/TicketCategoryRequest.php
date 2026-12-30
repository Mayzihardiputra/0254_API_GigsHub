<?php

namespace App\Http\Requests\TicketCategory;

use App\Models\Event;
use App\Models\TicketCategory;
use App\Rules\WithoutSymbols;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * Validasi Create (POST /api/events/{event}/ticket-categories) dan Update (PUT /api/ticket-categories/{category})
 * kategori tiket (FR-25, FR-26, FR-28).
 */
class TicketCategoryRequest extends FormRequest
{
    private function category(): ?TicketCategory
    {
        $category = $this->route('category');

        return $category instanceof TicketCategory ? $category : null;
    }

    /** Event pemilik kategori: dari {event} saat Create, dari kategori saat Update. */
    private function targetEvent(): Event
    {
        return $this->category()?->event ?? $this->route('event');
    }

    /** Hanya Organizer pemilik event yang boleh mengelola kategori tiket (NFR-14). */
    public function authorize(): bool
    {
        return $this->targetEvent()->isOwnedBy($this->user('api'));
    }

    protected function failedAuthorization(): void
    {
        throw new HttpResponseException(ApiResponse::error('Anda tidak memiliki akses ke event ini.', 403));
    }

    public function rules(): array
    {
        $event = $this->targetEvent();

        return [
            'nama_kategori' => [
                'required', 'string', 'max:50', new WithoutSymbols,
                // Nama kategori unik dalam satu event (FR-26).
                Rule::unique('ticket_categories', 'nama_kategori')
                    ->where('id_event', $event->id_event)
                    ->ignore($this->category()?->id_kategori_tiket, 'id_kategori_tiket'),
            ],
            'harga' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'kuota' => ['required', 'integer', 'min:1', 'max:1000000'],
            'maks_per_pesanan' => ['required', 'integer', 'between:1,10'],
            'mulai_jual' => ['required', 'date'],
            'akhir_jual' => ['required', 'date', 'after:mulai_jual'],
            'deskripsi' => ['nullable', 'string', 'max:1000', new WithoutSymbols],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    /** Aturan bisnis yang bergantung pada data tersimpan (FR-26, FR-28). */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                $event = $this->targetEvent();

                if (! $validator->errors()->hasAny(['mulai_jual', 'akhir_jual'])
                    && Carbon::parse($this->input('akhir_jual'))->gt($event->tanggal_mulai)) {
                    $validator->errors()->add('akhir_jual', sprintf(
                        'Akhir penjualan tidak boleh melewati tanggal mulai event (%s).',
                        $event->tanggal_mulai->format('d-m-Y H:i'),
                    ));
                }

                $category = $this->category();

                // Waktu yang tidak diubah tetap diterima agar kategori yang sudah dijual masih bisa diperbarui.
                if (! $validator->errors()->has('mulai_jual')) {
                    $mulai = Carbon::parse($this->input('mulai_jual'));
                    if ($mulai->lt(today()) && ! $category?->mulai_jual->equalTo($mulai)) {
                        $validator->errors()->add('mulai_jual', 'Mulai penjualan tidak boleh sebelum hari ini.');
                    }
                }

                if (! $category) {
                    return;
                }

                if (! $validator->errors()->has('kuota') && (int) $this->input('kuota') < $category->terjual) {
                    $validator->errors()->add(
                        'kuota',
                        "Kuota tidak boleh lebih kecil dari jumlah tiket terjual ({$category->terjual})."
                    );
                }

                if (! $validator->errors()->has('harga')
                    && (float) $this->input('harga') !== (float) $category->harga
                    && $category->orders()->exists()) {
                    $validator->errors()->add('harga', 'Harga tidak dapat diubah karena kategori ini sudah memiliki pesanan.');
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'nama_kategori' => 'Nama kategori',
            'harga' => 'Harga',
            'kuota' => 'Kuota',
            'maks_per_pesanan' => 'Maksimal tiket per pesanan',
            'mulai_jual' => 'Mulai penjualan',
            'akhir_jual' => 'Akhir penjualan',
            'deskripsi' => 'Deskripsi',
            'is_active' => 'Status aktif',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'string' => ':attribute harus berupa teks.',
            'max' => ':attribute maksimal :max karakter.',
            'numeric' => ':attribute harus berupa angka.',
            'integer' => ':attribute harus berupa angka bulat.',
            'date' => ':attribute bukan tanggal yang valid.',
            'boolean' => ':attribute harus bernilai true atau false.',
            'nama_kategori.unique' => 'Nama kategori sudah dipakai pada event ini.',
            'harga.min' => 'Harga tidak boleh negatif.',
            'harga.max' => 'Harga terlalu besar.',
            'kuota.min' => 'Kuota minimal :min tiket.',
            'kuota.max' => 'Kuota maksimal :max tiket.',
            'maks_per_pesanan.between' => 'Maksimal tiket per pesanan harus antara :min dan :max.',
            'akhir_jual.after' => 'Akhir penjualan harus setelah mulai penjualan.',
        ];
    }
}
