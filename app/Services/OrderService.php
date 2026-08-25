<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OrderService
{
    /**
     * Create an order for the given user from a list of
     * [['product_id' => int, 'quantity' => int], ...] items.
     *
     * Runs inside a DB transaction and locks each product row
     * (SELECT ... FOR UPDATE) before checking/decrementing stock, so
     * concurrent requests for the same product can't oversell it.
     *
     * Extension point for a later phase: once the order + items are
     * committed here, an async follow-up step (e.g. dispatching an
     * OrderCreated event/job that flips status to 'completed') can be
     * added right before the return without touching the logic above.
     */
    public function createOrder(User $user, array $items): Order
    {
        return DB::transaction(function () use ($user, $items) {
            $orderItemsData = [];
            $totalPrice = '0';

            foreach ($items as $item) {
                $product = Product::whereKey($item['product_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $product) {
                    // Should not normally happen (StoreOrderRequest validates
                    // exists:products,id), but guards against a product being
                    // deleted between validation and the transaction.
                    throw new InsufficientStockException(
                        productName: "#{$item['product_id']}",
                        requested: (int) $item['quantity'],
                        available: 0,
                    );
                }

                $quantity = (int) $item['quantity'];

                if ($product->stock < $quantity) {
                    throw new InsufficientStockException(
                        productName: $product->name,
                        requested: $quantity,
                        available: $product->stock,
                    );
                }

                $product->decrement('stock', $quantity);

                $unitPrice = $product->price;
                $subtotal = bcmul((string) $unitPrice, (string) $quantity, 2);
                $totalPrice = bcadd($totalPrice, $subtotal, 2);

                $orderItemsData[] = [
                    'product_id' => $product->id,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'subtotal' => $subtotal,
                ];
            }

            $order = Order::create([
                'user_id' => $user->id,
                'status' => 'processing',
                'total_price' => $totalPrice,
            ]);

            $order->items()->createMany($orderItemsData);

            return $order->load('items.product');
        });
    }
}
