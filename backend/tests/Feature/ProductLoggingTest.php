<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ProductLoggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_created_product_logs_only_safe_context_after_persistence(): void
    {
        $user = User::factory()->create();
        Log::spy();

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/products', [
            'name' => 'PRIVATE_PRODUCT_NAME',
            'sku' => 'LOG-TEST-001',
            'category' => 'Test',
            'price' => 1000,
            'stock' => 2,
            'status' => 'available',
            'description' => 'PRIVATE_DESCRIPTION',
            'password' => 'DO_NOT_LOG_PASSWORD',
            'token' => 'DO_NOT_LOG_TOKEN',
        ]);

        $response->assertCreated();
        $id = $response->json('data.id');
        $this->assertDatabaseHas('products', ['id' => $id]);

        Log::shouldHaveReceived('info')->once()->with('product_created', [
            'event' => 'product_created',
            'actor' => $user->id,
            'action' => 'create_product',
            'reason' => 'product_saved',
            'product_id' => $id,
        ]);
        Log::shouldNotHaveReceived('warning');
    }

    public function test_update_logs_success_without_product_values(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();
        Log::spy();

        $this->actingAs($user, 'sanctum')->putJson('/api/products/'.$product->id, [
            'description' => 'PRIVATE_UPDATED_DESCRIPTION',
        ])->assertOk();

        Log::shouldHaveReceived('info')->once()->with('product_updated', [
            'event' => 'product_updated',
            'actor' => $user->id,
            'action' => 'update_product',
            'reason' => 'product_saved',
            'product_id' => $product->id,
        ]);
    }

    public function test_failed_creation_logs_rule_names_without_input_and_preserves_422(): void
    {
        $user = User::factory()->create();
        Log::spy();

        $this->actingAs($user, 'sanctum')->postJson('/api/products', [
            'name' => 'PRIVATE_INVALID_INPUT',
            'sku' => 'LOG-INVALID-001',
            'category' => 'Test',
            'price' => -1,
            'stock' => 2,
            'status' => 'available',
            'password' => 'DO_NOT_LOG_PASSWORD',
        ])->assertUnprocessable()->assertJsonValidationErrors(['price']);

        Log::shouldHaveReceived('warning')->once()->with('product_validation_failed', [
            'event' => 'product_validation_failed',
            'actor' => $user->id,
            'action' => 'create_product',
            'reason' => 'validation_failed',
            'failed_rules' => ['price' => ['Min']],
        ]);
        Log::shouldNotHaveReceived('info');
        $this->assertDatabaseCount('products', 0);
    }

    public function test_failed_update_logs_warning_and_does_not_change_product(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create(['stock' => 2]);
        Log::spy();

        $this->actingAs($user, 'sanctum')->putJson('/api/products/'.$product->id, [
            'stock' => -1,
        ])->assertUnprocessable()->assertJsonValidationErrors(['stock']);

        Log::shouldHaveReceived('warning')->once()->with('product_validation_failed', [
            'event' => 'product_validation_failed',
            'actor' => $user->id,
            'action' => 'update_product',
            'reason' => 'validation_failed',
            'failed_rules' => ['stock' => ['Min']],
        ]);
        Log::shouldNotHaveReceived('info');
        $this->assertSame(2, $product->fresh()->stock);
    }

    public function test_missing_product_does_not_log_success(): void
    {
        $user = User::factory()->create();
        Log::spy();

        $this->actingAs($user, 'sanctum')->putJson('/api/products/999999', [
            'stock' => 1,
        ])->assertNotFound();

        Log::shouldNotHaveReceived('info');
        Log::shouldNotHaveReceived('warning');
    }
}
