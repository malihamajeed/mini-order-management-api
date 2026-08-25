<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Products are browsed like a public storefront catalog (index/show require no
 * auth), while mutating the catalog (create/update/delete) requires a Sanctum
 * token. See routes/api.php for the auth:sanctum grouping.
 */
class ProductController extends Controller
{
    /**
     * Display a paginated listing of products.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->integer('per_page', 15);
        $perPage = $perPage > 0 ? $perPage : 15;

        $products = Product::query()
            ->orderBy('id')
            ->paginate($perPage);

        return ProductResource::collection($products)->response();
    }

    /**
     * Store a newly created product.
     */
    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = Product::create($request->validated());

        return (new ProductResource($product))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified product. Route model binding 404s automatically
     * when the id doesn't exist (or has been soft-deleted).
     */
    public function show(Product $product): ProductResource
    {
        return new ProductResource($product);
    }

    /**
     * Update the specified product.
     */
    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        $product->update($request->validated());

        return new ProductResource($product);
    }

    /**
     * Soft-delete the specified product.
     */
    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        return response()->json(null, 204);
    }
}
