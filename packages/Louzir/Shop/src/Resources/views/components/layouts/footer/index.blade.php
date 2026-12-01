{!! view_render_event('bagisto.shop.layout.footer.before') !!}
@inject('footerContent', 'Webkul\Shop\Helpers\HomeContent')
@inject('themeCustomizationRepository', 'Webkul\Theme\Repositories\ThemeCustomizationRepository')

@php
    $contactEmail = $footerContent->value('contact-email');
    $footerSocialLinks = [
        ['name' => 'Instagram', 'icon' => 'instagram', 'url' => $footerContent->value('instagram-url')],
        ['name' => 'Facebook', 'icon' => 'facebook', 'url' => $footerContent->value('facebook-url')],
        ['name' => 'TikTok', 'icon' => 'tiktok', 'url' => $footerContent->value('tiktok-url')],
        ['name' => trans('shop::app.components.layouts.footer.email').' — '.$contactEmail, 'icon' => 'mail', 'url' => 'mailto:'.$contactEmail, 'email' => true],

    ];

    $channel = core()->getCurrentChannel();
    $customization = $themeCustomizationRepository->findOneWhere([
        'type' => 'footer_links',
        'status' => 1,
        'theme_code' => $channel->theme,
        'channel_id' => $channel->id,
    ]);

    $hiddenPolicyPaths = [
        '/page/privacy-policy',
        '/page/payment-policy',
        '/page/shipping-policy',
        '/page/refund-policy',
        '/page/return-policy',
    ];

    $footerLinkSections = collect($customization?->options ?? [])
        ->map(fn ($section) => collect($section)
            ->reject(fn ($link) => in_array(rtrim(parse_url($link['url'], PHP_URL_PATH) ?? '', '/'), $hiddenPolicyPaths, true))
            ->sortBy('sort_order'))
        ->filter(fn ($section) => $section->isNotEmpty());
@endphp

<footer class="louzir-footer">
    <div class="louzir-footer-inner">
        <div class="louzir-footer-brand">
            <a class="louzir-footer-logo" href="{{ route('shop.home.index') }}" aria-label="{{ $channel->name }}">
                <img src="{{ $channel->logo_url }}" alt="{{ $channel->name }}" width="160" height="64" loading="lazy" decoding="async">
            </a>
            <p><em>@lang('shop::app.home.storefront.footer-slogan')</em></p>
            <div class="louzir-footer-contact">
                <a href="tel:+21625293194">+216 25 293 194</a>
            </div>
            <nav class="louzir-footer-social" aria-label="@lang('shop::app.home.storefront.footer-socials')">
                @foreach ($footerSocialLinks as $social)
                    <a href="{{ $social['url'] }}"
                        @if (empty($social['email'])) target="_blank" rel="noopener noreferrer" @endif
                        aria-label="{{ $social['name'] }}@if (empty($social['email'])) — @lang('shop::home.opens-new-tab')@endif"
                        title="{{ $social['name'] }}@if (empty($social['email'])) — @lang('shop::home.opens-new-tab')@endif"
                        data-social="{{ $social['icon'] }}">
                        @include('shop::components.icons.social', ['icon' => $social['icon']])
                    </a>
                @endforeach
            </nav>
        </div>
        <div class="louzir-footer-boutiques">
            <h3>@lang('shop::app.home.storefront.footer-stores')</h3>
            <div class="louzir-footer-store">
                <strong>@lang('shop::app.home.storefront.footer-sahloul-store')</strong>
                <p>@lang('shop::app.home.storefront.footer-sahloul-address')</p>
                <a href="https://www.google.com/maps?q=35.8382447,10.5943201" target="_blank" rel="noopener noreferrer">@lang('shop::app.home.storefront.footer-sahloul-directions')</a>
            </div>
            <div class="louzir-footer-store">
                <strong>@lang('shop::app.home.storefront.footer-jemmel-store')</strong>
                <p>@lang('shop::app.home.storefront.footer-jemmel-address')</p>
                <a href="https://maps.app.goo.gl/id3Bdi6seqrr5TLX9" target="_blank" rel="noopener noreferrer">@lang('shop::app.home.storefront.footer-jemmel-directions')</a>
            </div>
        </div>
        @foreach ($footerLinkSections as $footerLinkSection)
            <nav class="louzir-footer-links" v-pre>
                @foreach ($footerLinkSection as $link)
                    <a href="{{ \Webkul\Shop\Helpers\StorefrontUrl::normalize($link['url']) }}">{{ \Webkul\Shop\Helpers\StorefrontText::legacyDefault($link['title']) }}</a>
                @endforeach
            </nav>
        @endforeach
        <section class="louzir-footer-newsletter" aria-labelledby="footer-newsletter-title">
            <h3 id="footer-newsletter-title">@lang('shop::app.components.layouts.footer.subscribe-newsletter')</h3>
            <p>@lang('shop::app.components.layouts.footer.subscribe-stay-touch')</p>

            <v-footer-newsletter v-slot="{ subscribe, isSubmitting, failed }">
            <x-shop::form :action="route('shop.subscription.store')" @submit="subscribe">
                <x-shop::form.control-group>
                    <x-shop::form.control-group.label for="footer-newsletter-email">
                        @lang('shop::app.components.layouts.footer.email')
                    </x-shop::form.control-group.label>

                    <x-shop::form.control-group.control
                        type="email"
                        id="footer-newsletter-email"
                        name="email"
                        rules="required|email"
                        :value="old('email')"
                        :label="trans('shop::app.components.layouts.footer.email')"
                        :placeholder="trans('shop::app.components.layouts.footer.email')"
                        autocomplete="email"
                        aria-required="true"
                    />

                    <x-shop::form.control-group.error control-name="email" />
                </x-shop::form.control-group>

                <p v-if="failed" role="alert">@lang('shop::app.search.images.index.something-went-wrong')</p>

                <button type="submit" class="louzir-newsletter-submit" :disabled="isSubmitting" :aria-busy="isSubmitting">
                    @lang('shop::app.components.layouts.footer.subscribe')
                </button>
            </x-shop::form>
            </v-footer-newsletter>
        </section>
    </div>
    <div class="louzir-footer-bottom">
        {!! view_render_event('bagisto.shop.layout.footer.footer_text.before') !!}
        <p>
            @if (core()->getConfigData('general.content.footer.copyright_content'))
                {!! core()->getConfigData('general.content.footer.copyright_content') !!}
            @else
                @lang('shop::app.components.layouts.footer.footer-text', ['current_year' => date('Y')])
            @endif
        </p>
        @if (\Webkul\Shop\Helpers\MetaPixel::needsBanner())
            <button
                type="button"
                class="underline"
                onclick="window.dispatchEvent(new CustomEvent('louzir:cookie-preferences'))"
            >
                @lang('shop::meta-pixel.preferences')
            </button>
        @endif
        @if (\Webkul\Shop\Helpers\LouzirApp::installable())
            <button type="button" class="louzir-app-link underline" data-app-install>@lang('shop::louzir-app.install')</button>
        @endif
        @if (\Webkul\Shop\Helpers\LouzirApp::pushable())
            <button type="button" class="louzir-app-link underline" data-app-push>@lang('shop::louzir-app.push-on')</button>
        @endif
        {!! view_render_event('bagisto.shop.layout.footer.footer_text.after') !!}
    </div>
</footer>

{!! view_render_event('bagisto.shop.layout.footer.after') !!}

@pushOnce('scripts')
    <script type="module">
        app.component('v-footer-newsletter', {
            template: '<slot :subscribe="subscribe" :is-submitting="isSubmitting" :failed="failed"></slot>',

            data() {
                return { isSubmitting: false, failed: false };
            },

            methods: {
                async subscribe(values, { evt }) {
                    if (this.isSubmitting) return;

                    this.isSubmitting = true;
                    this.failed = false;

                    try {
                        const response = await fetch(@json(route('shop.subscription.csrf-token')), {
                            credentials: 'same-origin',
                            cache: 'no-store',
                            headers: { Accept: 'application/json' },
                        });

                        if (! response.ok) throw new Error('Session refresh failed');

                        const { token } = await response.json();
                        if (! token) throw new Error('Missing session token');

                        const form = evt.target;
                        form.elements.namedItem('_token').value = token;
                        HTMLFormElement.prototype.submit.call(form);
                    } catch {
                        this.failed = true;
                        this.isSubmitting = false;
                    }
                },
            },
        });
    </script>
@endPushOnce
