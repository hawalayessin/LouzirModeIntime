<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Prettus\Repository\Events\RepositoryEntityUpdated;
use Spatie\ResponseCache\Facades\ResponseCache;
use Webkul\Core\Models\Channel;
use Webkul\Core\Models\CoreConfig;
use Webkul\Core\Repositories\CoreConfigRepository;
use Webkul\Faker\Helpers\Product as ProductFaker;
use Webkul\Product\Models\Product;
use Webkul\Shop\Helpers\HomeContent;
use Webkul\Shop\Helpers\Wardrobe;
use Webkul\Theme\Facades\Themes;
use Webkul\Theme\Themes as ThemeRegistry;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

beforeEach(function () {
    $this->loginAsAdmin();
    Storage::fake(config('filesystems.default'));
    CoreConfig::where('code', 'like', 'general.louzir_home.%')->delete();
    event(new RepositoryEntityUpdated(app(CoreConfigRepository::class), new CoreConfig));

    $this->channel = core()->getDefaultChannel();
    $this->url = route('admin.configuration.home_hero.update');
    $this->pieces = (new ProductFaker([
        'attribute_value' => ['status' => ['boolean_value' => true], 'visible_individually' => ['boolean_value' => true]],
    ]))->getSimpleProductFactory()->count(3)->create();
    $this->pieces->each(fn ($product) => $product->channels()->syncWithoutDetaching([$this->channel->id]));

    $this->outfit = fn (array $overrides = []) => array_merge([
        'id' => 'abcdef123456', 'enabled' => true, 'remove_image' => false, 'color' => '#24344D',
        'name' => ['fr' => 'Nuit marine', 'en' => 'Navy night', 'ar' => 'ليلة كحلية'],
        'phrase' => ['fr' => 'Du satin jusqu’au matin.'],
        'pieces' => $this->pieces->take(2)->values()->map(fn ($product, $i) => ['product_id' => $product->id, 'x' => 40 + $i, 'y' => 30.5])->all(),
    ], $overrides);

    // Themes are loaded once per process, for the side (admin or shop) of its first request.
    $this->shop = function (string $uri = '/') {
        app()->instance('request', Request::create(url($uri)));
        Themes::clearResolvedInstance(ThemeRegistry::class);

        return $this->get($uri);
    };

    $this->saveHero = fn (array $payload = [], array $files = [], ?string $channel = null): TestResponse => $this->post($this->url, [
        'channel' => $channel ?? $this->channel->code,
        'payload' => json_encode(array_merge(['settings' => ['hero-version' => 'carousel'], 'texts' => [], 'outfits' => []], $payload)),
    ] + $files, ['Accept' => 'application/json']);

    $this->photo = fn (int $width = 900, int $height = 1600) => UploadedFile::fake()->image('tenue.png', $width, $height);
    $this->publish = fn (array $outfit = []) => ($this->saveHero)(
        ['settings' => ['hero-version' => 'wardrobe'], 'outfits' => [($this->outfit)($outfit)]],
        ['outfit_images' => ['abcdef123456' => ($this->photo)()]],
    );
});

it('keeps the existing carousel by default with its saved settings', function () {
    CoreConfig::create(['code' => 'general.louzir_home.hero_slide_2.hero-2-title', 'value' => 'Mon titre', 'channel_code' => $this->channel->code, 'locale_code' => 'fr']);

    ($this->shop)('/?locale=fr')->assertOk()->assertSee('class="louzir-hero louzir-carousel"', false)
        ->assertSee('Mon titre')->assertDontSee('class="louzir-wardrobe"', false);

    ($this->publish)()->assertOk();
    ($this->shop)('/?locale=fr')->assertOk()->assertDontSee('class="louzir-hero louzir-carousel"', false);

    ($this->saveHero)(['outfits' => [($this->outfit)()]])->assertOk();
    ($this->shop)('/?locale=fr')->assertOk()->assertSee('class="louzir-hero louzir-carousel"', false)->assertSee('Mon titre');
});

it('publishes outfits in every language with catalogue names and links', function () {
    ($this->publish)()->assertOk()->assertJsonPath('state.outfits.0.color', '#24344d');

    foreach (['fr' => 'Nuit marine', 'en' => 'Navy night', 'ar' => 'ليلة كحلية'] as $locale => $name) {
        $response = ($this->shop)('/?locale='.$locale)->assertOk()->assertSee($name)->assertSee('class="louzir-wardrobe"', false);
        foreach ($this->pieces->take(2) as $product) {
            $response->assertSee('data-product="'.$product->id.'"', false)->assertSee('/'.$product->url_key, false);
        }
    }
    // A missing sentence falls back to the main language of the channel.
    ($this->shop)('/?locale=ar')->assertSee('Du satin jusqu’au matin.');
});

it('reloads every saved value in the editor', function () {
    ($this->saveHero)([
        'settings' => ['hero-version' => 'carousel', 'hero-order' => '3,1,2', 'hero-interval' => '9', 'hero-2-url' => '/search?q=soie', 'wardrobe-speed' => '90'],
        'texts' => ['fr' => ['hero-2-title' => 'Titre fr', 'wardrobe-title' => 'Vestiaire'], 'ar' => ['hero-2-title' => 'عنوان']],
        'outfits' => [($this->outfit)(['enabled' => false])],
    ])->assertOk();

    $state = $this->get(route('admin.configuration.home_hero.edit'))->assertOk()->viewData('state');
    expect($state['settings'])->toMatchArray(['hero-order' => '3,1,2', 'hero-interval' => '9', 'hero-2-url' => '/search?q=soie', 'wardrobe-speed' => '90'])
        ->and($state['texts']['fr']['hero-2-title'])->toBe('Titre fr')
        ->and($state['texts']['en']['hero-2-title'])->toBe('')
        ->and($state['texts']['ar']['hero-2-title'])->toBe('عنوان')
        ->and($state['outfits'][0]['name']->fr)->toBe('Nuit marine')
        ->and($state['outfits'][0]['pieces'][0])->toMatchArray(['product_id' => $this->pieces[0]->id, 'y' => 30.5]);

    expect(collect((new HomeContent)->heroSlides())->pluck('id')->all())->toBe([3, 1, 2]);

    // Clearing a text restores the default one.
    ($this->saveHero)(['texts' => ['fr' => ['hero-2-title' => '']]])->assertOk();
    expect((new HomeContent)->value('hero-2-title', $this->channel->code, 'fr'))->toBe(trans('shop::home.hero-2-title', [], 'fr'));
});

it('replaces and deletes photos without leaving files behind', function () {
    ($this->publish)()->assertOk();
    $first = app(Wardrobe::class)->document()['outfits'][0]['image'];
    Storage::assertExists($first);

    // Saving again without a file keeps the photo, whatever path the browser claims.
    ($this->saveHero)(['settings' => ['hero-version' => 'wardrobe'], 'outfits' => [($this->outfit)(['image' => 'configuration/other.png'])]])->assertOk();
    Storage::assertExists($first);

    ($this->publish)()->assertOk();
    Storage::assertMissing($first);

    ($this->saveHero)(['outfits' => []], ['intro_image' => ($this->photo)()])->assertOk();
    expect(Storage::files('configuration/wardrobe'))->toHaveCount(1);
    ($this->saveHero)(['remove_intro' => true])->assertOk()->assertJsonPath('state.intro_url', null);
    expect(Storage::files('configuration/wardrobe'))->toBeEmpty();
});

it('uploads and restores a slide image', function () {
    ($this->saveHero)([], ['images' => ['hero-2-image' => UploadedFile::fake()->image('slide.jpg', 1920, 1080)]])
        ->assertOk()->assertJsonPath('state.images.hero-2-image.custom', true);
    $path = CoreConfig::where('code', 'general.louzir_home.hero_slide_2.hero-2-image')->value('value');
    ($this->shop)('/')->assertSee(Storage::url($path), false);

    ($this->saveHero)(['remove_images' => ['hero-2-image' => true]])->assertOk()->assertJsonPath('state.images.hero-2-image.custom', false);
    Storage::assertMissing($path);
});

it('stores one hero per channel', function () {
    $other = Channel::where('id', '<>', $this->channel->id)->first() ?? Channel::factory()->create();
    $other->locales()->syncWithoutDetaching($this->channel->locales->pluck('id'));

    ($this->publish)()->assertOk();
    ($this->saveHero)(['settings' => ['hero-interval' => '12']], [], $other->code)->assertOk()->assertJsonPath('state.outfits', []);

    $content = new HomeContent;
    expect($content->value('hero-version', $other->code))->toBe('carousel')
        ->and($content->value('hero-interval', $other->code))->toBe('12')
        ->and($content->value('hero-version', $this->channel->code))->toBe('wardrobe')
        ->and($content->value('hero-interval', $this->channel->code))->toBe('5');
});

it('rejects invalid settings with readable errors', function (array $payload, string $key) {
    ($this->saveHero)($payload)->assertUnprocessable()->assertJsonValidationErrors($key);
    $this->assertDatabaseMissing('core_config', ['code' => Wardrobe::CODE]);
})->with([
    'version' => [['settings' => ['hero-version' => 'other']], 'settings.hero-version'],
    'order' => [['settings' => ['hero-order' => '1,1,2']], 'settings.hero-order'],
    'interval' => [['settings' => ['hero-interval' => '2']], 'settings.hero-interval'],
    'speed' => [['settings' => ['wardrobe-speed' => '5']], 'settings.wardrobe-speed'],
    'link' => [['settings' => ['hero-2-url' => 'javascript:alert(1)']], 'settings.hero-2-url'],
    'no outfit' => [['settings' => ['hero-version' => 'wardrobe']], 'settings.hero-version'],
    'broken payload' => [['settings' => 'x'], 'settings'],
    'missing outfits' => [['outfits' => null], 'outfits'],
]);

it('rejects invalid outfits', function (array $overrides, string $key) {
    ($this->saveHero)(['outfits' => [($this->outfit)($overrides)]], ['outfit_images' => ['abcdef123456' => ($this->photo)()]])
        ->assertUnprocessable()->assertJsonValidationErrors($key);
})->with([
    'id' => [['id' => '../../x'], 'outfits.0.id'],
    'color' => [['color' => 'red;}'], 'outfits.0.color'],
    'name' => [['name' => ['en' => 'Only English']], 'outfits.0.name.fr'],
    'long name' => [['name' => ['fr' => str_repeat('a', 61)]], 'outfits.0.name.fr'],
    'nested name' => [['name' => ['fr' => ['x']]], 'outfits.0.name.fr'],
    'no piece' => [['pieces' => []], 'outfits.0.pieces'],
    'unknown product' => [['pieces' => [['product_id' => 99999999, 'x' => 1, 'y' => 1]]], 'outfits.0.pieces.0.product_id'],
    'position' => [['pieces' => [['product_id' => 1, 'x' => 101, 'y' => 1]]], 'outfits.0.pieces.0.x'],
]);

it('requires two or three different pieces and a photo for an enabled outfit only', function () {
    $piece = ['product_id' => $this->pieces[0]->id, 'x' => 50, 'y' => 50];

    ($this->saveHero)(['outfits' => [($this->outfit)()]])->assertJsonValidationErrors('outfits.0.image');
    ($this->saveHero)(['outfits' => [($this->outfit)(['enabled' => false, 'pieces' => []])]])->assertOk();
    ($this->saveHero)(['outfits' => [($this->outfit)(['enabled' => false, 'pieces' => [$piece, $piece]])]])->assertJsonValidationErrors('outfits.0.pieces');
    ($this->saveHero)(['outfits' => [($this->outfit)(['pieces' => array_fill(0, 4, $piece)])]])->assertJsonValidationErrors('outfits.0.pieces');
    ($this->saveHero)(['outfits' => array_map(fn ($i) => ($this->outfit)(['id' => 'abcdef12345'.$i, 'enabled' => false]), range(0, 8))])->assertJsonValidationErrors('outfits');
});

it('rejects unsuitable photos', function (string $name, int $width, int $height) {
    $file = str_ends_with($name, '.txt') ? UploadedFile::fake()->create($name, 5, 'text/plain') : UploadedFile::fake()->image($name, $width, $height);
    ($this->saveHero)(['outfits' => [($this->outfit)()]], ['outfit_images' => ['abcdef123456' => $file]])
        ->assertUnprocessable()->assertJsonValidationErrors('outfit_images.abcdef123456');
})->with([['tenue.jpg', 900, 1600], ['tenue.png', 1600, 900], ['tenue.png', 200, 400], ['tenue.txt', 0, 0]]);

it('only lets authorized administrators use the editor', function () {
    $role = Role::factory()->create(['permission_type' => 'custom', 'permissions' => ['catalog']]);
    $this->loginAsAdmin(Admin::factory()->create(['role_id' => $role->id]));

    $this->get(route('admin.configuration.home_hero.edit'))->assertUnauthorized();
    $this->getJson(route('admin.configuration.home_hero.products', ['channel' => $this->channel->code]))->assertUnauthorized();
    ($this->saveHero)()->assertForbidden();

    auth()->guard('admin')->logout();
    $this->get(route('admin.configuration.home_hero.edit'))->assertRedirect();
});

it('refuses outfits sent through the generic configuration form', function () {
    $this->post(route('admin.configuration.store', ['slug' => 'general', 'slug2' => 'louzir_home']), [
        'channel' => $this->channel->code, 'locale' => 'fr',
        'general' => ['louzir_home' => ['wardrobe' => ['wardrobe-outfits' => '{"outfits":[]}']]],
    ])->assertSessionHasErrors(Wardrobe::CODE);
});

it('searches published products by name and sku', function () {
    $product = $this->pieces[0];
    DB::table('product_flat')->where('product_id', $product->id)->update(['status' => 1]);
    DB::table('product_flat')->where('product_id', $this->pieces[1]->id)->update(['status' => 0]);

    $search = fn (string $query) => $this->getJson(route('admin.configuration.home_hero.products', ['channel' => $this->channel->code, 'query' => $query]))->assertOk()->json('data');
    expect(array_column($search($product->sku), 'id'))->toBe([$product->id])
        ->and($search($this->pieces[1]->sku))->toBe([])
        ->and($search('%%%'))->toBe([]);
});

it('clears the storefront cache once per save', function () {
    ResponseCache::shouldReceive('clear')->once();
    ($this->saveHero)(['settings' => ['hero-interval' => '7']])->assertOk();
});

it('falls back to the carousel when nothing can be shown and ignores damaged data', function () {
    ($this->publish)()->assertOk();

    Product::whereIn('id', $this->pieces->pluck('id'))->get()->each(fn ($product) => $product->channels()->detach());
    ($this->shop)('/')->assertOk()->assertSee('class="louzir-hero louzir-carousel"', false)->assertDontSee('class="louzir-wardrobe"', false);

    CoreConfig::where('code', Wardrobe::CODE)->update(['value' => '{"intro":["x"],"outfits":[1,{"id":["a"]},{"id":"abcdef123456","enabled":true,"color":"red","image":"../.env","pieces":"x"}]}']);
    ($this->shop)('/')->assertOk()->assertSee('class="louzir-hero louzir-carousel"', false);
});

it('serves live prices stock and options to the storefront', function () {
    ($this->publish)()->assertOk();
    [$first, $second] = [$this->pieces[0], $this->pieces[1]];
    $live = fn () => $this->getJson(route('shop.api.home.wardrobe'))->assertOk()->json('data');

    expect($live()[$first->id])->toMatchArray(['mode' => 'simple', 'options' => [], 'from' => false])
        ->and((float) $live()[$first->id]['price'])->toBe((float) core()->convertPrice($first->getTypeInstance()->getMinimalPrice()));

    // Out of stock: still listed, never sold.
    $second->inventories()->update(['qty' => 0]);
    $second->inventory_indices()->update(['qty' => 0]);
    expect($live()[$second->id]['mode'])->toBe('unavailable');

    // Disabled: gone, even when the page was cached earlier.
    DB::table('product_attribute_values')->where('product_id', $first->id)
        ->whereIn('attribute_id', DB::table('attributes')->where('code', 'status')->pluck('id'))->update(['boolean_value' => 0, 'channel' => $this->channel->code]);
    expect($live())->not->toHaveKey($first->id);
});

it('lists the saleable variants of a configurable piece and adds the chosen one to the cart', function () {
    $product = (new ProductFaker([
        'attribute_value' => ['status' => ['boolean_value' => true], 'visible_individually' => ['boolean_value' => true], 'price' => ['float_value' => 80]],
    ]))->getConfigurableProductFactory()->create();
    $product->channels()->syncWithoutDetaching([$this->channel->id]);
    ($this->publish)(['pieces' => [
        ['product_id' => $product->id, 'x' => 50, 'y' => 30],
        ['product_id' => $this->pieces[0]->id, 'x' => 50, 'y' => 60],
    ]])->assertOk();

    $piece = $this->getJson(route('shop.api.home.wardrobe'))->assertOk()->json('data.'.$product->id);
    expect($piece['mode'])->toBe('options')->and($piece['from'])->toBeTrue()
        ->and(array_column($piece['options'], 'id'))->toEqualCanonicalizing($product->variants->pluck('id')->all())
        ->and($piece['options'][0]['label'])->not->toBeEmpty();

    auth()->guard('admin')->logout();
    auth()->shouldUse('customer');
    $this->postJson(route('shop.api.checkout.cart.store'), [
        'product_id' => $product->id, 'quantity' => 1, 'selected_configurable_option' => $piece['options'][0]['id'],
    ])->assertOk()->assertJsonPath('data.items_count', 1);
});

it('picks the most readable text colour', function (string $color, string $ink) {
    expect(Wardrobe::ink($color))->toBe($ink);
})->with([['#ffffff', '#1a1614'], ['#24344d', '#ffffff'], ['#e9ddd3', '#1a1614'], ['#000000', '#ffffff']]);
