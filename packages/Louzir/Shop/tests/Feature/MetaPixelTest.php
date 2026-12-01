<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Webkul\Shop\Helpers\MetaPixel;

function setMetaPixel(array $values): void
{
    DB::table('core_config')->where('code', 'like', MetaPixel::PREFIX.'%')->delete();

    foreach ($values as $name => $value) {
        DB::table('core_config')->insert([
            'code' => MetaPixel::PREFIX.$name,
            'value' => $value,
            'channel_code' => core()->getCurrentChannelCode(),
        ]);
    }
}

it('renders nothing by default, when disabled, or with an invalid id', function (array $values) {
    setMetaPixel($values);

    $this->get(route('shop.home.index'))->assertOk()->assertDontSee('fbevents.js', false);
})->with([
    [[]],
    [['enabled' => '0', 'pixel_id' => '123456789012345']],
    [['enabled' => '1', 'pixel_id' => '']],
    [['enabled' => '1', 'pixel_id' => "1234567890'</script>"]],
]);

it('requires consent unless it is explicitly lifted', function (array $values, bool $required) {
    setMetaPixel(['enabled' => '1', 'pixel_id' => '123456789012345'] + $values);

    expect(MetaPixel::requiresConsent())->toBe($required)->and(MetaPixel::needsBanner())->toBe($required);
})->with([
    [[], true],
    [['consent_required' => '1'], true],
    [['consent_required' => '0'], false],
]);

it('is limited to pages without account data', function () {
    setMetaPixel(['enabled' => '1', 'pixel_id' => '123456789012345']);

    $this->get(route('shop.home.index'))->assertSee('fbevents.js', false);

    foreach ([
        route('shop.customer.session.index'),
        route('shop.customers.register.index'),
        route('shop.customers.reset_password.create', 'secret-token'),
    ] as $url) {
        $this->get($url)->assertOk()->assertDontSee('fbevents.js', false);
    }
});

it('validates settings on the server', function (array $input, bool $valid) {
    $rules = collect(MetaPixel::rules())->mapWithKeys(fn ($rule, $name) => [MetaPixel::PREFIX.$name => $rule])->all();
    $data = ['general' => ['meta_pixel' => ['settings' => $input + ['consent_required' => '1']]]];

    expect(Validator::make($data, $rules)->passes())->toBe($valid);
})->with([
    [['enabled' => '1', 'pixel_id' => '123456789012345'], true],
    [['enabled' => '0', 'pixel_id' => ''], true],
    [['enabled' => '1', 'pixel_id' => ''], false],
    [['enabled' => '1', 'pixel_id' => 'abc123456789012'], false],
    [['enabled' => '1', 'pixel_id' => '123456789012345<script>'], false],
]);
