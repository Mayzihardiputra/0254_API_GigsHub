<?php

namespace App\Http\Requests\Lineup;

use App\Models\Event;
use App\Models\Lineup;
use App\Rules\WithoutSymbols;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Validasi Create (POST /api/events/{event}/lineups) dan Update (PUT /api/lineups/{lineup}) lineup
 * (FR-19, FR-20, FR-22).
 */
class LineupRequest extends FormRequest
{
    private function lineup(): ?Lineup
    {
        $lineup = $this->route('lineup');

        return $lineup instanceof Lineup ? $lineup : null;
    }

    /** Event tempat lineup berada: dari {event} saat Create, dari lineup saat Update. */
    private function targetEvent(): Event
    {
        return $this->lineup()?->event ?? $this->route('event');
    }

    /** Hanya Organizer pemilik event yang boleh mengelola lineup (NFR-14). */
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
        return [
            'nama_artis' => ['required', 'string', 'max:100', new WithoutSymbols],
            'genre' => ['required', 'string', 'max:50', new WithoutSymbols],
            'panggung' => ['required', 'string', 'max:50', new WithoutSymbols],
            'waktu_mulai' => ['required', 'date'],
            'waktu_selesai' => ['required', 'date', 'after:waktu_mulai'],
            'urutan_tampil' => ['required', 'integer', 'min:1', 'max:999'],
            'deskripsi' => ['nullable', 'string', 'max:2000', new WithoutSymbols],
        ];
    }

    /** Aturan jadwal FR-20: di dalam rentang jadwal event dan tidak bentrok di panggung yang sama. */
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->hasAny(['waktu_mulai', 'waktu_selesai', 'panggung'])) {
                    return;
                }

                $event = $this->targetEvent();
                $mulai = Carbon::parse($this->input('waktu_mulai'));
                $selesai = Carbon::parse($this->input('waktu_selesai'));

                $mulaiEvent = $event->tanggal_mulai->format('d-m-Y H:i');
                $akhirEvent = $event->tanggal_selesai->format('d-m-Y H:i');

                if ($mulai->lt($event->tanggal_mulai)) {
                    $validator->errors()->add('waktu_mulai', "Waktu mulai tidak boleh lebih awal dari mulainya event ({$mulaiEvent}).");
                } elseif ($mulai->gte($event->tanggal_selesai)) {
                    $validator->errors()->add('waktu_mulai', "Waktu mulai harus sebelum event berakhir ({$akhirEvent}).");
                }
                if ($selesai->gt($event->tanggal_selesai)) {
                    $validator->errors()->add('waktu_selesai', "Waktu selesai tidak boleh melewati akhir event ({$akhirEvent}).");
                }
                if ($validator->errors()->hasAny(['waktu_mulai', 'waktu_selesai'])) {
                    return;
                }

                $bentrok = Lineup::where('id_event', $event->id_event)
                    ->where('panggung', $this->input('panggung'))
                    ->when($this->lineup(), fn ($q, Lineup $self) => $q->whereKeyNot($self->id_lineup))
                    ->where('waktu_mulai', '<', $selesai)
                    ->where('waktu_selesai', '>', $mulai)
                    ->orderBy('waktu_mulai')
                    ->first();

                if ($bentrok) {
                    $validator->errors()->add('waktu_mulai', sprintf(
                        'Jadwal bentrok dengan %s di panggung %s (%s–%s).',
                        $bentrok->nama_artis,
                        $bentrok->panggung,
                        $bentrok->waktu_mulai->format('H:i'),
                        $bentrok->waktu_selesai->format('H:i'),
                    ));
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'nama_artis' => 'Nama artis',
            'genre' => 'Genre',
            'panggung' => 'Panggung',
            'waktu_mulai' => 'Waktu mulai',
            'waktu_selesai' => 'Waktu selesai',
            'urutan_tampil' => 'Urutan tampil',
            'deskripsi' => 'Deskripsi',
        ];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'string' => ':attribute harus berupa teks.',
            'max' => ':attribute maksimal :max karakter.',
            'date' => ':attribute bukan tanggal yang valid.',
            'integer' => ':attribute harus berupa angka bulat.',
            'urutan_tampil.min' => 'Urutan tampil minimal :min.',
            'urutan_tampil.max' => 'Urutan tampil maksimal :max.',
            'waktu_selesai.after' => 'Waktu selesai harus lebih besar dari waktu mulai.',
        ];
    }
}
