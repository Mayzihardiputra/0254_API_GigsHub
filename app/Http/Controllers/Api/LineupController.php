<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Lineup\LineupRequest;
use App\Http\Resources\LineupResource;
use App\Models\Event;
use App\Models\Lineup;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lineup Management CRUDS (SRS Fitur 3, FR-19 s.d. FR-24).
 */
class LineupController extends Controller
{
    /** GET /api/events/{event}/lineups?q=&panggung= — rundown lineup suatu event (FR-21, FR-24). */
    public function index(Request $request, Event $event): JsonResponse
    {
        if (! $event->isVisibleTo($request->user('api'))) {
            return ApiResponse::error('Data tidak ditemukan.', 404);
        }

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'panggung' => ['nullable', 'string', 'max:50'],
        ]);

        $keyword = trim((string) ($filters['q'] ?? ''));

        $lineups = $event->lineups()
            ->when($keyword !== '', function (Builder $q) use ($keyword) {
                $like = '%'.$keyword.'%';
                $q->where(fn (Builder $w) => $w->where('nama_artis', 'like', $like)->orWhere('genre', 'like', $like));
            })
            ->when($filters['panggung'] ?? null, fn (Builder $q, string $panggung) => $q->where('panggung', $panggung))
            ->orderBy('waktu_mulai')
            ->orderBy('urutan_tampil')
            ->get();

        return ApiResponse::success(LineupResource::collection($lineups)->resolve());
    }

    /** POST /api/events/{event}/lineups — Create lineup pada event milik Organizer login (FR-19, FR-20). */
    public function store(LineupRequest $request, Event $event): JsonResponse
    {
        $lineup = $event->lineups()->create($request->validated());

        return ApiResponse::success((new LineupResource($lineup))->resolve(), 'Lineup berhasil ditambahkan.', 201);
    }

    /** PUT /api/lineups/{lineup} — Update lineup (FR-22). */
    public function update(LineupRequest $request, Lineup $lineup): JsonResponse
    {
        $lineup->update($request->validated());

        return ApiResponse::success((new LineupResource($lineup))->resolve(), 'Lineup berhasil diperbarui.');
    }

    /** DELETE /api/lineups/{lineup} — hapus lineup, kecuali pada event berstatus SELESAI (FR-23). */
    public function destroy(Request $request, Lineup $lineup): JsonResponse
    {
        if (! $lineup->event->isOwnedBy($request->user('api'))) {
            return ApiResponse::error('Anda tidak memiliki akses ke event ini.', 403);
        }

        if ($lineup->event->status === Event::SELESAI) {
            return ApiResponse::error('Lineup pada event yang sudah SELESAI tidak dapat dihapus.', 409);
        }

        $lineup->delete();

        return ApiResponse::success(null, 'Lineup berhasil dihapus.');
    }
}
