<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexProductRequest;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Support\ProductCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Products are browsed like a public storefront catalog (index/show require no
 * auth), while mutating the catalog (create/update/delete) requires a Sanctum
 * token. See routes/api.php for the auth:sanctum grouping.
 *
 * index/show responses are cached (see App\Support\ProductCache for the
 * version-counter invalidation strategy); store/update/destroy bump the
 * shared version to invalidate all of it at once.
 */
class ProductController extends Controller
{
    /**
     * Display a paginated listing of products, optionally filtered/sorted
     * via query params: search, min_price, max_price, in_stock, sort_by,
     * sort_dir, per_page (see IndexProductRequest for validation rules).
     */
    public function index(IndexProductRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $perPage = $filters['per_page'] ?? 15;
        $inStockOnly = $request->filled('in_stock') && $request->boolean('in_stock');
        $page = $request->integer('page', 1);

        // Every parameter that affects the query result must be part of the
        // cache key, including `page` (paginate() reads it from the request
        // internally, but the cache key doesn't know that unless we put it
        // here too) and the resolved in_stock boolean (rather than its raw
        // string form, so `in_stock=true` and `in_stock=1` share a cache entry).
        $normalized = [
            'search' => $filters['search'] ?? null,
            'min_price' => $filters['min_price'] ?? null,
            'max_price' => $filters['max_price'] ?? null,
            'in_stock' => $inStockOnly,
            'sort_by' => $filters['sort_by'] ?? null,
            'sort_dir' => $filters['sort_dir'] ?? null,
            'per_page' => $perPage,
            'page' => $page,
        ];
        ksort($normalized);

        $products = ProductCache::remember(
            ProductCache::indexKey($normalized),
            function () use ($filters, $perPage, $inStockOnly) {
                $query = Product::query();

                if (! empty($filters['search'])) {
                    $search = $filters['search'];
                    $query->where(function ($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('description', 'like', "%{$search}%");
                    });
                }

                if (isset($filters['min_price'])) {
                    $query->where('price', '>=', $filters['min_price']);
                }

                if (isset($filters['max_price'])) {
                    $query->where('price', '<=', $filters['max_price']);
                }

                if ($inStockOnly) {
                    $query->where('stock', '>', 0);
                }

                // sort_by/sort_dir are already whitelisted by
                // IndexProductRequest's Rule::in, so it's safe to pass them
                // straight through to orderBy() as column/direction.
                if (! empty($filters['sort_by'])) {
                    $query->orderBy($filters['sort_by'], $filters['sort_dir'] ?? 'asc');
                } else {
                    $query->orderBy('id');
                }

                return $query->paginate($perPage);
            }
        );

        return ProductResource::collection($products)->response();
    }

    /**
     * Store a newly created product.
     */
    public function store(StoreProductRequest $request): JsonResponse
    {
        $product = Product::create($request->validated());

        ProductCache::bumpVersion();

        return (new ProductResource($product))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified product. Looked up manually (rather than via
     * implicit route model binding) so the id is known before touching the
     * cache: binding would run its own query before this method ever runs,
     * defeating the point of caching. Product::findOrFail still throws
     * ModelNotFoundException the same way binding would, which the
     * centralized handler in bootstrap/app.php converts to a 404 — and a
     * miss is never cached, since the exception propagates out of the
     * closure before ProductCache::remember() would store anything.
     */
    public function show(Request $request, int $product): ProductResource
    {
        $result = ProductCache::remember(
            ProductCache::showKey($product),
            fn () => Product::findOrFail($product)
        );

        return new ProductResource($result);
    }

    /**
     * Update the specified product.
     */
    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        $product->update($request->validated());

        ProductCache::bumpVersion();

        return new ProductResource($product);
    }

    /**
     * Soft-delete the specified product.
     */
    public function destroy(Product $product): JsonResponse
    {
        $product->delete();

        ProductCache::bumpVersion();

        return response()->json(null, 204);
    }
}
