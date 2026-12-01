@php
    use Webkul\Shop\Helpers\LouzirApp;
    $appInstallable = LouzirApp::installable();
@endphp

@if ($appInstallable)
    <link rel="manifest" href="{{ route('shop.app.manifest', ['locale' => app()->getLocale()]) }}">
    <link rel="apple-touch-icon" href="{{ asset('assets/app/apple-touch-icon.png') }}">
    <meta name="theme-color" content="#ffffff">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="{{ LouzirApp::shortName() }}">
    <script>
        /* The browser may offer installation before the rest of the page is ready. */
        window.addEventListener('beforeinstallprompt', event => {
            event.preventDefault();
            window.louzirInstall = event;
            window.dispatchEvent(new CustomEvent('louzir:installable'));
        });
    </script>
@endif
