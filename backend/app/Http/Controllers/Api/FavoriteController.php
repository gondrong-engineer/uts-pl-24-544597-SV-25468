<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FavoriteController extends Controller
{
    private const LIMIT = 3;

    public function index(Request $request): JsonResponse
    {
        $products = $request->user()->favoriteProducts()
            ->orderBy('product_favorites.id')
            ->get(['products.id', 'products.name', 'products.sku'])
            ->map(fn (Product $product) => $product->only(['id', 'name', 'sku']));

        return response()->json([
            'status' => 'success',
            'data' => $products,
            'meta' => ['count' => $products->count(), 'limit' => self::LIMIT],
        ]);
    }

    public function store(Request $request, string $product): JsonResponse
    {
        $response = DB::transaction(function () use ($request, $product) {
            // Serialize ALL favorite mutations of this user before any pivot reads.
            // The user row exists even when there are no favorites to lock yet.
            $user = User::whereKey($request->user()->getAuthIdentifier())->lockForUpdate()->firstOrFail();
            $target = Product::whereKey($product)->lockForUpdate()->first();

            if (!$target) {
                return $this->error('product_not_found', 'Produk tidak ditemukan.', 404);
            }

            if ($user->favoriteProducts()->where('products.id', $target->id)->exists()) {
                return $this->error('favorite_already_exists', 'Produk sudah ada di favorit Anda.', 409);
            }

            if ($user->favoriteProducts()->count() >= self::LIMIT) {
                return $this->error('favorite_limit_reached', 'Maksimal 3 produk favorit per pengguna.', 422);
            }

            $user->favoriteProducts()->attach($target->id);

            return response()->json([
                'status' => 'success',
                'data' => ['product_id' => $target->id],
            ], 201);
        }, 3);

        $this->logResult($request, 'add_favorite', $product, $response);

        return $response;
    }

    public function destroy(Request $request, string $product): JsonResponse|Response
    {
        $response = DB::transaction(function () use ($request, $product) {
            // Same lock order as store: user, product, then pivot.
            $user = User::whereKey($request->user()->getAuthIdentifier())->lockForUpdate()->firstOrFail();
            $target = Product::whereKey($product)->lockForUpdate()->first();

            if (!$target) {
                return $this->error('product_not_found', 'Produk tidak ditemukan.', 404);
            }

            if ($user->favoriteProducts()->detach($target->id) === 0) {
                return $this->error('favorite_not_found', 'Produk belum ada di favorit Anda.', 404);
            }

            return response()->noContent();
        }, 3);

        $this->logResult($request, 'remove_favorite', $product, $response);

        return $response;
    }

    private function error(string $code, string $message, int $status): JsonResponse
    {
        return response()->json(['status' => 'error', 'code' => $code, 'message' => $message], $status);
    }

    private function logResult(Request $request, string $action, string $product, JsonResponse|Response $response): void
    {
        $success = $response->getStatusCode() < 400;
        // Log only the committed result, not intermediate deadlock-retry attempts.
        Log::log($success ? 'info' : 'warning', 'favorite_mutation', [
            'event' => 'favorite_mutation',
            'actor' => $request->user()->getAuthIdentifier(),
            'action' => $action,
            'reason' => $success
                ? ($action === 'remove_favorite' ? 'favorite_removed' : 'favorite_saved')
                : $response->getData(true)['code'],
            'product_id' => $product,
            'http_status' => $response->getStatusCode(),
        ]);
    }
}
