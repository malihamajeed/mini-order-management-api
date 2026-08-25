<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Jobs\ProcessOrderJob;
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
     * Once the order + items are committed, ProcessOrderJob is dispatched
     * to flip status to 'completed' and email a confirmation asynchronously.
     */
    public function createOrder(User $user, array $items): Order
    {
        $order = DB::transaction(function () use ($user, $items) {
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

        // Dispatched after DB::transaction() returns (i.e. against a
        // committed order), never from inside the closure above: if the
        // queue connection were ever swapped for a synchronous one, the job
        // must not be able to run before the order/items are actually in
        // the database.
        ProcessOrderJob::dispatch($order);

        return $order;
    }
}
