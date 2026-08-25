<?php

namespace Tests\Feature;

use App\Jobs\ProcessOrderJob;
use App\Mail\OrderConfirmationMail;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_order_decrements_stock_and_computes_total(): void
    {
        Queue::fake();

        Sanctum::actingAs(User::factory()->create(), ['*']);

        $product = Product::factory()->create(['price' => 10.00, 'stock' => 5]);

        $response = $this->postJson('/api/orders', [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'processing')
            ->assertJsonPath('data.total_price', '30.00');

        $this->assertSame(2, $product->refresh()->stock);

        Queue::assertPushed(ProcessOrderJob::class);
    }

    public function test_insufficient_stock_returns_422_and_leaves_stock_unchanged(): void
    {
        Queue::fake();

        Sanctum::actingAs(User::factory()->create(), ['*']);

        $product = Product::factory()->create(['price' => 10.00, 'stock' => 1]);

        $response = $this->postJson('/api/orders', [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 5],
            ],
        ]);

        $response->assertStatus(422);

        // The DB::transaction() in OrderService must have rolled back: no
        // stock decrement and no order/items persisted.
        $this->assertSame(1, $product->refresh()->stock);
        $this->assertSame(0, Order::count());

        Queue::assertNotPushed(ProcessOrderJob::class);
    }

    public function test_user_only_sees_their_own_orders(): void
    {
        Queue::fake();

        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $productA = Product::factory()->create(['stock' => 10]);
        $productB = Product::factory()->create(['stock' => 10]);

        Sanctum::actingAs($userA, ['*']);
        $this->postJson('/api/orders', ['items' => [['product_id' => $productA->id, 'quantity' => 1]]])
            ->assertCreated();

        Sanctum::actingAs($userB, ['*']);
        $this->postJson('/api/orders', ['items' => [['product_id' => $productB->id, 'quantity' => 1]]])
            ->assertCreated();

        Sanctum::actingAs($userA, ['*']);
        $response = $this->getJson('/api/orders')->assertOk();

        $this->assertCount(1, $response->json('data'));
    }

    public function test_requesting_another_users_order_returns_404_not_403(): void
    {
        Queue::fake();

        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $product = Product::factory()->create(['stock' => 10]);

        Sanctum::actingAs($userA, ['*']);
        $orderId = $this->postJson('/api/orders', ['items' => [['product_id' => $product->id, 'quantity' => 1]]])
            ->assertCreated()
            ->json('data.id');

        Sanctum::actingAs($userB, ['*']);
        $this->getJson("/api/orders/{$orderId}")->assertStatus(404);
    }

    /**
     * Nice-to-have per the task: manually run the job's handle() (rather than
     * going through the queue) and confirm it flips the order to 'completed'
     * and sends the confirmation email.
     */
    public function test_process_order_job_completes_the_order_and_sends_a_confirmation_email(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $product = Product::factory()->create(['price' => 10, 'stock' => 5]);

        $order = Order::create([
            'user_id' => $user->id,
            'status' => 'processing',
            'total_price' => 10,
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 10,
            'subtotal' => 10,
        ]);

        (new ProcessOrderJob($order))->handle();

        $this->assertSame('completed', $order->fresh()->status);

        Mail::assertSent(OrderConfirmationMail::class, function ($mail) use ($order) {
            return $mail->order->id === $order->id;
        });
    }
}
