<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ticket Order Management sisi User (SRS Fitur 5, FR-32 s.d. FR-39).
 * Pesanan yang sudah dihapus dari riwayat dianggap tidak ada; lihat route binding di AppServiceProvider.
 */
class OrderController extends Controller
{
    private const PER_PAGE = 10;

    public function __construct(private readonly OrderService $orders) {}

    /** GET /api/orders?q=&status=&page= — riwayat pesanan milik User login, terbaru lebih dulu (FR-34, FR-39). */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(Order::STATUSES)],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $keyword = trim((string) ($filters['q'] ?? ''));

        $page = Order::query()
            ->with('ticketCategory.event')
            ->where('id_user', $request->user('api')->id_user)
            ->where('is_hidden', false)
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status_order', $status))
            ->when($keyword !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('kode_order', 'like', '%'.$keyword.'%')
                ->orWhereHas('ticketCategory.event', fn ($e) => $e->where('judul', 'like', '%'.$keyword.'%'))))
            ->orderByDesc('id_order')
            ->paginate(self::PER_PAGE);

        return ApiResponse::paginated($page, OrderResource::collection($page->getCollection())->resolve());
    }

    /** GET /api/orders/{order} — detail pesanan dan E-Ticket bila LUNAS (FR-34). */
    public function show(Request $request, Order $order): JsonResponse
    {
        return $this->denyUnlessOwner($request, $order) ?? $this->respond($order);
    }

    /** POST /api/orders — Create pesanan; 409 bila di luar periode jual atau kuota tidak cukup (FR-32, FR-33). */
    public function store(StoreOrderRequest $request): JsonResponse
    {
        $order = $this->orders->create(
            $request->user('api'),
            $request->integer('id_kategori_tiket'),
            $request->integer('jumlah_tiket')
        );

        return $this->respond($order, 'Pesanan berhasil dibuat. Selesaikan pembayaran sebelum batas waktu.', 201);
    }

    /** PATCH /api/orders/{order}/pay — pembayaran simulasi dan penerbitan E-Ticket (FR-35). */
    public function pay(Request $request, Order $order): JsonResponse
    {
        return $this->denyUnlessOwner($request, $order)
            ?? $this->respond($this->orders->pay($order), 'Pembayaran berhasil. E-Ticket sudah terbit.');
    }

    /** PATCH /api/orders/{order}/cancel — batalkan pesanan yang belum dibayar (FR-36). */
    public function cancel(Request $request, Order $order): JsonResponse
    {
        return $this->denyUnlessOwner($request, $order)
            ?? $this->respond($this->orders->cancel($order), 'Pesanan berhasil dibatalkan.');
    }

    /** DELETE /api/orders/{order} — sembunyikan pesanan batal/kedaluwarsa dari riwayat (FR-38). */
    public function destroy(Request $request, Order $order): JsonResponse
    {
        if ($denied = $this->denyUnlessOwner($request, $order)) {
            return $denied;
        }

        if (! in_array($order->status_order, [Order::DIBATALKAN, Order::KEDALUWARSA], true)) {
            return ApiResponse::error('Pesanan aktif atau lunas tidak dapat dihapus.', 409);
        }

        $order->update(['is_hidden' => true]);

        return ApiResponse::success(null, 'Pesanan dihapus dari riwayat.');
    }

    private function denyUnlessOwner(Request $request, Order $order): ?JsonResponse
    {
        return $order->isOwnedBy($request->user('api'))
            ? null
            : ApiResponse::error('Anda tidak memiliki akses ke pesanan ini.', 403);
    }

    private function respond(Order $order, string $message = 'OK', int $status = 200): JsonResponse
    {
        return ApiResponse::success(
            (new OrderResource($order->load('ticketCategory.event')))->resolve(),
            $message,
            $status
        );
    }
}
