<?php

namespace Webkul\Shop\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Webkul\Shop\Helpers\LouzirApp;

class AppController extends Controller
{
    public function manifest(): JsonResponse
    {
        abort_unless(LouzirApp::installable(), 404);

        $locale = core()->getCurrentLocale();
        $icon = fn (string $file, int $size, string $purpose) => [
            'src' => asset('assets/app/'.$file), 'sizes' => $size.'x'.$size, 'type' => 'image/png', 'purpose' => $purpose,
        ];

        return response()->json([
            'id' => '/',
            'name' => LouzirApp::name(),
            'short_name' => LouzirApp::shortName(),
            'description' => trans('shop::louzir-app.description'),
            'lang' => $locale->code,
            'dir' => $locale->direction,
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => '#ffffff',
            'icons' => [
                $icon('icon-192.png', 192, 'any'),
                $icon('icon-512.png', 512, 'any'),
                $icon('maskable-512.png', 512, 'maskable'),
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'no-cache'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** Where a notification leads: counts the opening, then shows the page chosen by the merchant. */
    public function open(string $token): RedirectResponse
    {
        $delivery = DB::table('push_deliveries')->where('token', $token)->first();
        if (! $delivery) {
            return redirect()->route('shop.home.index');
        }

        DB::table('push_deliveries')->where('id', $delivery->id)->whereNull('clicked_at')->update(['clicked_at' => now()]);
        $path = (string) DB::table('push_messages')->where('id', $delivery->push_message_id)->value('url');

        return redirect()->to(url(str_starts_with($path, '/') && ! str_starts_with($path, '//') ? $path : '/'));
    }
}
