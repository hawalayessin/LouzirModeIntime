@php
    $pixelId = \Webkul\Shop\Helpers\MetaPixel::allowedOnCurrentPage() ? \Webkul\Shop\Helpers\MetaPixel::id() : null;
@endphp

@if ($pixelId)
    <script>
        window.louzirPixel = (() => {
            const id = @json($pixelId);
            const consentRequired = @json(\Webkul\Shop\Helpers\MetaPixel::requiresConsent());
            const queue = [];
            let loaded = false;

            const allowed = () => ! consentRequired || window.louzirConsent.allows('targeting_advertising');

            const send = ([method, name, data, options]) => window.fbq(method, name, data, options);

            const start = () => {
                if (! allowed()) {
                    return;
                }

                if (loaded) {
                    window.fbq('consent', 'grant');
                    queue.splice(0).forEach(send);

                    return;
                }

                /* A page prerendered by the browser has not been seen yet. */
                if (document.prerendering) {
                    document.addEventListener('prerenderingchange', start, { once: true });

                    return;
                }

                /* Do not pass on account URLs (reset or verification tokens) as the referrer. */
                try {
                    const referrer = document.referrer ? new URL(document.referrer) : null;

                    if (referrer?.origin === location.origin && /^\/(customer|subscription)(\/|$)/.test(referrer.pathname)) {
                        Object.defineProperty(document, 'referrer', { value: location.origin + '/', configurable: true });
                    }
                } catch {}

                loaded = true;

                if (! window.fbq) {
                    const fbq = window.fbq = function () {
                        fbq.callMethod ? fbq.callMethod.apply(fbq, arguments) : fbq.queue.push(arguments);
                    };

                    window._fbq = window._fbq || fbq;
                    fbq.push = fbq;
                    fbq.loaded = true;
                    fbq.version = '2.0';
                    fbq.queue = [];

                    const script = document.createElement('script');
                    script.async = true;
                    script.src = 'https://connect.facebook.net/en_US/fbevents.js';
                    document.head.appendChild(script);
                }

                /* No automatic collection of button or form content. */
                window.fbq('set', 'autoConfig', false, id);
                window.fbq('init', id);
                window.fbq('track', 'PageView');
                queue.splice(0).forEach(send);
            };

            const push = (method, name, data = {}, options = {}) => {
                const event = [method, name, data, options];

                loaded && allowed() ? send(event) : queue.push(event);
            };

            window.addEventListener('louzir:consent', () => {
                if (allowed()) {
                    return start();
                }

                queue.length = 0;

                if (loaded) {
                    window.fbq('consent', 'revoke');
                }

                /* Meta writes its cookies on the widest domain it can. */
                const parts = location.hostname.split('.');
                const scopes = ['', ...parts.map((_, index) => ';domain=.' + parts.slice(index).join('.'))];

                ['_fbp', '_fbc'].forEach(name => scopes.forEach(scope => {
                    document.cookie = `${name}=;expires=Thu, 01 Jan 1970 00:00:00 GMT;path=/${scope}`;
                }));
            });

            /* Every storefront "add to cart" goes through this API; the server provides the payload. */
            document.addEventListener('DOMContentLoaded', () => {
                window.axios?.interceptors.response.use(response => {
                    if (response.data?.meta_pixel) {
                        push('track', 'AddToCart', response.data.meta_pixel);
                    }

                    return response;
                });
            });

            start();

            return {
                track: (name, data, options) => push('track', name, data, options),
                trackCustom: (name, data, options) => push('trackCustom', name, data, options),
                once(key, callback) {
                    try {
                        if (localStorage.getItem(key)) return;

                        localStorage.setItem(key, '1');
                    } catch {}

                    callback();
                },
            };
        })();
    </script>

    @stack('meta-pixel')
@endif
