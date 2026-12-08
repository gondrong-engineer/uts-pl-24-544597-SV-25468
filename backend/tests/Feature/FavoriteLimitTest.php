<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FavoriteLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_fourth_distinct_favorite_is_rejected_without_changing_the_list(): void
    {
        $user = User::factory()->create();
        $products = Product::factory()->count(4)->create();
        $acceptedProducts = $products->take(3);
        $fourthProduct = $products->last();

        $this->actingAs($user, 'sanctum');

        foreach ($acceptedProducts as $product) {
            $this->postJson('/api/products/'.$product->id.'/favorite')
                ->assertCreated()
                ->assertExactJson([
                    'status' => 'success',
                    'data' => ['product_id' => $product->id],
                ]);
        }

        $this->postJson('/api/products/'.$fourthProduct->id.'/favorite')
            ->assertUnprocessable()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('code', 'favorite_limit_reached');

        $this->getJson('/api/favorites')->assertOk()->assertExactJson([
            'status' => 'success',
            'data' => $acceptedProducts->map(fn (Product $product) => $product->only(['id', 'name', 'sku']))->values()->all(),
            'meta' => ['count' => 3, 'limit' => 3],
        ]);

        $this->assertDatabaseCount('product_favorites', 3);
        foreach ($acceptedProducts as $product) {
            $this->assertDatabaseHas('product_favorites', [
                'user_id' => $user->id,
                'product_id' => $product->id,
            ]);
        }
        $this->assertDatabaseMissing('product_favorites', [
            'user_id' => $user->id,
            'product_id' => $fourthProduct->id,
        ]);
    }
}
