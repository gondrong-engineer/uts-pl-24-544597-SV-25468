<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ProductFavoritesApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_real_token_can_add_without_changing_product_or_stock(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $product = Product::factory()->create(['stock' => 0, 'status' => 'discontinued']);
        $before = $product->fresh()->getAttributes();
        $token = $user->createToken('favorites-test')->plainTextToken;
        $this->withToken($token)->postJson('/api/products/'.$product->id.'/favorite', ['user_id' => $other->id])
            ->assertCreated()->assertExactJson(['status' => 'success', 'data' => ['product_id' => $product->id]]);
        $this->assertSame($before, $product->fresh()->getAttributes());
        $this->assertDatabaseHas('product_favorites', ['user_id' => $user->id, 'product_id' => $product->id]);
        $this->assertDatabaseMissing('product_favorites', ['user_id' => $other->id, 'product_id' => $product->id]);
    }

    public function test_duplicate_is_409_both_before_and_at_the_limit(): void
    {
        $user = User::factory()->create();
        $products = Product::factory()->count(3)->create();
        $this->actingAs($user, 'sanctum');
        foreach ($products as $product) {
            $this->postJson('/api/products/'.$product->id.'/favorite')->assertCreated();
            $this->postJson('/api/products/'.$products[0]->id.'/favorite')->assertConflict()->assertExactJson([
                'status' => 'error', 'code' => 'favorite_already_exists', 'message' => 'Produk sudah ada di favorit Anda.',
            ]);
        }
        $this->assertDatabaseCount('product_favorites', 3);
    }

    public function test_list_is_private_ordered_by_addition_and_ignores_owner_input(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $products = Product::factory()->count(3)->create();
        $other->favoriteProducts()->attach($products[1]->id);
        $user->favoriteProducts()->attach($products[2]->id);
        $user->favoriteProducts()->attach($products[0]->id);
        $this->actingAs($user, 'sanctum')->getJson('/api/favorites?user_id='.$other->id)->assertOk()->assertExactJson([
            'status' => 'success',
            'data' => [$products[2]->only(['id', 'name', 'sku']), $products[0]->only(['id', 'name', 'sku'])],
            'meta' => ['count' => 2, 'limit' => 3],
        ]);
    }

    public function test_empty_list_is_200_even_if_another_user_has_favorites(): void
    {
        $other = User::factory()->create();
        $other->favoriteProducts()->attach(Product::factory()->create()->id);
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/favorites')
            ->assertOk()->assertExactJson(['status' => 'success', 'data' => [], 'meta' => ['count' => 0, 'limit' => 3]]);
    }

    public function test_remove_returns_empty_204_frees_slot_and_preserves_others(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $products = Product::factory()->count(4)->create();
        $user->favoriteProducts()->attach($products->take(3)->modelKeys());
        $other->favoriteProducts()->attach($products[0]->id);
        $before = Product::orderBy('id')->get()->map->getAttributes()->all();
        $this->actingAs($user, 'sanctum');
        $this->deleteJson('/api/products/'.$products[0]->id.'/favorite', ['user_id' => $other->id])->assertNoContent();
        $this->assertDatabaseMissing('product_favorites', ['user_id' => $user->id, 'product_id' => $products[0]->id]);
        $this->assertDatabaseHas('product_favorites', ['user_id' => $other->id, 'product_id' => $products[0]->id]);
        $this->postJson('/api/products/'.$products[3]->id.'/favorite')->assertCreated();
        $this->assertSame($before, Product::orderBy('id')->get()->map->getAttributes()->all());
        $this->getJson('/api/favorites')->assertOk()->assertJsonPath('meta.count', 3)->assertJsonPath('data.2.id', $products[3]->id);
    }

    public function test_cannot_remove_others_favorite_or_repeatedly_remove_own(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $product = Product::factory()->create();
        $other->favoriteProducts()->attach($product->id);
        $this->actingAs($user, 'sanctum');
        $expected = ['status' => 'error', 'code' => 'favorite_not_found', 'message' => 'Produk belum ada di favorit Anda.'];
        $this->deleteJson('/api/products/'.$product->id.'/favorite')->assertNotFound()->assertExactJson($expected);
        $this->postJson('/api/products/'.$product->id.'/favorite')->assertCreated();
        $this->deleteJson('/api/products/'.$product->id.'/favorite')->assertNoContent();
        $this->deleteJson('/api/products/'.$product->id.'/favorite')->assertNotFound()->assertExactJson($expected);
        $this->assertDatabaseCount('product_favorites', 1);
        $this->assertDatabaseHas('product_favorites', ['user_id' => $other->id, 'product_id' => $product->id]);
    }

    public function test_all_endpoints_require_authentication_even_for_missing_products(): void
    {
        foreach ([['GET', '/api/favorites'], ['POST', '/api/products/999999/favorite'], ['DELETE', '/api/products/999999/favorite']] as [$method, $url]) {
            $this->json($method, $url)->assertUnauthorized()->assertJsonPath('status', 'error');
        }
        $this->withToken('invalid-token')->getJson('/api/favorites')->assertUnauthorized();
        $this->assertDatabaseCount('product_favorites', 0);
    }

    public function test_missing_product_precedes_quota_and_delete_association_checks(): void
    {
        $user = User::factory()->create();
        $user->favoriteProducts()->attach(Product::factory()->count(3)->create()->modelKeys());
        $this->actingAs($user, 'sanctum');
        foreach (['POST', 'DELETE'] as $method) {
            $this->json($method, '/api/products/999999/favorite')->assertNotFound()->assertExactJson([
                'status' => 'error', 'code' => 'product_not_found', 'message' => 'Produk tidak ditemukan.',
            ]);
        }
        $this->assertDatabaseCount('product_favorites', 3);
    }

    public function test_malformed_ids_are_router_404_without_mutation(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum');
        foreach (['0', '-1', 'abc', '1.5'] as $id) {
            foreach (['POST', 'DELETE'] as $method) {
                $this->json($method, '/api/products/'.$id.'/favorite')->assertNotFound();
            }
        }
        $this->assertDatabaseCount('product_favorites', 0);
    }

    public function test_independent_users_each_have_three_slots(): void
    {
        $products = Product::factory()->count(4)->create();
        foreach (User::factory()->count(2)->create() as $user) {
            $this->actingAs($user, 'sanctum');
            foreach ($products->take(3) as $product) {
                $this->postJson('/api/products/'.$product->id.'/favorite')->assertCreated();
            }
            $this->postJson('/api/products/'.$products[3]->id.'/favorite')->assertUnprocessable();
        }
        $this->assertDatabaseCount('product_favorites', 6);
    }

    public function test_deleting_product_cascades_favorites_and_updates_list_count(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();
        $user->favoriteProducts()->attach($product->id);
        $this->actingAs($user, 'sanctum')->deleteJson('/api/products/'.$product->id)->assertOk();
        $this->getJson('/api/favorites')->assertOk()->assertExactJson([
            'status' => 'success', 'data' => [], 'meta' => ['count' => 0, 'limit' => 3],
        ]);
        $this->assertDatabaseCount('product_favorites', 0);
    }

    public function test_mutation_log_contains_only_safe_context(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();
        Log::shouldReceive('log')->once()->with('info', 'favorite_mutation', [
            'event' => 'favorite_mutation', 'actor' => $user->id, 'action' => 'add_favorite',
            'reason' => 'favorite_saved', 'product_id' => (string) $product->id, 'http_status' => 201,
        ]);
        $this->actingAs($user, 'sanctum')->postJson('/api/products/'.$product->id.'/favorite', [
            'password' => 'must-not-be-logged', 'email' => 'private@example.test', 'token' => 'private-token',
        ])->assertCreated();
    }
}
