<?php

namespace Webkul\Shop\Http\Controllers\API;

use Illuminate\Http\JsonResponse;
use Webkul\Shop\Helpers\Wardrobe;

class WardrobeController extends APIController
{
    /**
     * Current prices, stock and options of the pieces shown in the wardrobe hero.
     */
    public function index(Wardrobe $wardrobe): JsonResponse
    {
        return response()->json(['data' => (object) $wardrobe->live()])
            ->header('Cache-Control', 'no-store, private');
    }
}
