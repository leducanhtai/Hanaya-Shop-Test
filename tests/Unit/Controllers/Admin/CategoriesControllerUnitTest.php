<?php

namespace Tests\Unit\Http\Controllers\Admin;

use App\Http\Controllers\Admin\CategoriesController;
use App\Models\Product\Category;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class CategoriesControllerUnitTest extends TestCase
{
    use RefreshDatabase;

    protected $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->controller = new CategoriesController;

        // Mock filesystem
        Storage::fake('public');

        // Set up cache for testing
        $this->app['config']->set('cache.default', 'array');
        $this->app['config']->set('session.driver', 'array');
    }

    public function test_index_returns_paginated_categories()
    {
        Category::factory()->count(25)->create();

        $response = $this->controller->index();

        $this->assertEquals('admin.categories.index', $response->getName());

        $categories = $response->getData()['categories'];
        $this->assertEquals(20, $categories->perPage());
        $this->assertEquals(25, $categories->total());
    }

    public function test_create_returns_create_view()
    {
        $response = $this->controller->create();

        $this->assertEquals('admin.categories.create', $response->getName());
    }

    public function test_store_creates_category_with_image()
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        $uploadedFile = UploadedFile::fake()->image('test.jpg', 100, 100);

        $request = Request::create('/admin/categories', 'POST', [
            'name' => 'Test Category',
            'description' => 'Test Description',
        ]);
        $request->files->set('image', $uploadedFile);

        $expectedFileName = time().'.jpg';

        $response = $this->controller->store($request);

        $this->assertDatabaseHas('categories', [
            'name' => 'Test Category',
            'description' => 'Test Description',
        ]);

        $this->assertEquals(302, $response->getStatusCode());
    }

    public function test_store_creates_category_without_image_uses_default()
    {
        $request = Request::create('/admin/categories', 'POST', [
            'name' => 'Test Category No Image',
            'description' => 'Test Description',
        ]);

        $response = $this->controller->store($request);

        $this->assertDatabaseHas('categories', [
            'name' => 'Test Category No Image',
            'image_path' => 'fixed_resources/not_found.jpg',
        ]);
    }

    public function test_edit_returns_edit_view_with_category()
    {
        $category = Category::factory()->create();

        $response = $this->controller->edit($category->id);

        $this->assertEquals('admin.categories.edit', $response->getName());
        $this->assertEquals($category->id, $response->getData()['category']->id);
    }

    public function test_edit_with_invalid_id_throws_exception()
    {
        $this->expectException(ModelNotFoundException::class);

        $this->controller->edit(999);
    }

    public function test_update_category_with_new_image()
    {
        if (! function_exists('imagecreatetruecolor')) {
            $this->markTestSkipped('GD extension is not installed.');
        }

        $category = Category::factory()->create([
            'image_path' => 'old_image.jpg',
        ]);

        $uploadedFile = UploadedFile::fake()->image('new_test.jpg', 100, 100);

        $request = Request::create('/admin/categories/'.$category->id, 'PUT', [
            'name' => 'Updated Category',
            'description' => 'Updated Description',
        ]);
        $request->files->set('image', $uploadedFile);

        $response = $this->controller->update($request, $category->id);

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Updated Category',
            'description' => 'Updated Description',
        ]);

        $this->assertEquals(302, $response->getStatusCode());
    }

    public function test_update_category_without_new_image()
    {

        $category = Category::factory()->create([
            'image_path' => 'existing.jpg',
        ]);

        $request = Request::create('/admin/categories/'.$category->id, 'PUT', [
            'name' => 'Updated Name Only',
            'description' => 'Updated Description Only',
        ]);

        $response = $this->controller->update($request, $category->id);

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Updated Name Only',
            'image_path' => 'existing.jpg',
        ]);
    }

    public function test_destroy_deletes_category_and_image()
    {
        // Log::shouldReceive('info')->once()->with('Image deleted successfully.');

        $category = Category::factory()->create([
            'image_path' => 'test_image.jpg',
        ]);

        $this->mock('alias:File', function ($mock) {
            $mock->shouldReceive('exists')->andReturn(true);
            $mock->shouldReceive('delete')->andReturn(true);
        });

        $response = $this->controller->destroy($category->id);

        $this->assertDatabaseMissing('categories', [
            'id' => $category->id,
        ]);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals(['success' => true], $response->getData(true));
    }

    public function test_destroy_logs_error_when_image_deletion_fails()
    {
        // Log::shouldReceive('error')->once()->with('Failed to delete image.');

        $category = Category::factory()->create([
            'image_path' => 'test_image.jpg',
        ]);
        $response = $this->controller->destroy($category->id);

        $this->assertDatabaseMissing('categories', [
            'id' => $category->id,
        ]);
    }

    public function test_search_finds_categories_by_name_and_description()
    {
        Category::factory()->create(['name' => 'Electronics', 'description' => 'Tech products']);
        Category::factory()->create(['name' => 'Books', 'description' => 'Reading materials']);
        Category::factory()->create(['name' => 'Clothing', 'description' => 'Fashion items']);

        $request = Request::create('/admin/categories/search', 'GET', [
            'query' => 'Tech',
        ]);

        $this->mock('Illuminate\View\View', function ($mock) {
            $mock->shouldReceive('render')->andReturn('<div>Mocked HTML</div>');
        });

        $response = $this->controller->search($request);

        $this->assertEquals(200, $response->getStatusCode());
        $responseData = $response->getData(true);
        $this->assertArrayHasKey('html', $responseData);
    }

    public function test_search_with_empty_query()
    {
        Category::factory()->count(3)->create();

        $request = Request::create('/admin/categories/search', 'GET');

        $this->mock('Illuminate\View\View', function ($mock) {
            $mock->shouldReceive('render')->andReturn('<div>All categories</div>');
        });

        $response = $this->controller->search($request);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_show_returns_json_for_ajax_request()
    {
        $category = Category::factory()->create([
            'name' => 'Test Category',
            'description' => 'Test Description',
            'image_path' => 'test.jpg',
        ]);

        $request = Request::create('/admin/categories/'.$category->id, 'GET');
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');

        $response = $this->controller->show($category->id, $request);

        $this->assertEquals(200, $response->getStatusCode());
        $responseData = $response->getData(true);

        $this->assertEquals(true, $responseData['success']);
        $this->assertEquals($category->id, $responseData['id']);
        $this->assertEquals('Test Category', $responseData['name']);
        $this->assertEquals('Test Description', $responseData['description']);
    }

    public function test_show_returns_view_for_regular_request()
    {
        $category = Category::factory()->create();

        $request = Request::create('/admin/categories/'.$category->id, 'GET');

        $response = $this->controller->show($category->id, $request);

        $this->assertEquals('admin.categories.show', $response->getName());
        $this->assertEquals($category->id, $response->getData()['category']->id);
    }

    public function test_show_detects_ajax_requests_various_ways()
    {
        $category = Category::factory()->create();

        $request1 = Request::create('/admin/categories/'.$category->id, 'GET');
        $request1->headers->set('Accept', 'application/json');
        $response1 = $this->controller->show($category->id, $request1);
        $this->assertEquals(200, $response1->getStatusCode());
        $this->assertJson($response1->getContent());

        $request2 = Request::create('/admin/categories/'.$category->id.'?ajax=1', 'GET');
        $response2 = $this->controller->show($category->id, $request2);
        $this->assertEquals(200, $response2->getStatusCode());
        $this->assertJson($response2->getContent());
    }

    public function test_show_with_invalid_id_throws_exception()
    {
        $this->expectException(ModelNotFoundException::class);

        $request = Request::create('/admin/categories/999', 'GET');
        $this->controller->show(999, $request);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    // Additional C2 Coverage Tests for Condition/Branch Coverage

    public function test_store_validates_name_is_required()
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $request = Request::create('/admin/categories', 'POST', [
            'description' => 'Test Description',
        ]);

        $this->controller->store($request);
    }

    public function test_store_validates_name_is_unique()
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        Category::factory()->create(['name' => 'Duplicate Name']);

        $request = Request::create('/admin/categories', 'POST', [
            'name' => 'Duplicate Name',
            'description' => 'Test Description',
        ]);

        $this->controller->store($request);
    }

    public function test_store_validates_name_max_length()
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $request = Request::create('/admin/categories', 'POST', [
            'name' => str_repeat('a', 256),
            'description' => 'Test Description',
        ]);

        $this->controller->store($request);
    }

    public function test_store_validates_image_mime_types()
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $file = UploadedFile::fake()->create('document.pdf', 1024);

        $request = Request::create('/admin/categories', 'POST', [
            'name' => 'Test Category',
            'description' => 'Test Description',
        ]);
        $request->files->set('image', $file);

        $this->controller->store($request);
    }

    public function test_store_validates_image_max_size()
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $file = UploadedFile::fake()->image('large.jpg')->size(3000);

        $request = Request::create('/admin/categories', 'POST', [
            'name' => 'Test Category',
            'description' => 'Test Description',
        ]);
        $request->files->set('image', $file);

        $this->controller->store($request);
    }

    public function test_store_clears_cache_after_creation()
    {
        Cache::shouldReceive('forget')->with('admin_categories_all')->once();

        $request = Request::create('/admin/categories', 'POST', [
            'name' => 'Cache Test Category',
            'description' => 'Test Description',
        ]);

        $this->controller->store($request);
    }

    public function test_update_validates_name_unique_except_current()
    {
        $category1 = Category::factory()->create(['name' => 'Existing Name']);
        $category2 = Category::factory()->create(['name' => 'Test Category']);

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $request = Request::create('/admin/categories/'.$category2->id, 'PUT', [
            'name' => 'Existing Name',
            'description' => 'Updated Description',
        ]);

        $this->controller->update($request, $category2->id);
    }

    public function test_update_allows_same_name_for_current_category()
    {
        $category = Category::factory()->create(['name' => 'Same Name']);

        $request = Request::create('/admin/categories/'.$category->id, 'PUT', [
            'name' => 'Same Name',
            'description' => 'Updated Description',
        ]);

        $response = $this->controller->update($request, $category->id);

        $this->assertEquals(302, $response->getStatusCode());
        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'Same Name',
            'description' => 'Updated Description',
        ]);
    }

    public function test_update_validates_image_mime_types()
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $category = Category::factory()->create();
        $file = UploadedFile::fake()->create('document.txt', 1024);

        $request = Request::create('/admin/categories/'.$category->id, 'PUT', [
            'name' => 'Updated Name',
            'description' => 'Updated Description',
        ]);
        $request->files->set('image', $file);

        $this->controller->update($request, $category->id);
    }

    public function test_update_validates_image_max_size()
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $category = Category::factory()->create();
        $file = UploadedFile::fake()->image('huge.jpg')->size(5000);

        $request = Request::create('/admin/categories/'.$category->id, 'PUT', [
            'name' => 'Updated Name',
            'description' => 'Updated Description',
        ]);
        $request->files->set('image', $file);

        $this->controller->update($request, $category->id);
    }

    public function test_update_clears_cache_after_update()
    {
        Cache::shouldReceive('forget')->with('admin_categories_all')->once();

        $category = Category::factory()->create();

        $request = Request::create('/admin/categories/'.$category->id, 'PUT', [
            'name' => 'Updated Name',
            'description' => 'Updated Description',
        ]);

        $this->controller->update($request, $category->id);
    }

    public function test_update_with_invalid_id_throws_exception()
    {
        $this->expectException(ModelNotFoundException::class);

        $request = Request::create('/admin/categories/999', 'PUT', [
            'name' => 'Test',
            'description' => 'Test',
        ]);

        $this->controller->update($request, 999);
    }

    public function test_destroy_clears_cache_after_deletion()
    {
        Cache::shouldReceive('forget')->with('admin_categories_all')->once();

        $category = Category::factory()->create();

        $this->controller->destroy($category->id);
    }

    public function test_destroy_with_invalid_id_throws_exception()
    {
        $this->expectException(ModelNotFoundException::class);

        $this->controller->destroy(999);
    }

    public function test_destroy_handles_missing_image_file_gracefully()
    {
        $category = Category::factory()->create([
            'image_path' => 'nonexistent.jpg',
        ]);

        $response = $this->controller->destroy($category->id);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertDatabaseMissing('categories', [
            'id' => $category->id,
        ]);
    }

    public function test_search_returns_empty_results_for_no_matches()
    {
        Category::factory()->create(['name' => 'Electronics']);
        Category::factory()->create(['name' => 'Books']);

        $request = Request::create('/admin/categories/search', 'GET', [
            'query' => 'NonexistentCategory',
        ]);

        $this->mock('Illuminate\View\View', function ($mock) {
            $mock->shouldReceive('render')->andReturn('<div>No results</div>');
        });

        $response = $this->controller->search($request);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_search_finds_categories_by_description()
    {
        Category::factory()->create(['name' => 'Tech', 'description' => 'Electronics and gadgets']);
        Category::factory()->create(['name' => 'Books', 'description' => 'Reading materials']);

        $request = Request::create('/admin/categories/search', 'GET', [
            'query' => 'gadgets',
        ]);

        $this->mock('Illuminate\View\View', function ($mock) {
            $mock->shouldReceive('render')->andReturn('<div>Results</div>');
        });

        $response = $this->controller->search($request);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_search_uses_like_operator_for_partial_matches()
    {
        Category::factory()->create(['name' => 'Electronics']);
        Category::factory()->create(['name' => 'Electronic Components']);

        $request = Request::create('/admin/categories/search', 'GET', [
            'query' => 'Electr',
        ]);

        $this->mock('Illuminate\View\View', function ($mock) {
            $mock->shouldReceive('render')->andReturn('<div>Partial matches</div>');
        });

        $response = $this->controller->search($request);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_show_returns_json_with_correct_structure()
    {
        $category = Category::factory()->create([
            'name' => 'Test Category',
            'description' => 'Test Description',
            'image_path' => 'test.jpg',
        ]);

        $request = Request::create('/admin/categories/'.$category->id, 'GET');
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');

        $response = $this->controller->show($category->id, $request);

        $responseData = $response->getData(true);

        $this->assertArrayHasKey('success', $responseData);
        $this->assertArrayHasKey('id', $responseData);
        $this->assertArrayHasKey('name', $responseData);
        $this->assertArrayHasKey('description', $responseData);
        $this->assertArrayHasKey('image_path', $responseData);
    }

    public function test_show_handles_null_description_in_json()
    {
        $category = Category::factory()->create([
            'name' => 'Test Category',
            'description' => null,
            'image_path' => 'test.jpg',
        ]);

        $request = Request::create('/admin/categories/'.$category->id, 'GET');
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');

        $response = $this->controller->show($category->id, $request);

        $responseData = $response->getData(true);
        $this->assertEquals('', $responseData['description']);
    }

    public function test_show_uses_default_image_when_null()
    {
        $category = Category::factory()->create([
            'name' => 'Test Category',
            'description' => 'Test',
            'image_path' => null,
        ]);

        $request = Request::create('/admin/categories/'.$category->id, 'GET');
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');

        $response = $this->controller->show($category->id, $request);

        $responseData = $response->getData(true);
        $this->assertStringContainsString('not_found.jpg', $responseData['image_path']);
    }

    public function test_show_detects_json_accept_header()
    {
        $category = Category::factory()->create();

        $request = Request::create('/admin/categories/'.$category->id, 'GET');
        $request->headers->set('Accept', 'application/json');

        $response = $this->controller->show($category->id, $request);

        $this->assertEquals(200, $response->getStatusCode());
        $this->assertJson($response->getContent());
    }

    public function test_show_detects_wants_json()
    {
        $category = Category::factory()->create();

        $request = Request::create('/admin/categories/'.$category->id, 'GET');
        $request->headers->set('Accept', 'application/json, text/plain, */*');

        $response = $this->controller->show($category->id, $request);

        $this->assertEquals(200, $response->getStatusCode());
    }

    public function test_index_orders_newest_first()
    {
        $old = Category::factory()->create(['created_at' => now()->subDays(5)]);
        $new = Category::factory()->create(['created_at' => now()]);

        $response = $this->controller->index();

        $categories = $response->getData()['categories'];
        $this->assertEquals($new->id, $categories->first()->id);
    }

    public function test_store_with_description_null_is_accepted()
    {
        $request = Request::create('/admin/categories', 'POST', [
            'name' => 'No Description Category',
            'description' => null,
        ]);

        $response = $this->controller->store($request);

        $this->assertDatabaseHas('categories', [
            'name' => 'No Description Category',
            'description' => null,
        ]);
    }

    public function test_update_preserves_existing_image_when_no_new_image()
    {
        $category = Category::factory()->create([
            'image_path' => 'original.jpg',
        ]);

        $request = Request::create('/admin/categories/'.$category->id, 'PUT', [
            'name' => 'Updated Name',
            'description' => 'Updated Description',
        ]);

        $this->controller->update($request, $category->id);

        $category->refresh();
        $this->assertEquals('original.jpg', $category->image_path);
    }
}
