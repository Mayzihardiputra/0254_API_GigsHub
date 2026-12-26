<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Review\ReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\Event;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Review and Rating Management (SRS Fitur 6, FR-42 s.d. FR-47).
 */
class ReviewController extends Controller
{
    private const PER_PAGE = 10;

    /**
     * GET /api/events/{event}/reviews?q=&rating=&page= — ulasan event untuk User (FR-44, FR-47).
     * "ulasan_saya" dan "boleh_mengulas" menentukan tombol Tulis atau Ubah Ulasan pada aplikasi.
     */
    public function index(Request $request, Event $event): JsonResponse
    {
        $user = $request->user('api');

        if (! $event->isVisibleTo($user)) {
            return ApiResponse::error('Data tidak ditemukan.', 404);
        }

        $mine = $event->reviews()->with('user')->where('id_user', $user->id_user)->first();

        return $this->paginate($request, $event->reviews(), [
            ...$this->ratingSummary($event),
            'ulasan_saya' => $mine ? (new ReviewResource($mine))->resolve() : null,
            'boleh_mengulas' => $mine === null && $this->reasonCannotReview($event, $user) === null,
        ]);
    }

    /** GET /api/organizer/events/{event}/reviews?q=&rating=&page= — ulasan pada event miliknya (FR-47). */
    public function indexForOrganizer(Request $request, Event $event): JsonResponse
    {
        if (! $event->isOwnedBy($request->user('api'))) {
            return ApiResponse::error('Anda tidak memiliki akses ke event ini.', 403);
        }

        return $this->paginate($request, $event->reviews(), $this->ratingSummary($event));
    }

    /** GET /api/reviews/me?q=&rating=&page= — Ulasan Saya (FR-44). */
    public function mine(Request $request): JsonResponse
    {
        return $this->paginate($request, $request->user('api')->reviews()->with('event'));
    }

    /** POST /api/events/{event}/reviews — satu ulasan per event bagi pemilik tiket LUNAS (FR-42, FR-43). */
    public function store(ReviewRequest $request, Event $event): JsonResponse
    {
        $user = $request->user('api');

        if (! $event->isVisibleTo($user)) {
            return ApiResponse::error('Data tidak ditemukan.', 404);
        }
        if ($reason = $this->reasonCannotReview($event, $user)) {
            return ApiResponse::error(...$reason);
        }

        try {
            $review = $event->reviews()->create([...$request->validated(), 'id_user' => $user->id_user]);
        } catch (UniqueConstraintViolationException) {
            // Dijaga UNIQUE (id_user, id_event), sehingga tombol Kirim yang tertekan dua kali tetap aman.
            return ApiResponse::error('Anda sudah memberi ulasan untuk event ini.', 409);
        }

        return $this->respond($review, 'Ulasan berhasil dikirim.', 201);
    }

    /** PUT /api/reviews/{review} — ubah rating dan komentar ulasan sendiri (FR-45). */
    public function update(ReviewRequest $request, Review $review): JsonResponse
    {
        if ($denied = $this->denyUnlessAuthor($request, $review)) {
            return $denied;
        }

        $review->update($request->validated());

        return $this->respond($review, 'Ulasan berhasil diperbarui.');
    }

    /** DELETE /api/reviews/{review} — hapus ulasan sendiri (FR-46). */
    public function destroy(Request $request, Review $review): JsonResponse
    {
        if ($denied = $this->denyUnlessAuthor($request, $review)) {
            return $denied;
        }

        $review->delete();

        return ApiResponse::success(null, 'Ulasan berhasil dihapus.');
    }

    /**
     * Syarat menulis ulasan (FR-42), di luar ulasan ganda.
     *
     * @return array{0: string, 1: int}|null pesan dan kode HTTP, atau null bila boleh
     */
    private function reasonCannotReview(Event $event, User $user): ?array
    {
        $hasTicket = $event->orders()
            ->where('id_user', $user->id_user)
            ->where('status_order', Order::LUNAS)
            ->exists();

        return match (true) {
            ! $hasTicket => ['Ulasan hanya dapat ditulis oleh pemilik tiket event ini.', 403],
            $event->status === Event::DIBATALKAN => ['Event dibatalkan sehingga tidak dapat diulas.', 409],
            now()->lessThan($event->tanggal_mulai) => ['Ulasan dapat ditulis setelah event dimulai.', 409],
            default => null,
        };
    }

    /** Rata-rata dan jumlah seluruh ulasan event, tidak terpengaruh pencarian atau filter. */
    private function ratingSummary(Event $event): array
    {
        $average = $event->reviews()->avg('rating');

        return [
            'rating_rata_rata' => $average !== null ? round((float) $average, 1) : null,
            'jumlah_ulasan' => $event->reviews()->count(),
        ];
    }

    /** Pencarian komentar, filter bintang, dan paginasi yang sama untuk ketiga daftar ulasan. */
    private function paginate(Request $request, Builder $query, array $extra = []): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $keyword = trim((string) ($filters['q'] ?? ''));

        $page = $query->with('user')
            ->when($filters['rating'] ?? null, fn ($q, $rating) => $q->where('rating', $rating))
            ->when($keyword !== '', fn ($q) => $q->where('komentar', 'like', '%'.$keyword.'%'))
            ->orderByDesc('created_at')
            ->orderByDesc('id_review')
            ->paginate(self::PER_PAGE);

        return ApiResponse::paginated(
            $page,
            ReviewResource::collection($page->getCollection())->resolve(),
            extra: $extra
        );
    }

    private function denyUnlessAuthor(Request $request, Review $review): ?JsonResponse
    {
        return $review->id_user === $request->user('api')->id_user
            ? null
            : ApiResponse::error('Ulasan bukan milik Anda.', 403);
    }

    private function respond(Review $review, string $message, int $status = 200): JsonResponse
    {
        return ApiResponse::success((new ReviewResource($review->load('user')))->resolve(), $message, $status);
    }
}
