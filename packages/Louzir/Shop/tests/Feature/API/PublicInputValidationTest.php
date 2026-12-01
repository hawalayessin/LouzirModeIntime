<?php

use Illuminate\Support\Facades\DB;
use Webkul\Faker\Helpers\Category as CategoryFaker;

it('does not expose an admin-disabled category by URL or by overriding the API status', function () {
    $category = (new CategoryFaker)->factory()->create(['status' => 0]);
    $slug = 'audit-disabled-'.$category->id;
    DB::table('category_translations')->where('category_id', $category->id)->update(['slug' => $slug]);

    $this->get('/'.$slug)->assertNotFound();
    $response = $this->getJson(route('shop.api.categories.index', ['status' => 0, 'limit' => 100]))->assertOk();

    expect(array_column($response->json('data'), 'id'))->not->toContain($category->id);
});

it('rejects malformed search queries before running the product search', function () {
    $this->getJson(route('shop.api.products.index', ['query' => ['invalid']]))
        ->assertUnprocessable()->assertJsonValidationErrorFor('query');
});

it('bounds public category pagination', function () {
    foreach (['-1', '0', '1000000', 'invalid'] as $limit) {
        $this->getJson(route('shop.api.categories.index', ['limit' => $limit]))
            ->assertUnprocessable()->assertJsonValidationErrorFor('limit');
    }
});
