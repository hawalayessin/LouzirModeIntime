{!! view_render_event('bagisto.shop.settings.gdpr.modal.before') !!}


<v-cookie></v-cookie>

{!! view_render_event('bagisto.shop.settings.gdpr.modal.before') !!}

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-cookie-template"
    >
        {!! view_render_event('bagisto.shop.settings.gdpr.modal.cookie.before') !!}

            @if (core()->getConfigData('general.gdpr.cookie.enabled') || \Webkul\Shop\Helpers\MetaPixel::needsBanner())
                <div
                    class="js-cookie-consent louzir-cookie-consent fixed z-[999] mx-4 box-border hidden min-h-5 overflow-hidden"
                    :class="getPositionClasses(position)"
                >
                    <div class="cookieTitle">
                        <span
                            class="cookie-title mb-1.5 block"
                            v-pre
                        >
                            {{ \Webkul\Shop\Helpers\StorefrontText::legacyDefault(core()->getConfigData('general.gdpr.cookie.static_block_identifier') ?: 'Cookie Block') }}
                        </span>
                    </div>

                    <div class="cookieDesc cookie-consent__message">
                        <p
                            class="cookie-description mt-2.5 block"
                            v-pre
                        >
                            {{ \Webkul\Shop\Helpers\StorefrontText::legacyDefault(core()->getConfigData('general.gdpr.cookie.description') ?: 'This website uses cookies to ensure you get the best experience on our website.') }}

                            @if (\Webkul\Shop\Helpers\MetaPixel::id())
                                @lang('shop::meta-pixel.notice')
                            @endif

                            <a
                                href="{{ url('page/privacy-policy') }}"
                            >
                                @lang('shop::app.components.layouts.cookie.index.privacy-policy')
                            </a>
                        </p>
                    </div>

                    <div class="cookieButton">
                        <div class="cookie-actions">
                            <button
                                class="cookie-accept box-border inline-block w-full cursor-pointer"
                                @click="createCookie()"
                            >
                                @lang('shop::app.components.layouts.cookie.index.accept')
                            </button>

                            <button
                                class="cookie-reject box-border inline-block w-full cursor-pointer"
                                @click="rejectCookie()"
                            >
                                @lang('shop::app.components.layouts.cookie.index.reject')
                            </button>
                        </div>

                        <a
                            class="cookie-customize box-border w-full cursor-pointer"
                            href="{{ route('shop.customers.gdpr.cookie-consent') }}"
                        >
                            @lang('shop::app.components.layouts.cookie.index.learn-more-and-customize')
                        </a>
                    </div>
                </div>
            @endif

        {!! view_render_event('bagisto.shop.settings.gdpr.modal.cookie.before') !!}
    </script>

    <script type="module">
        app.component('v-cookie', {
            template: '#v-cookie-template',

            data() {
                return {
                    position: "{{ core()->getConfigData('general.gdpr.cookie.position') ?? 'center' }}"
                };
            },

            mounted() {
                if (! window.louzirConsent.decided()) {
                    this.showCookieDialog();
                }

                window.addEventListener('louzir:cookie-preferences', this.showCookieDialog);
            },

            methods: {
                getPositionClasses(position) {
                    const positionClasses = {
                        'center': 'left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 max-w-[420px]',
                        'top-center': 'top-4 left-1/2 -translate-x-1/2 max-w-[420px]',
                        'bottom-center': 'bottom-4 left-1/2 -translate-x-1/2 max-w-[420px]',
                        'bottom-right': 'bottom-4 right-0 sm:max-w-[420px]',
                        'bottom-left': 'bottom-4 left-0 sm:max-w-[420px]',
                        'top-right': 'top-4 right-0 sm:max-w-[420px]',
                        'top-left': 'top-4 left-0 sm:max-w-[420px]',
                    };

                    return positionClasses[position] || positionClasses['center'];
                },

                createCookie() {
                    window.louzirConsent.saveAll(true);

                    this.hideCookieDialog();
                },

                rejectCookie() {
                    window.louzirConsent.saveAll(false);

                    this.hideCookieDialog();
                },

                hideCookieDialog() {
                    const cookieConsentElement = document.querySelector('.js-cookie-consent');

                    if (cookieConsentElement) {
                        cookieConsentElement.style.display = 'none';
                    }
                },

                showCookieDialog() {
                    const cookieConsentElement = document.querySelector('.js-cookie-consent');

                    if (cookieConsentElement) {
                        cookieConsentElement.style.display = 'block';
                    }
                },
            },
        });
    </script>
@endPushOnce
