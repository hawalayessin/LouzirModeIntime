<?php

use Webkul\Core\Models\Currency;

it('formats an historical currency without silently replacing it with the store currency', function () {
    Currency::where('code', 'JPY')->delete();
    app()->setLocale('fr');

    $formatted = core()->formatPrice(1234, 'JPY');

    expect($formatted)->toContain('JPY')->not->toContain('TND');
});
