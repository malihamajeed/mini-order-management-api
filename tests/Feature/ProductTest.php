<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_is_public_and_paginated(): void
    {
        Product::factory()->count(3)->create();

        $response = $this->getJson('/api/products');

        $response->assertOk()->assertJsonStructure(['data', 'links', 'meta']);
        $this->assertCount(3, $response->json('data'));
    }

    public function test_show_is_public(): void
    {
        $product = Product::factory()->create();

        $this->getJson("/api/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $product->id)
            ->assertJsonPath('data.name', $product->name);
    }

    public function test_show_404s_for_a_missing_product(): void
    {
        $this->getJson('/api/products/999999')->assertStatus(404);
    }

    public function test_store_requires_authentication(): void
    {
        $this->postJson('/api/products', [
            'name' => 'New Product',
            'price' => 9.99,
            'stock' => 5,
        ])->assertStatus(401);
    }

    public function test_update_requires_authentication(): void
    {
        $product = Product::factory()->create();

        $this->putJson("/api/products/{$product->id}", ['name' => 'Renamed'])
            ->assertStatus(401);
    }

    public function test_destroy_requires_authentication(): void
    {
        $product = Product::factory()->create();

        $this->deleteJson("/api/products/{$product->id}")->assertStatus(401);
    }

    public function test_authenticated_user_can_create_update_and_delete_products(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $created = $this->postJson('/api/products', [
            'name' => 'Brand New Widget',
            'price' => 12.50,
            'stock' => 10,
        ])->assertCreated();

        $id = $created->json('data.id');

        $this->putJson("/api/products/{$id}", ['stock' => 20])
            ->assertOk()
            ->assertJsonPath('data.stock', 20);

        $this->deleteJson("/api/products/{$id}")->assertStatus(204);
    }

    public function test_search_filters_by_name_or_description(): void
    {
        Product::factory()->create(['name' => 'Wireless Mouse', 'description' => 'A mouse']);
        Product::factory()->create(['name' => 'Keyboard', 'description' => 'wireless capable keyboard']);
        Product::factory()->create(['name' => 'Monitor', 'description' => 'A screen']);

        $response = $this->getJson('/api/products?search=wireless')->assertOk();

        $names = collect($response->json('data'))->pluck('name')->sort()->values()->all();

        $this->assertSame(['Keyboard', 'Wireless Mouse'], $names);
    }

    public function test_min_and_max_price_filter_the_price_range(): void
    {
        Product::factory()->create(['name' => 'Cheap', 'price' => 5]);
        Product::factory()->create(['name' => 'Mid', 'price' => 50]);
        Product::factory()->create(['name' => 'Expensive', 'price' => 500]);

        $response = $this->getJson('/api/products?min_price=10&max_price=100')->assertOk();

        $names = collect($response->json('data'))->pluck('name')->all();

        $this->assertSame(['Mid'], $names);
    }

    public function test_in_stock_true_excludes_out_of_stock_products(): void
    {
        Product::factory()->create(['name' => 'InStock', 'stock' => 5]);
        Product::factory()->outOfStock()->create(['name' => 'OutOfStock']);

        $response = $this->getJson('/api/products?in_stock=true')->assertOk();

        $names = collect($response->json('data'))->pluck('name')->all();

        $this->assertSame(['InStock'], $names);
    }

    public function test_sort_by_price_descending_orders_correctly(): void
    {
        Product::factory()->create(['name' => 'A', 'price' => 10]);
        Product::factory()->create(['name' => 'B', 'price' => 30]);
        Product::factory()->create(['name' => 'C', 'price' => 20]);

        $response = $this->getJson('/api/products?sort_by=price&sort_dir=desc')->assertOk();

        $names = collect($response->json('data'))->pluck('name')->all();

        $this->assertSame(['B', 'C', 'A'], $names);
    }

    public function test_invalid_sort_by_is_rejected_rather_than_used_as_a_raw_column(): void
    {
        $this->getJson('/api/products?sort_by=password')->assertStatus(422);
    }

    public function test_destroy_soft_deletes_the_product(): void
    {
        Sanctum::actingAs(User::factory()->create(), ['*']);

        $product = Product::factory()->create();

        $this->deleteJson("/api/products/{$product->id}")->assertStatus(204);

        // Gone from the public index...
        $response = $this->getJson('/api/products')->assertOk();
        $this->assertNotContains($product->id, collect($response->json('data'))->pluck('id')->all());

        // ...and from show...
        $this->getJson("/api/products/{$product->id}")->assertStatus(404);

        // ...but the row itself still exists, just soft-deleted.
        $this->assertSoftDeleted('products', ['id' => $product->id]);
    }
}
