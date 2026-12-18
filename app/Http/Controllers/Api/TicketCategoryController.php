<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TicketCategory\TicketCategoryRequest;
use App\Http\Resources\TicketCategoryResource;
use App\Models\Event;
use App\Models\TicketCategory;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ticket Category Management CRUDS (SRS Fitur 4, FR-25 s.d. FR-31).
 */
class TicketCategoryController extends Controller
{
    /**
     * GET /api/events/{event}/ticket-categories?q=&status= (FR-27, FR-30).
     * Pemilik event melihat semua kategori; pengguna lain hanya kategori aktif.
     */
    public function index(Request $request, Event $event): JsonResponse
    {
        $user = $request->user('api');

        if (! $event->isVisibleTo($user)) {
            return ApiResponse::error('Data tidak ditemukan.', 404);
        }

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', Rule::in(TicketCategory::STATUS_PENJUALAN)],
        ]);

        $keyword = trim((string) ($filters['q'] ?? ''));

        $categories = $event->ticketCategories()
            ->when(! $event->isOwnedBy($user), fn ($q) => $q->where('is_active', true))
            ->when($keyword !== '', fn ($q) => $q->where('nama_kategori', 'like', '%'.$keyword.'%'))
            ->orderBy('harga')
            ->get()
            // Status penjualan dihitung dari waktu sekarang, kuota, dan is_active, sehingga difilter setelah query.
            ->when($filters['status'] ?? null, fn ($items, string $status) => $items
                ->filter(fn (TicketCategory $c) => $c->statusPenjualan() === $status)
                ->values());

        return ApiResponse::success(TicketCategoryResource::collection($categories)->resolve());
    }

    /** POST /api/events/{event}/ticket-categories — Create kategori tiket dengan terjual = 0 (FR-25, FR-26). */
    public function store(TicketCategoryRequest $request, Event $event): JsonResponse
    {
        $category = $event->ticketCategories()->create([...$request->validated(), 'terjual' => 0]);

        return ApiResponse::success(
            (new TicketCategoryResource($category->refresh()))->resolve(),
            'Kategori tiket berhasil ditambahkan.',
            201
        );
    }

    /** PUT /api/ticket-categories/{category} — Update kategori tiket (FR-28). */
    public function update(TicketCategoryRequest $request, TicketCategory $category): JsonResponse
    {
        $category->update($request->validated());

        return ApiResponse::success(
            (new TicketCategoryResource($category))->resolve(),
            'Kategori tiket berhasil diperbarui.'
        );
    }

    /** DELETE /api/ticket-categories/{category} — hanya kategori yang belum memiliki pesanan (FR-29). */
    public function destroy(Request $request, TicketCategory $category): JsonResponse
    {
        if (! $category->event->isOwnedBy($request->user('api'))) {
            return ApiResponse::error('Anda tidak memiliki akses ke event ini.', 403);
        }

        if ($category->orders()->exists()) {
            return ApiResponse::error(
                'Kategori tiket sudah memiliki pesanan sehingga tidak dapat dihapus. Nonaktifkan penjualannya saja.',
                409
            );
        }

        $category->delete();

        return ApiResponse::success(null, 'Kategori tiket berhasil dihapus.');
    }
}
