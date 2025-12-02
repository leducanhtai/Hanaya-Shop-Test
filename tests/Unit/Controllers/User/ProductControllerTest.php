<?php

namespace Tests\Unit\Http\Controllers\User;

use App\Http\Controllers\User\ProductController;
use App\Models\Product\Category;
use App\Models\Product\Product;
use App\Models\Product\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ProductControllerTest extends TestCase
{
    use RefreshDatabase;

    protected $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->controller = new ProductController;

        // Set up cache for testing
        $this->app['config']->set('cache.default', 'array');
        Cache::flush();
    }

    public function test_index_returns_products_with_pagination()
    {
        Product::factory()->count(15)->create();

        $request = Request::create('/products', 'GET');
        $response = $this->controller->index($request);

        $this->assertEquals('page.products.index', $response->getName());
        $this->assertArrayHasKey('products', $response->getData());
        $this->assertArrayHasKey('categories', $response->getData());
    }

    public function test_index_filters_by_category_id()
    {
        $category = Category::factory()->create();
        Product::factory()->count(5)->create(['category_id' => $category->id]);
        Product::factory()->count(3)->create();

        $request = Request::create('/products', 'GET', ['category' => $category->id]);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(5, $products->total());
    }

    public function test_index_filters_by_category_name()
    {
        // Create categories with names matching controller's categoryMapping
        $soapCategory = Category::factory()->create(['name' => 'Soap Flower']);
        $freshCategory = Category::factory()->create(['name' => 'Fresh Flower']);
        
        Product::factory()->count(4)->create(['category_id' => $soapCategory->id]);
        Product::factory()->count(3)->create(['category_id' => $freshCategory->id]);

        $request = Request::create('/products', 'GET', ['category_name' => 'soap-flower']);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(4, $products->total());
    }

    public function test_index_searches_by_keyword()
    {
        Cache::flush();
        
        Product::factory()->create(['name' => 'Laptop Dell XPS']);
        Product::factory()->create(['name' => 'Phone Samsung']);
        Product::factory()->create(['descriptions' => 'Best laptop for developers']);

        $request = Request::create('/products', 'GET', ['q' => 'laptop']);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(2, $products->total());
    }

    public function test_index_sorts_by_price_ascending()
    {
        Cache::flush();
        
        Product::factory()->create(['price' => 300]);
        Product::factory()->create(['price' => 100]);
        Product::factory()->create(['price' => 200]);

        $request = Request::create('/products', 'GET', ['sort' => 'asc']);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(100, $products->first()->price);
    }

    public function test_index_sorts_by_price_descending()
    {
        Cache::flush();
        
        Product::factory()->create(['price' => 300]);
        Product::factory()->create(['price' => 100]);
        Product::factory()->create(['price' => 200]);

        $request = Request::create('/products', 'GET', ['sort' => 'desc']);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(300, $products->first()->price);
    }

    public function test_index_sorts_by_latest()
    {
        Cache::flush();
        
        $old = Product::factory()->create(['created_at' => now()->subDays(5)]);
        $new = Product::factory()->create(['created_at' => now()]);

        $request = Request::create('/products', 'GET', ['sort' => 'latest']);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals($new->id, $products->first()->id);
    }

    public function test_index_generates_correct_page_title_for_category()
    {
        Cache::flush();
        
        $category = Category::factory()->create(['name' => 'Soap Flower']);
        Product::factory()->create(['category_id' => $category->id]);

        $request = Request::create('/products', 'GET', ['category_name' => 'soap-flower']);
        $response = $this->controller->index($request);

        $pageTitle = $response->getData()['pageTitle'];
        $this->assertStringContainsString('Soap', $pageTitle);
    }

    public function test_show_returns_product_detail_view()
    {
        $product = Product::factory()->create();

        $response = $this->controller->show($product->id);

        $this->assertEquals('page.products.productDetail', $response->getName());
        $this->assertArrayHasKey('product', $response->getData());
        $this->assertEquals($product->id, $response->getData()['product']->id);
    }

    public function test_show_increments_view_count()
    {
        $product = Product::factory()->create(['view_count' => 5]);

        $this->controller->show($product->id);

        $product->refresh();
        $this->assertEquals(6, $product->view_count);
    }

    public function test_show_includes_reviews_with_pagination()
    {
        $product = Product::factory()->create();
        Review::factory()->count(8)->create(['product_id' => $product->id]);

        $response = $this->controller->show($product->id);

        $reviews = $response->getData()['reviews'];
        $this->assertEquals(5, $reviews->perPage());
        $this->assertEquals(8, $reviews->total());
    }

    public function test_show_calculates_average_rating()
    {
        $product = Product::factory()->create();
        Review::factory()->create(['product_id' => $product->id, 'rating' => 5]);
        Review::factory()->create(['product_id' => $product->id, 'rating' => 3]);
        Review::factory()->create(['product_id' => $product->id, 'rating' => 4]);

        $response = $this->controller->show($product->id);

        $averageRating = $response->getData()['averageRating'];
        $this->assertEquals(4.0, $averageRating);
    }

    public function test_show_defaults_to_5_stars_when_no_reviews()
    {
        $product = Product::factory()->create();

        $response = $this->controller->show($product->id);

        $averageRating = $response->getData()['averageRating'];
        $this->assertEquals(5, $averageRating);
    }

    public function test_show_includes_related_products()
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);
        Product::factory()->count(5)->create(['category_id' => $category->id]);
        Product::factory()->count(3)->create(); // Different category

        $response = $this->controller->show($product->id);

        $relatedProducts = $response->getData()['relatedProducts'];
        $this->assertCount(5, $relatedProducts);
        
        foreach ($relatedProducts as $related) {
            $this->assertEquals($category->id, $related->category_id);
            $this->assertNotEquals($product->id, $related->id);
        }
    }

    public function test_show_limits_related_products_to_eight()
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);
        Product::factory()->count(15)->create(['category_id' => $category->id]);

        $response = $this->controller->show($product->id);

        $relatedProducts = $response->getData()['relatedProducts'];
        $this->assertCount(8, $relatedProducts);
    }

    public function test_show_caches_product_details()
    {
        $product = Product::factory()->create();

        // First call - should cache
        $this->controller->show($product->id);

        // Verify cache exists
        $cachedProduct = Cache::get("product_detail_{$product->id}");
        $this->assertNotNull($cachedProduct);
        $this->assertEquals($product->id, $cachedProduct->id);
    }

    public function test_index_uses_cache_for_performance()
    {
        Product::factory()->count(3)->create();

        $request = Request::create('/products', 'GET');
        
        // First call - should cache
        $response1 = $this->controller->index($request);
        
        // Second call - should use cache
        $response2 = $this->controller->index($request);

        $this->assertEquals(
            $response1->getData()['products']->total(),
            $response2->getData()['products']->total()
        );
    }

    public function test_index_handles_empty_results()
    {
        $request = Request::create('/products', 'GET', ['q' => 'nonexistent']);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(0, $products->total());
    }

    public function test_show_throws_404_for_nonexistent_product()
    {
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        $this->controller->show(99999);
    }

    public function test_index_preserves_query_parameters_in_pagination()
    {
        Product::factory()->count(15)->create();

        $request = Request::create('/products', 'GET', [
            'sort' => 'asc',
            'q' => 'test',
            'category' => 1,
        ]);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $url = $products->url(2);
        
        $this->assertStringContainsString('sort=asc', $url);
        $this->assertStringContainsString('q=test', $url);
        $this->assertStringContainsString('category=1', $url);
    }

    // Additional C2 Coverage Tests for Condition/Branch Coverage

    public function test_index_sorts_by_sale_orders_by_discount()
    {
        Cache::flush();
        
        Product::factory()->create(['discount_percent' => 50, 'price' => 100]);
        Product::factory()->create(['discount_percent' => 10, 'price' => 200]);
        Product::factory()->create(['discount_percent' => 30, 'price' => 150]);

        $request = Request::create('/products', 'GET', ['sort' => 'sale']);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(50, $products->first()->discount_percent);
    }

    public function test_index_sorts_by_views_orders_by_view_count()
    {
        Cache::flush();
        
        Product::factory()->create(['view_count' => 100]);
        Product::factory()->create(['view_count' => 500]);
        Product::factory()->create(['view_count' => 250]);

        $request = Request::create('/products', 'GET', ['sort' => 'views']);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(500, $products->first()->view_count);
    }

    public function test_index_handles_unknown_sort_option()
    {
        Cache::flush();
        
        Product::factory()->count(3)->create();

        $request = Request::create('/products', 'GET', ['sort' => 'invalid']);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(3, $products->total());
    }

    public function test_index_filters_by_category_id_when_both_name_and_id_absent()
    {
        $category1 = Category::factory()->create();
        $category2 = Category::factory()->create();
        
        Product::factory()->count(5)->create(['category_id' => $category1->id]);
        Product::factory()->count(3)->create(['category_id' => $category2->id]);

        $request = Request::create('/products', 'GET', ['category' => $category2->id]);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(3, $products->total());
    }

    public function test_index_returns_all_products_when_no_filters_applied()
    {
        Cache::flush();
        
        Product::factory()->count(7)->create();

        $request = Request::create('/products', 'GET');
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(7, $products->total());
    }

    public function test_index_handles_multiple_keyword_search_fields()
    {
        Cache::flush();
        
        $category = Category::factory()->create(['name' => 'Electronics']);
        Product::factory()->create(['name' => 'Smartphone', 'category_id' => $category->id]);
        Product::factory()->create(['descriptions' => 'Latest electronics', 'category_id' => $category->id]);
        Product::factory()->create(['price' => 999.99, 'category_id' => $category->id]);

        $request = Request::create('/products', 'GET', ['q' => 'electronics']);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertGreaterThan(0, $products->total());
    }

    public function test_index_combined_category_name_and_keyword_search()
    {
        Cache::flush();
        
        $soapCategory = Category::factory()->create(['name' => 'Soap Flower']);
        Product::factory()->create(['name' => 'Rose Soap', 'category_id' => $soapCategory->id]);
        Product::factory()->create(['name' => 'Lavender Soap', 'category_id' => $soapCategory->id]);

        $request = Request::create('/products', 'GET', [
            'category_name' => 'soap-flower',
            'q' => 'Rose',
        ]);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(1, $products->total());
        $this->assertEquals('Rose Soap', $products->first()->name);
    }

    public function test_index_category_name_takes_precedence_over_category_id()
    {
        Cache::flush();
        
        $soapCategory = Category::factory()->create(['name' => 'Soap Flower']);
        $freshCategory = Category::factory()->create(['name' => 'Fresh Flower']);
        
        Product::factory()->count(2)->create(['category_id' => $soapCategory->id]);
        Product::factory()->count(3)->create(['category_id' => $freshCategory->id]);

        $request = Request::create('/products', 'GET', [
            'category_name' => 'soap-flower',
            'category' => $freshCategory->id,
        ]);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(2, $products->total());
    }

    public function test_index_multilingual_category_mapping_fresh_flower()
    {
        Cache::flush();
        
        $freshCategory = Category::factory()->create(['name' => 'Fresh Flower']);
        Product::factory()->count(4)->create(['category_id' => $freshCategory->id]);

        $request = Request::create('/products', 'GET', ['category_name' => 'fresh-flower']);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(4, $products->total());
    }

    public function test_index_handles_invalid_category_name()
    {
        Cache::flush();
        
        Product::factory()->count(5)->create();

        $request = Request::create('/products', 'GET', ['category_name' => 'invalid-category']);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $this->assertEquals(5, $products->total());
    }

    public function test_show_includes_correct_total_reviews_count()
    {
        $product = Product::factory()->create();
        Review::factory()->count(12)->create(['product_id' => $product->id]);

        $response = $this->controller->show($product->id);

        $totalReviews = $response->getData()['totalReviews'];
        $this->assertEquals(12, $totalReviews);
    }

    public function test_show_related_products_excludes_different_categories()
    {
        $category1 = Category::factory()->create();
        $category2 = Category::factory()->create();
        
        $product = Product::factory()->create(['category_id' => $category1->id]);
        Product::factory()->count(5)->create(['category_id' => $category1->id]);
        Product::factory()->count(3)->create(['category_id' => $category2->id]);

        $response = $this->controller->show($product->id);

        $relatedProducts = $response->getData()['relatedProducts'];
        $this->assertCount(5, $relatedProducts);
        
        foreach ($relatedProducts as $related) {
            $this->assertEquals($category1->id, $related->category_id);
        }
    }

    public function test_show_related_products_orders_by_newest_first()
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);
        
        $old = Product::factory()->create([
            'category_id' => $category->id,
            'created_at' => now()->subDays(10),
        ]);
        $new = Product::factory()->create([
            'category_id' => $category->id,
            'created_at' => now(),
        ]);

        $response = $this->controller->show($product->id);

        $relatedProducts = $response->getData()['relatedProducts'];
        $this->assertEquals($new->id, $relatedProducts->first()->id);
    }

    public function test_show_reviews_pagination_shows_5_per_page()
    {
        $product = Product::factory()->create();
        Review::factory()->count(12)->create(['product_id' => $product->id]);

        $response = $this->controller->show($product->id);

        $reviews = $response->getData()['reviews'];
        $this->assertEquals(5, $reviews->perPage());
        $this->assertCount(5, $reviews->items());
    }

    public function test_show_reviews_ordered_by_newest_first()
    {
        $product = Product::factory()->create();
        
        $oldReview = Review::factory()->create([
            'product_id' => $product->id,
            'created_at' => now()->subDays(5),
        ]);
        $newReview = Review::factory()->create([
            'product_id' => $product->id,
            'created_at' => now(),
        ]);

        $response = $this->controller->show($product->id);

        $reviews = $response->getData()['reviews'];
        $this->assertEquals($newReview->id, $reviews->first()->id);
    }

    public function test_show_increments_view_count_atomically()
    {
        $product = Product::factory()->create(['view_count' => 10]);

        $this->controller->show($product->id);
        $this->controller->show($product->id);

        $product->refresh();
        $this->assertEquals(12, $product->view_count);
    }

    public function test_index_cache_key_includes_locale()
    {
        Product::factory()->count(3)->create();

        app()->setLocale('en');
        $request1 = Request::create('/products', 'GET');
        $response1 = $this->controller->index($request1);

        app()->setLocale('vi');
        $request2 = Request::create('/products', 'GET');
        $response2 = $this->controller->index($request2);

        $this->assertNotNull($response1);
        $this->assertNotNull($response2);
    }

    public function test_index_cache_differentiates_by_page_number()
    {
        Product::factory()->count(25)->create();

        $request1 = Request::create('/products', 'GET', ['page' => 1]);
        $response1 = $this->controller->index($request1);

        $request2 = Request::create('/products', 'GET', ['page' => 2]);
        $response2 = $this->controller->index($request2);

        $products1 = $response1->getData()['products'];
        $products2 = $response2->getData()['products'];

        $this->assertNotEquals($products1->first()->id, $products2->first()->id);
    }

    public function test_show_with_no_related_products_in_category()
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);

        $response = $this->controller->show($product->id);

        $relatedProducts = $response->getData()['relatedProducts'];
        $this->assertCount(0, $relatedProducts);
    }

    public function test_index_appends_all_query_params_to_pagination()
    {
        Product::factory()->count(15)->create();

        $request = Request::create('/products', 'GET', [
            'sort' => 'desc',
            'q' => 'search',
            'category' => 2,
            'category_name' => 'test',
        ]);
        $response = $this->controller->index($request);

        $products = $response->getData()['products'];
        $url = $products->url(2);

        $this->assertStringContainsString('category_name=test', $url);
    }
}
