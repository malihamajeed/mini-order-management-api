<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Driver-agnostic cache invalidation for the product catalog.
 *
 * Cache::tags() would be the usual way to invalidate a whole family of
 * cache keys at once, but tags are only supported by the redis and
 * memcached drivers — they throw a BadMethodCallException on the
 * `database`/`file`/`array` drivers, and this app's local cache store is
 * `database` (see .env's CACHE_STORE). To stay portable across whichever
 * store is configured (including redis under the Docker Compose setup),
 * every product cache key embeds a single "version" integer. Bumping that
 * version after any write (store/update/destroy) makes every previously
 * cached key for that version unreachable — nothing needs to be deleted by
 * pattern or tag, the stale entries simply age out on their own TTL.
 *
 * Tradeoff: this is coarse-grained. Updating product #3 also invalidates
 * the already-cached `show` response for product #7, even though nothing
 * about #7 changed. For a catalog this size, and given the short (60s) TTL
 * already bounds staleness, that coarseness is an acceptable price for a
 * strategy that works identically on every cache driver Laravel supports.
 */
class ProductCache
{
    private const VERSION_KEY = 'products:version';

    public const TTL = 60;

    /**
     * The current cache version, initializing it to 1 if it doesn't exist yet.
     */
    public static function version(): int
    {
        $version = Cache::get(self::VERSION_KEY);

        if ($version !== null) {
            return (int) $version;
        }

        // Cache::add only sets the value if the key is still missing, so a
        // concurrent request initializing it at the same time can't clobber
        // a version another request already bumped.
        Cache::add(self::VERSION_KEY, 1);

        return (int) Cache::get(self::VERSION_KEY);
    }

    /**
     * Invalidate every cached product response by advancing the version
     * counter. Initializes it first if it doesn't exist yet, since
     * Cache::increment() returns false (rather than creating the key) on
     * the database/file drivers when the key is missing.
     */
    public static function bumpVersion(): void
    {
        self::version();

        if (Cache::increment(self::VERSION_KEY) === false) {
            Cache::add(self::VERSION_KEY, 2);
        }
    }

    /**
     * Cache key for a product index listing, scoped to the current version
     * and a hash of the (already-normalized) query parameters that produced
     * it, so different filter/sort/page combinations don't collide.
     */
    public static function indexKey(array $normalizedParams): string
    {
        return sprintf('products:index:v%d:%s', self::version(), md5(json_encode($normalizedParams)));
    }

    /**
     * Cache key for a single product's show response.
     */
    public static function showKey(int $productId): string
    {
        return sprintf('products:show:v%d:%d', self::version(), $productId);
    }

    /**
     * Thin wrapper around Cache::remember using this class's shared TTL, so
     * callers don't need to import the Cache facade themselves.
     */
    public static function remember(string $key, Closure $callback): mixed
    {
        return Cache::remember($key, self::TTL, $callback);
    }
}
