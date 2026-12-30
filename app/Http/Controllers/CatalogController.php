<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    /**
     * يعيد اسم كل تصنيف وعدد منتجاته دون تحميل المقاسات والألوان
     */
    public function categories(): Collection
    {
        return Product::without('variants')
            ->select('category as name')
            ->selectRaw('count(*) as count')
            ->groupBy('category')
            ->get();
    }

    /**
     * يجلب إعلانات الصفحة الرئيسية بترتيب أرقامها
     */
    public function banners(): Collection
    {
        return DB::table('banners')->orderBy('id')->get();
    }

    /**
     * يصفّي المنتجات حسب البحث والتصنيف والسعر والمقاس واللون والتقييم
     * يعيد قائمة مباشرة أو صفحة مع عدد النتائج والصفحات عند طلب التقسيم
     */
    public function products(Request $request, ?string $category = null): Collection|array
    {
        $request->validate([
            'q' => 'nullable|string|max:200',
            'sort' => 'nullable|in:popular,newest,price_asc,price_desc',
            'page' => 'integer|min:1',
            'per_page' => 'integer|min:1|max:100',
            'min' => 'numeric|min:0',
            'max' => 'numeric|min:0',
            'rating' => 'numeric|between:0,5',
            'size' => 'string|max:32',
            'color' => 'string|max:64',
            'category' => 'string|max:100',
        ]);

        $productsQuery = Product::query();

        $selectedCategory = $category ?? $request->category;
        if ($selectedCategory) {
            $productsQuery->where('category', $selectedCategory);
        }

        if ($request->filled('q')) {
            $searchWords = preg_split('/\s+/', trim($request->q));
            foreach ($searchWords as $word) {
                $productsQuery->where(function ($filterQuery) use ($word) {
                    $filterQuery->orWhereHas('variants', fn ($variantsQuery) => $variantsQuery
                        ->where('color', 'like', '%'.$word.'%')
                    );
                    foreach (['name', 'category', 'description', 'color'] as $field) {
                        $filterQuery->orWhere($field, 'like', '%'.$word.'%');
                    }
                });
            }
        }

        if ($request->filled('size') || $request->filled('color')) {
            $productsQuery->whereHas('variants', function ($filterQuery) use ($request) {
                foreach (['color', 'size'] as $field) {
                    if ($request->filled($field)) {
                        $filterQuery->where($field, $request->input($field));
                    }
                }
            });
        }

        if ($request->has('min')) {
            $productsQuery->where('price', '>=', $request->min);
        }
        if ($request->has('max')) {
            $productsQuery->where('price', '<=', $request->max);
        }
        if ($request->has('rating')) {
            $productsQuery->where('rating', '>=', $request->rating);
        }

        match ($request->sort) {
            'newest' => $productsQuery->latest(),
            'price_asc' => $productsQuery->orderBy('price'),
            'price_desc' => $productsQuery->orderByDesc('price'),
            'popular' => $productsQuery->orderByDesc('rating'),
            default => null,
        };

        if (! $request->hasAny(['page', 'per_page'])) {
            return $productsQuery->get();
        }

        $page = $productsQuery->orderBy('id')
            ->paginate($request->integer('per_page', 12));

        return [
            'data' => $page->items(),
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
        ];
    }

    /**
     * يعرض أحدث المراجعات بالاسم الأول ويميّز مراجعات المستخدم الحالي
     */
    public function reviews(Request $request, Product $product): Collection
    {
        $currentUserId = $request->user('sanctum')?->id;

        return DB::table('reviews')
            ->join('users', 'users.id', '=', 'reviews.user_id')
            ->where('product_id', $product->id)
            ->latest('reviews.id')
            ->get(['reviews.id', 'user_id', 'name', 'stars', 'body'])
            ->map(function ($review) use ($currentUserId) {
                $review->mine = $review->user_id === $currentUserId;
                unset($review->user_id);
                $review->name = explode(' ', $review->name)[0];

                return $review;
            });
    }

    /**
     * يسمح لكل مستخدم بتقييم المنتج مرة واحدة مع إمكانية تعديل تقييمه
     */
    public function post(Request $request, Product $product): JsonResponse
    {
        $userId = $request->user()->id;
        $validated = $request->validate([
            'body' => 'required|string|max:1500',
            'stars' => 'required|integer|between:1,5',
        ]);
        $insertedCount = DB::table('reviews')->insertOrIgnore($validated + [
            'user_id' => $userId,
            'product_id' => $product->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        abort_unless($insertedCount, 409, 'Edit your existing review instead.');

        return response()->json(['created' => true], 201);
    }

    /**
     * يتأكد من ملكية المراجعة ثم يعدّلها أو يحذفها حسب الطلب
     */
    public function review(Request $request, int $reviewId): Response
    {
        $reviewQuery = DB::table('reviews')->where(['user_id' => $request->user()->id, 'id' => $reviewId]);
        $reviewQuery->firstOrFail();
        if ($request->isMethod('delete')) {
            $reviewQuery->delete();
        } else {
            $reviewQuery->update($request->validate([
                'body' => 'required|string|max:1500',
                'stars' => 'required|integer|between:1,5',
            ]) + ['updated_at' => now()]);
        }

        return response()->noContent();
    }
}
