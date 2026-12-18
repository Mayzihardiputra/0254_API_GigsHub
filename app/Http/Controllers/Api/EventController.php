<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Event\EventRequest;
use App\Http\Resources\EventResource;
use App\Models\Event;
use App\Models\Order;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Event Management CRUDS (SRS Fitur 2, FR-11 s.d. FR-17).
 * Event yang di-soft-delete (is_active = FALSE) tidak lagi dapat diakses; lihat route binding di AppServiceProvider.
 */
class EventController extends Controller
{
    private const PER_PAGE = 10;

    /** GET /api/events?q=&genre=&kota=&page= — katalog event PUBLISHED untuk User (FR-13, FR-17). */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'genre' => ['nullable', 'string', 'max:50'],
            'kota' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = $this->withAggregates(Event::query())
            ->where('is_active', true)
            ->where('status', Event::PUBLISHED)
            ->when($filters['genre'] ?? null, fn (Builder $q, string $genre) => $q->where('genre', $genre))
            ->when($filters['kota'] ?? null, fn (Builder $q, string $kota) => $q->where('kota', $kota))
            ->orderBy('tanggal_mulai');

        return $this->paginate($this->search($query, $filters['q'] ?? null));
    }

    /**
     * GET /api/events/filters — pilihan filter katalog (FR-17): genre dan kota yang dimiliki event PUBLISHED,
     * sehingga aplikasi hanya menampilkan filter yang benar-benar memiliki hasil.
     */
    public function filters(): JsonResponse
    {
        $published = Event::query()->where('is_active', true)->where('status', Event::PUBLISHED);

        return ApiResponse::success([
            'genres' => (clone $published)->distinct()->orderBy('genre')->pluck('genre')->values(),
            'kota' => (clone $published)->distinct()->orderBy('kota')->pluck('kota')->values(),
        ]);
    }

    /** GET /api/organizer/events?q=&status=&page= — seluruh event milik Organizer login (FR-13, FR-17). */
    public function mine(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(Event::STATUSES)],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = $this->withAggregates(Event::query())
            ->where('is_active', true)
            ->where('id_organizer', $request->user('api')->id_user)
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->orderByDesc('tanggal_mulai');

        return $this->paginate($this->search($query, $filters['q'] ?? null));
    }

    /** GET /api/events/{event} — detail event beserta lineup, kategori tiket, dan rating (FR-14). */
    public function show(Request $request, Event $event): JsonResponse
    {
        $user = $request->user('api');

        if (! $event->isVisibleTo($user)) {
            return ApiResponse::error('Data tidak ditemukan.', 404);
        }

        return ApiResponse::success($this->detail($event, $event->isOwnedBy($user)));
    }

    /** POST /api/events — Create event (FR-11, FR-12). */
    public function store(EventRequest $request): JsonResponse
    {
        $event = Event::create([
            ...$request->validated(),
            'id_organizer' => $request->user('api')->id_user,
            'status' => $request->validated('status') ?? Event::DRAFT,
        ]);

        return ApiResponse::success($this->detail($event, true), 'Event berhasil ditambahkan.', 201);
    }

    /** PUT /api/events/{event} — Update event milik Organizer login (FR-15). */
    public function update(EventRequest $request, Event $event): JsonResponse
    {
        $event->update($request->validated());

        return ApiResponse::success($this->detail($event, true), 'Event berhasil diperbarui.');
    }

    /** DELETE /api/events/{event} — soft-delete (is_active = FALSE) bila tidak ada pesanan aktif (FR-16, NFR-09). */
    public function destroy(Request $request, Event $event): JsonResponse
    {
        if (! $event->isOwnedBy($request->user('api'))) {
            return ApiResponse::error('Anda tidak memiliki akses ke event ini.', 403);
        }

        $hasActiveOrders = $event->orders()
            ->whereIn('status_order', [Order::MENUNGGU_PEMBAYARAN, Order::LUNAS])
            ->exists();

        if ($hasActiveOrders) {
            return ApiResponse::error(
                'Event memiliki pesanan aktif sehingga tidak dapat dihapus. Ubah status event menjadi DIBATALKAN.',
                409
            );
        }

        $event->update(['is_active' => false]);

        return ApiResponse::success(null, 'Event berhasil dihapus.');
    }

    /** Pencarian berdasarkan judul, venue, kota, atau nama artis pada lineup (FR-17). */
    private function search(Builder $query, ?string $keyword): Builder
    {
        $keyword = trim((string) $keyword);
        if ($keyword === '') {
            return $query;
        }

        $like = '%'.$keyword.'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('judul', 'like', $like)
                ->orWhere('nama_venue', 'like', $like)
                ->orWhere('kota', 'like', $like)
                ->orWhereHas('lineups', fn (Builder $lineup) => $lineup->where('nama_artis', 'like', $like));
        });
    }

    /** Harga tiket terendah (kategori aktif), rata-rata rating, dan jumlah ulasan. */
    private function withAggregates(Builder $query): Builder
    {
        return $query
            ->withMin(['ticketCategories as harga_mulai' => fn ($q) => $q->where('is_active', true)], 'harga')
            ->withAvg('reviews as rating_rata_rata', 'rating')
            ->withCount('reviews as jumlah_ulasan');
    }

    private function paginate(Builder $query): JsonResponse
    {
        $page = $query->paginate(self::PER_PAGE);

        return ApiResponse::paginated($page, EventResource::collection($page->getCollection())->resolve());
    }

    /** Pemilik melihat semua kategori tiket; pengguna lain hanya kategori aktif (FR-27). */
    private function detail(Event $event, bool $isOwner): array
    {
        $event->load([
            'organizer',
            'lineups' => fn ($q) => $q->orderBy('waktu_mulai')->orderBy('urutan_tampil'),
            'ticketCategories' => fn ($q) => $q->when(! $isOwner, fn ($q) => $q->where('is_active', true))
                ->orderBy('harga'),
        ]);
        $event->loadMin(['ticketCategories as harga_mulai' => fn ($q) => $q->where('is_active', true)], 'harga')
            ->loadAvg('reviews as rating_rata_rata', 'rating')
            ->loadCount('reviews as jumlah_ulasan');

        return (new EventResource($event))->resolve();
    }
}
