<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\CheckInRequest;
use App\Http\Resources\OrderResource;
use App\Models\Event;
use App\Models\Order;
use App\Services\OrderService;
use App\Support\ApiResponse;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ticket Order Management sisi Organizer: pesanan pada event miliknya dan check-in E-Ticket
 * (SRS Fitur 5, FR-34, FR-40, FR-41).
 */
class OrganizerOrderController extends Controller
{
    private const PER_PAGE = 10;

    /** GET /api/organizer/summary — ringkasan seluruh event aktif milik Organizer login untuk Dasbor. */
    public function dashboard(Request $request): JsonResponse
    {
        $events = Event::query()
            ->where('id_organizer', $request->user('api')->id_user)
            ->where('is_active', true);

        $orders = Order::query()->whereHas(
            'ticketCategory',
            fn ($q) => $q->whereIn('id_event', (clone $events)->select('id_event'))
        );

        return ApiResponse::success(['jumlah_event' => $events->count(), ...$this->summary($orders)]);
    }

    /**
     * GET /api/organizer/events/{event}/orders?q=&status=&status_checkin=&page= (FR-34, FR-41).
     * Pesanan yang disembunyikan User dari riwayatnya tetap tampil di sini.
     */
    public function index(Request $request, Event $event): JsonResponse
    {
        if (! $event->isOwnedBy($request->user('api'))) {
            return ApiResponse::error('Anda tidak memiliki akses ke event ini.', 403);
        }

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(Order::STATUSES)],
            'status_checkin' => ['nullable', Rule::in(Order::STATUSES_CHECKIN)],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $keyword = trim((string) ($filters['q'] ?? ''));

        $page = $event->orders()
            ->with(['ticketCategory.event', 'user'])
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status_order', $status))
            // Hanya pesanan LUNAS yang bisa check-in, jadi "BELUM" tidak memuat pesanan yang batal atau belum dibayar.
            ->when($filters['status_checkin'] ?? null, fn ($q, string $checkin) => $q
                ->where('status_order', Order::LUNAS)
                ->where('status_checkin', $checkin))
            ->when($keyword !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('kode_order', 'like', '%'.$keyword.'%')
                ->orWhereHas('user', fn ($u) => $u->where('nama', 'like', '%'.$keyword.'%'))))
            ->orderByDesc('id_order')
            ->paginate(self::PER_PAGE);

        return ApiResponse::paginated(
            $page,
            OrderResource::collection($page->getCollection())->resolve(),
            extra: ['ringkasan' => $this->summary($event->orders())]
        );
    }

    /** PATCH /api/organizer/orders/check-in — check-in berdasarkan kode_eticket (FR-40). */
    public function checkIn(CheckInRequest $request, OrderService $orders): JsonResponse
    {
        $order = $orders->checkIn(
            $request->user('api'),
            $request->validated('kode_eticket'),
            $request->validated('id_event')
        );

        if ($order === null) {
            return ApiResponse::error('Kode E-Ticket tidak ditemukan pada event milik Anda.', 404);
        }

        return ApiResponse::success(
            (new OrderResource($order->load(['ticketCategory.event', 'user'])))->resolve(),
            'Check-in berhasil.'
        );
    }

    /**
     * Ringkasan pesanan LUNAS pada $orders, tidak terpengaruh pencarian atau filter.
     * Check-in dihitung per tiket agar sebanding dengan tiket terjual.
     */
    private function summary(Builder $orders): array
    {
        $paid = fn () => (clone $orders)->where('status_order', Order::LUNAS);

        return [
            'tiket_terjual' => (int) $paid()->sum('jumlah_tiket'),
            'pendapatan' => (float) $paid()->sum('total_harga'),
            'tiket_checkin' => (int) $paid()->where('status_checkin', Order::CHECKIN_SUDAH)->sum('jumlah_tiket'),
        ];
    }
}
