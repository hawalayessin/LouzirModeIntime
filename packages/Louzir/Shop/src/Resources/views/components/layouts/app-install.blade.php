@php
    use Webkul\Shop\Helpers\LouzirApp;
    use Webkul\Shop\Helpers\MetaPixel;

    $appInstallable = LouzirApp::installable();
    $appPushable = LouzirApp::pushable();
    $appCookieBanner = (core()->getConfigData('general.gdpr.settings.enabled') && core()->getConfigData('general.gdpr.cookie.enabled')) || MetaPixel::needsBanner();
@endphp

@if ($appInstallable || $appPushable)
    <style>
        .louzir-app-link { display: none; min-height: 32px; margin-inline: 10px; }
        .louzir-can-install .louzir-app-link[data-app-install], .louzir-can-push .louzir-app-link[data-app-push] { display: inline-block; }
        .louzir-app-order { display: none; }
        .louzir-can-follow .louzir-app-order { display: inline-block; }
        .louzir-app-card { position: fixed; z-index: 990; inset-inline-start: 16px; bottom: calc(16px + env(safe-area-inset-bottom, 0px)); display: grid; grid-template-columns: 56px minmax(0, 1fr); gap: 4px 14px; width: min(400px, calc(100vw - 32px)); max-height: calc(100svh - 32px); overflow-y: auto; padding: 18px; border: 1px solid rgba(15, 23, 42, .1); border-radius: 12px; background: #fff; color: #111827; box-shadow: 0 22px 55px rgba(15, 23, 42, .18); }
        .louzir-app-card[hidden], .louzir-app-card [hidden] { display: none; }
        .louzir-app-card img { grid-row: span 2; width: 56px; height: 56px; border-radius: 13px; }
        .louzir-app-card h2 { margin: 0; padding-inline-end: 30px; font-size: 16px; font-weight: 700; line-height: 1.35; }
        .louzir-app-card p, .louzir-app-card ol { margin: 0; font-size: 14px; line-height: 1.5; color: #4b5563; }
        .louzir-app-card ol { grid-column: 1 / -1; padding-inline-start: 20px; margin-top: 8px; list-style: decimal; color: #111827; }
        .louzir-app-card [role="status"] { grid-column: 1 / -1; margin-top: 8px; color: #912018; }
        .louzir-app-card [role="status"]:empty { display: none; }
        .louzir-app-actions { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
        .louzir-app-actions button { flex: 1 1 130px; min-height: 46px; padding: 10px 16px; border: 1px solid #111827; border-radius: 6px; font-size: 14px; font-weight: 700; }
        .louzir-app-actions button:first-child { border-color: var(--store-button, #111827); background: var(--store-button, #111827); color: var(--store-button-text, #fff); }
        .louzir-app-actions button:disabled { opacity: .5; }
        .louzir-app-close { position: absolute; top: 6px; inset-inline-end: 6px; width: 44px; height: 44px; font-size: 22px; line-height: 1; }
        .louzir-app-card :focus-visible { outline: 2px solid #111827; outline-offset: 2px; }
        @media (prefers-reduced-motion: no-preference) { .louzir-app-card { animation: louzir-app-in .35s cubic-bezier(.22, 1, .36, 1); } @keyframes louzir-app-in { from { opacity: 0; transform: translateY(12px); } } }
    </style>

    <section class="louzir-app-card" role="dialog" aria-labelledby="louzir-app-title" hidden>
        <img src="{{ asset('assets/app/icon-192.png') }}" alt="" width="56" height="56" loading="lazy">
        <h2 id="louzir-app-title" data-title></h2>
        <p data-text></p>
        <ol data-steps hidden>
            <li>@lang('shop::louzir-app.ios-step-1')</li>
            <li>@lang('shop::louzir-app.ios-step-2')</li>
            <li>@lang('shop::louzir-app.ios-step-3')</li>
        </ol>
        <p role="status" data-status></p>
        <div class="louzir-app-actions">
            <button type="button" data-accept></button>
            <button type="button" data-later></button>
        </div>
        <button type="button" class="louzir-app-close" data-close aria-label="@lang('shop::louzir-app.close')">×</button>
    </section>

    <script>
        (() => {
            const card = document.querySelector('.louzir-app-card'), html = document.documentElement;
            const t = @json(trans('shop::louzir-app'));
            const options = @json(['install' => $appInstallable, 'push' => $appPushable, 'banner' => (bool) $appCookieBanner]);
            const urls = @json(['key' => route('shop.api.push.key'), 'device' => route('shop.api.push.store')]);
            const $ = name => card.querySelector('[data-' + name + ']');
            const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
            const standalone = () => matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
            const worker = 'serviceWorker' in navigator && window.isSecureContext;
            const pushable = options.push && worker && 'PushManager' in window && 'Notification' in window;
            let mode = null, opener = null, subscription = null;

            /* Private browsing may refuse storage: the shop must work without it. */
            const memory = {
                get(store, key) { try { return window[store].getItem(key); } catch { return null; } },
                set(store, key, value) { try { window[store].setItem(key, value); } catch { /* ignored */ } },
            };
            const snoozed = name => Number(memory.get('localStorage', 'louzir-app-' + name) || 0) > Date.now();
            const snooze = name => memory.set('localStorage', 'louzir-app-' + name, Date.now() + 30 * 864e5);

            const refresh = () => {
                html.classList.toggle('louzir-can-install', options.install && !standalone() && (Boolean(window.louzirInstall) || ios));
                html.classList.toggle('louzir-can-push', pushable);
                html.classList.toggle('louzir-can-follow', pushable && !subscription && Notification.permission !== 'denied');
                document.querySelectorAll('[data-app-push]').forEach(link => { link.textContent = subscription ? t['push-off'] : t['push-on']; });
            };

            const open = (name, from = null) => {
                mode = name;
                opener = from;
                const key = name === 'off' || name === 'blocked' || name === 'done' ? name : name === 'push' || name === 'order' ? name : 'install';
                $('title').textContent = t[key + '-title'];
                $('text').textContent = t[key + '-text'];
                $('steps').hidden = name !== 'ios';
                $('accept').textContent = name === 'ios' || name === 'blocked' || name === 'done' ? t.understood : t[key + '-accept'];
                $('later').textContent = t.later;
                $('later').hidden = ['ios', 'blocked', 'done'].includes(name);
                $('status').textContent = '';
                card.hidden = false;
                if (from) $('accept').focus();
            };
            const close = later => {
                if (later && (mode === 'install' || mode === 'ios' || mode === 'push')) snooze(mode === 'push' ? 'push' : 'install');
                card.hidden = true;
                opener?.focus?.();
                opener = null;
            };

            /* ------------------------------------------------ server */
            /* Each failure says where it happened, so the visitor gets the right advice. */
            const fail = (kind, detail) => Object.assign(new Error(kind), { kind, detail });
            const wait = delay => new Promise(resolve => setTimeout(resolve, delay));
            const request = (url, options) => fetch(url, { credentials: 'same-origin', cache: 'no-store', ...options })
                .catch(error => { throw fail('network', error.message); })
                .then(response => { if (!response.ok) throw fail('server', response.status); return response; });
            const call = async (method, body) => {
                const { key, token } = await (await request(urls.key, { headers: { Accept: 'application/json' } })).json();
                if (!method) return key;
                await request(urls.device, { method, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(body) });
                return key;
            };
            const register = async (device, previous = null, offers = null) => {
                await call('POST', { ...device.toJSON(), previous, offers });
                memory.set('sessionStorage', 'louzir-push-synced', '1');
            };
            const bytes = key => Uint8Array.from(atob(key.replace(/-/g, '+').replace(/_/g, '/')), character => character.charCodeAt(0));
            const same = (device, key) => {
                const current = device.options?.applicationServerKey;
                return !current || String(new Uint8Array(current)) === String(bytes(key));
            };
            const subscribe = async offers => {
                const permission = await Notification.requestPermission();
                if (permission !== 'granted') return permission;
                /* Registered here too: the one made at page load may have failed or still be installing. */
                const registration = await navigator.serviceWorker.register('/sw.js')
                    .then(() => Promise.race([navigator.serviceWorker.ready, wait(15000).then(() => { throw fail('browser', 'service worker'); })]))
                    .catch(error => { throw error.kind ? error : fail('browser', error.message); });
                const key = await call();
                let device = await registration.pushManager.getSubscription(), previous = null;
                if (device && !same(device, key)) { previous = device.endpoint; await device.unsubscribe(); device = null; }
                /* The push service of the browser sometimes refuses a first attempt. */
                for (let attempt = 0; !device; attempt++) {
                    try {
                        device = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(key) });
                    } catch (error) {
                        if (attempt > 0 || error.name === 'NotAllowedError') throw fail('browser', error.name + ': ' + error.message);
                        await wait(1500);
                    }
                }
                await register(device, previous, offers);
                subscription = device;
                refresh();
                return permission;
            };
            const unsubscribe = async () => {
                const endpoint = subscription.endpoint;
                await call('DELETE', { endpoint });
                await subscription.unsubscribe();
                subscription = null;
                refresh();
            };

            /* ------------------------------------------------ actions */
            $('accept').addEventListener('click', async () => {
                if (['ios', 'blocked', 'done'].includes(mode)) return close(mode === 'ios');
                const button = $('accept');
                button.disabled = true;
                $('status').textContent = '';
                try {
                    if (mode === 'install') {
                        const prompt = window.louzirInstall;
                        window.louzirInstall = null;
                        prompt?.prompt();
                        const choice = await prompt?.userChoice;
                        refresh();
                        close(choice?.outcome !== 'accepted');
                    } else if (mode === 'push' || mode === 'order') {
                        const news = mode === 'push', permission = await subscribe(news);
                        if (permission === 'granted') { open('done', opener ?? true); if (!news) $('text').textContent = t['done-order-text']; }
                        else if (permission === 'denied') open('blocked', opener ?? true);
                        else close(true);
                    } else if (mode === 'off') {
                        await unsubscribe();
                        close(false);
                    }
                } catch (error) {
                    console.warn('Louzir notifications:', error.kind ?? 'error', error.detail ?? error.message);
                    $('status').textContent = error.kind === 'browser' ? (navigator.brave ? t['error-brave'] : t['error-browser']) : error.kind === 'server' ? t['error-server'] : t.error;
                } finally {
                    button.disabled = false;
                }
            });
            $('later').addEventListener('click', () => close(true));
            $('close').addEventListener('click', () => close(true));
            card.addEventListener('keydown', event => { if (event.key === 'Escape') close(true); });
            document.addEventListener('click', event => {
                const install = event.target.closest?.('[data-app-install]'), push = event.target.closest?.('[data-app-push]'), order = event.target.closest?.('[data-app-order]');
                if (order) open('order', order);
                if (install) open(ios ? 'ios' : 'install', install);
                if (push) open(subscription ? 'off' : Notification.permission === 'denied' ? 'blocked' : 'push', push);
            });

            /* ------------------------------------------------ start */
            const suggest = () => {
                if (!card.hidden || document.hidden || /\/checkout|\/customer/.test(location.pathname)) return;
                if (options.banner && window.louzirConsent && !window.louzirConsent.decided()) return;
                if (options.install && !standalone() && !snoozed('install') && (window.louzirInstall || (ios && /safari/i.test(navigator.userAgent) && !/crios|fxios|fban|fbav|instagram/i.test(navigator.userAgent)))) return open(ios ? 'ios' : 'install');
                if (pushable && Notification.permission === 'default' && !snoozed('push') && (standalone() || !ios)) open('push');
            };
            const views = Number(memory.get('sessionStorage', 'louzir-app-views') || 0) + 1;
            memory.set('sessionStorage', 'louzir-app-views', views);
            /* Never on the first page: the visitor has just arrived. The installed application may ask at once. */
            if (views > 1 || standalone()) setTimeout(suggest, 6000);

            window.addEventListener('louzir:installable', refresh);
            window.addEventListener('appinstalled', () => { window.louzirInstall = null; snooze('install'); if (mode !== 'push') card.hidden = true; refresh(); });
            window.addEventListener('load', () => {
                /* Vue has just rebuilt the footer. */
                requestAnimationFrame(refresh);
                if (!worker) return;
                navigator.serviceWorker.register('/sw.js').then(registration => pushable ? registration.pushManager.getSubscription() : null).then(async device => {
                    if (!device) return;
                    if (Notification.permission !== 'granted') return;
                    subscription = device;
                    refresh();
                    /* Once per visit: the language or the account may have changed. */
                    /* And after an order, to attach it to this device. */
                    if (!memory.get('sessionStorage', 'louzir-push-synced') || document.querySelector('[data-app-order]')) await register(device);
                }).catch(() => {});
            });
        })();
    </script>
@endif
