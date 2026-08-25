<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private readonly OrderService $orderService)
    {
    }

    /**
     * Create a new order for the authenticated user.
     */
    public function store(StoreOrderRequest $request): JsonResponse
    {
        $order = $this->orderService->createOrder(
            $request->user(),
            $request->validated('items'),
        );

        return (new OrderResource($order))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * List the authenticated user's own orders, newest first. Never exposes
     * other users' orders.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->integer('per_page', 15);
        $perPage = $perPage > 0 ? $perPage : 15;

        $orders = $request->user()
            ->orders()
            ->with('items.product')
            ->latest()
            ->paginate($perPage);

        return OrderResource::collection($orders)->response();
    }

    /**
     * Show a single order belonging to the authenticated user.
     *
     * Scoped through the user's own orders() relation (rather than a global
     * Order::findOrFail/route-model-binding) so that requesting someone
     * else's order id 404s instead of 403 — this avoids confirming to a
     * non-owner that the order id even exists.
     */
    public function show(Request $request, int $order): OrderResource
    {
        $order = $request->user()
            ->orders()
            ->with('items.product')
            ->findOrFail($order);

        return new OrderResource($order);
    }
}
