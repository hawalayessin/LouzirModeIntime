@php
    $outfits = $wardrobe['outfits'];
    $total = count($outfits);
    $first = $outfits[0];
    $isRtl = core()->getCurrentLocale()->direction === 'rtl';
@endphp

<section class="louzir-wardrobe" role="region" aria-roledescription="carousel" tabindex="0"
    aria-label="@lang('shop::home.wardrobe-label')"
    data-src="{{ route('shop.api.home.wardrobe') }}"
    data-cart="{{ route('shop.api.checkout.cart.store') }}"
    data-autorotate="{{ $homeContent->value('wardrobe-autorotate') }}"
    data-speed="{{ $homeContent->value('wardrobe-speed') }}"
    data-messages="{{ json_encode(collect(['from', 'option', 'option-for', 'view', 'unavailable', 'see-options', 'total', 'total-partial', 'add', 'add-partial', 'adding', 'added', 'not-added', 'select-first', 'none', 'load-error'])->mapWithKeys(fn ($key) => [$key => trans('shop::home.wardrobe-'.$key)])) }}"
    style="--wardrobe-color: {{ $first['color'] }}; --wardrobe-ink: {{ $first['ink'] }}" v-pre>

    <h1 class="louzir-wardrobe-title">{{ $homeContent->value('wardrobe-title') }}</h1>

    <div class="louzir-wardrobe-stage" data-intro="{{ $wardrobe['intro'] ? 1 : 0 }}">
        <span class="louzir-wardrobe-floor" aria-hidden="true"></span>

        @if ($wardrobe['intro'])
            <div class="louzir-wear louzir-wear-intro is-active">
                <img src="{{ $wardrobe['intro'] }}" alt="" fetchpriority="high" decoding="async" draggable="false">
            </div>
        @endif

        @foreach ($outfits as $outfit)
            <div class="louzir-wear {{ $loop->first && ! $wardrobe['intro'] ? 'is-active' : '' }}" data-wear="{{ $loop->index }}" @if (! $loop->first || $wardrobe['intro']) aria-hidden="true" @endif>
                <img @if ($loop->first && ! $wardrobe['intro']) src="{{ $outfit['image'] }}" fetchpriority="high" @else data-src="{{ $outfit['image'] }}" @endif
                    alt="{{ $outfit['name'] }}" decoding="async" draggable="false">
                <svg class="louzir-wear-form" viewBox="0 0 200 520" aria-hidden="true" focusable="false">
                    <path d="M84 8h32v22c0 8 34 10 42 24 10 18 0 60-12 92-6 18-6 32 2 52 12 30 18 60 10 96H42c-8-36-2-66 10-96 8-20 8-34 2-52C42 114 32 72 42 54c8-14 42-16 42-24z" />
                    <path d="M97 294h6v190h-6zM56 484h88v10H56z" />
                </svg>
                @foreach ($outfit['pieces'] as $piece)
                    <span class="louzir-wear-spot" data-spot="{{ $piece['product_id'] }}" style="left: {{ $piece['x'] }}%; top: {{ $piece['y'] }}%" aria-hidden="true"></span>
                @endforeach
            </div>
        @endforeach

        <span class="louzir-wardrobe-ring" aria-hidden="true" hidden></span>
        <ul class="louzir-wardrobe-orbit" hidden>
            @foreach ($outfits as $outfit)
                <li>
                    <button type="button" class="louzir-outfit-card" data-index="{{ $loop->index }}" data-color="{{ $outfit['color'] }}" data-ink="{{ $outfit['ink'] }}"
                        aria-label="@lang('shop::home.wardrobe-choose', ['name' => $outfit['name']])" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">
                        <span class="louzir-outfit-figure"><img src="{{ $outfit['image'] }}" alt="" loading="lazy" decoding="async" draggable="false"></span>
                        <span class="louzir-outfit-name" dir="auto">{{ $outfit['name'] }}</span>
                    </button>
                </li>
            @endforeach
        </ul>
    </div>

    <div class="louzir-wardrobe-looks">
        @if ($wardrobe['intro'])
            <article class="louzir-look louzir-look-intro" data-look="-1" hidden>
                <div class="louzir-look-copy">
                    <span class="louzir-kicker">{{ $homeContent->value('wardrobe-kicker') }}</span>
                    <p class="louzir-look-phrase">{{ $homeContent->value('wardrobe-intro') }}</p>
                </div>
            </article>
        @endif

        @foreach ($outfits as $outfit)
            <article class="louzir-look" data-look="{{ $loop->index }}" @if (! $loop->first) hidden @endif aria-labelledby="louzir-look-{{ $outfit['id'] }}">
                <div class="louzir-look-copy">
                    <span class="louzir-kicker">{{ $homeContent->value('wardrobe-kicker') }}</span>
                    <span class="louzir-look-count">@lang('shop::home.wardrobe-count', ['current' => $loop->iteration, 'total' => $total])</span>
                    <h2 dir="auto" id="louzir-look-{{ $outfit['id'] }}">{{ $outfit['name'] }}</h2>
                    @if ($outfit['phrase'])
                        <p class="louzir-look-phrase" dir="auto">{{ $outfit['phrase'] }}</p>
                    @endif
                </div>
                <div class="louzir-look-buy">
                    <h3>@lang('shop::home.wardrobe-pieces')</h3>
                    <ul class="louzir-look-pieces">
                        @foreach ($outfit['pieces'] as $piece)
                            <li data-product="{{ $piece['product_id'] }}" data-name="{{ $piece['name'] }}">
                                <a href="{{ $piece['url'] }}" class="louzir-piece-image" tabindex="-1" aria-hidden="true">@if ($piece['thumb'])<img src="{{ $piece['thumb'] }}" alt="" loading="lazy" decoding="async">@endif</a>
                                <div>
                                    <a href="{{ $piece['url'] }}">{{ $piece['name'] }}</a>
                                    <span class="louzir-piece-price" data-price></span>
                                    <span class="louzir-piece-note" data-note></span>
                                    <select data-options hidden aria-label="@lang('shop::home.wardrobe-option-for', ['name' => $piece['name']])"></select>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="louzir-look-checkout">
                    <p class="louzir-look-total" data-total hidden><span></span><strong></strong></p>
                    <p class="louzir-look-status" data-status role="status"></p>
                    <div class="louzir-look-actions" hidden>
                        <button type="button" class="louzir-wardrobe-button is-primary" data-add disabled>@lang('shop::home.wardrobe-add')</button>
                        @if ($total > 1)
                            <button type="button" class="louzir-wardrobe-button" data-next>@lang('shop::home.wardrobe-next')
                                <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $isRtl ? 'M19 12H5m6-6-6 6 6 6' : 'M5 12h14m-6-6 6 6-6 6' }}" /></svg>
                            </button>
                        @endif
                    </div>
                </div>
            </article>
        @endforeach
    </div>

    @if ($total > 1)
        <button type="button" class="louzir-wardrobe-toggle" data-toggle hidden aria-pressed="false"
            aria-label="@lang('shop::home.wardrobe-pause')" data-pause-label="@lang('shop::home.wardrobe-pause')" data-resume-label="@lang('shop::home.wardrobe-resume')"><span aria-hidden="true">Ⅱ</span></button>
    @endif
</section>

<div class="louzir-shell louzir-edition" v-pre>
    <div><span>{{ $homeContent->value('arrival') }}</span><p>{{ $homeContent->value('soft-fabrics') }}</p></div>
    <strong>{{ $homeContent->value('edition') }}</strong>
</div>
