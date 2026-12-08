<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    /**
     * Menampilkan seluruh daftar produk toko.
     * Mendukung pencarian (search) dan filter kategori.
     */
    public function index(Request $request)
    {
        $query = Product::query();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }

        $products = $query->latest()->get();

        return response()->json([
            'status' => 'success',
            'data' => $products,
        ], 200);
    }

    /**
     * Menyimpan data produk baru ke basis data.
     * Mengembalikan status HTTP 201 Created jika sukses,
     * atau 422 Unprocessable Content bila validasi gagal.
     */
    public function store(Request $request)
    {
        $validated = $this->validateProduct($request, [
            'name' => 'required|string|max:255',
            'sku' => 'required|string|max:50|unique:products,sku',
            'category' => 'required|string|max:100',
            'price' => 'required|numeric|min:0',
            'stock' => 'required|integer|min:0',
            'status' => 'required|in:available,low_stock,out_of_stock,discontinued',
            'description' => 'nullable|string',
        ], 'create_product');

        $product = Product::create($validated);

        Log::info('product_created', [
            'event' => 'product_created',
            'actor' => $request->user()?->getAuthIdentifier() ?? 'anonymous',
            'action' => 'create_product',
            'reason' => 'product_saved',
            'product_id' => $product->id,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Produk berhasil ditambahkan.',
            'data' => $product,
        ], 201);
    }

    /**
     * Menampilkan satu data produk spesifik berdasarkan ID.
     */
    public function show($id)
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json([
                'status' => 'error',
                'message' => 'Produk tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => $product,
        ], 200);
    }

    /**
     * Memperbarui data produk yang tersimpan.
     */
    public function update(Request $request, $id)
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json([
                'status' => 'error',
                'message' => 'Produk tidak ditemukan.',
            ], 404);
        }

        $validated = $this->validateProduct($request, [
            'name' => 'sometimes|required|string|max:255',
            'sku' => 'sometimes|required|string|max:50|unique:products,sku,' . $id,
            'category' => 'sometimes|required|string|max:100',
            'price' => 'sometimes|required|numeric|min:0',
            'stock' => 'sometimes|required|integer|min:0',
            'status' => 'sometimes|required|in:available,low_stock,out_of_stock,discontinued',
            'description' => 'nullable|string',
        ], 'update_product');

        $product->update($validated);

        Log::info('product_updated', [
            'event' => 'product_updated',
            'actor' => $request->user()?->getAuthIdentifier() ?? 'anonymous',
            'action' => 'update_product',
            'reason' => 'product_saved',
            'product_id' => $product->id,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Produk berhasil diperbarui.',
            'data' => $product,
        ], 200);
    }

    private function validateProduct(Request $request, array $rules, string $action): array
    {
        try {
            return $request->validate($rules);
        } catch (ValidationException $exception) {
            // Only field/rule names are recorded; never input values or error messages.
            $failedRules = [];
            foreach ($exception->validator->failed() as $field => $failures) {
                $failedRules[$field] = array_keys($failures);
            }

            Log::warning('product_validation_failed', [
                'event' => 'product_validation_failed',
                'actor' => $request->user()?->getAuthIdentifier() ?? 'anonymous',
                'action' => $action,
                'reason' => 'validation_failed',
                'failed_rules' => $failedRules,
            ]);

            throw $exception;
        }
    }

    /**
     * Menghapus satu data produk dari basis data.
     */
    public function destroy($id)
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json([
                'status' => 'error',
                'message' => 'Produk tidak ditemukan.',
            ], 404);
        }

        $product->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Produk berhasil dihapus.',
        ], 200);
    }
}
