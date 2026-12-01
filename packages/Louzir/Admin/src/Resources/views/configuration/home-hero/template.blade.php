<script type="text/x-template" id="v-hero-image-template">
    <div class="hh-stack">
        <div class="hh-actions">
            <label class="hh-btn">
                @{{ url ? t['replace-image'] : t['choose-image'] }}
                <input type="file" class="sr-only" :accept="accept" :aria-label="label" @change="pick($event)">
            </label>
            <button v-if="pending || removed" type="button" class="hh-btn" @click="$emit('undo')">@{{ t['undo-image'] }}</button>
            <button v-else-if="custom" type="button" class="hh-btn is-bad" @click="$emit('remove')">@{{ restorable ? t['restore-image'] : t['delete-image'] }}</button>
        </div>
        <p class="hh-image-state" v-if="pending || removed || custom || restorable">@{{ pending ? t['new-image'] : removed ? t['removed-image'] : custom ? t['custom-image'] : t['default-image'] }}</p>
        <p class="hh-note">@{{ hint }}</p>
        <span v-if="problem" class="hh-error" role="alert">@{{ problem }}</span>
        <span v-for="message in errors" :key="message" class="hh-error" role="alert">@{{ message }}</span>
        <span v-if="warning" class="hh-warn" role="status">@{{ warning }}</span>
    </div>
</script>

<script type="text/x-template" id="v-home-hero-template">
    <div class="hh">
        <div class="hh-bar">
            <h1>@{{ t.title }}</h1>
            @if ($channels->count() > 1)
                <select style="width: auto" :aria-label="t.channel" @change="switchChannel($event)">
                    @foreach ($channels as $item)
                        <option value="{{ $item->code }}" @selected($item->code === $channel->code)>{{ $item->name }}</option>
                    @endforeach
                </select>
            @endif
            <span class="hh-state" :class="{ 'is-dirty': dirty }" role="status">@{{ dirty ? t.unsaved : t['up-to-date'] }}</span>
            <a class="hh-btn" href="{{ route('admin.configuration.index', ['slug' => 'general', 'slug2' => 'louzir_home', 'channel' => $channel->code]) }}">@{{ t.back }}</a>
            <a class="hh-btn" href="{{ route('shop.home.index') }}" target="_blank" rel="noopener">@{{ t['view-shop'] }}</a>
            <button v-if="dirty" type="button" class="hh-btn" :disabled="saving" @click="discard">@{{ t.discard }}</button>
            <button type="button" class="hh-btn is-main" :disabled="saving || !dirty" data-save @click="save">@{{ saving ? t.saving : t.save }}</button>
        </div>

        <p class="hh-lead">@{{ t.intro }}</p>

        <div v-if="failure || errorList.length" ref="alert" class="hh-alert" role="alert" tabindex="-1">
            <strong>@{{ failure || t['error-summary'] }}</strong>
            <ul v-if="errorList.length">
                <li v-for="item in errorList" :key="item.key"><button type="button" @click="reveal(item.key)">@{{ item.message }}</button></li>
            </ul>
        </div>

        <section class="hh-card">
            <div class="hh-tools" style="margin-bottom: 0">
                <h2>@{{ t.version }}</h2>
                <label class="hh-switch"><input type="checkbox" v-model="settings['hero-enabled']" true-value="1" false-value="0" role="switch"><span></span>@{{ t.visible }}</label>
            </div>
            <div class="hh-versions" role="radiogroup" :aria-label="t.version">
                <label class="hh-version" :class="{ 'is-on': settings['hero-version'] === 'carousel' }">
                    <input type="radio" name="hero-version" value="carousel" v-model="settings['hero-version']" @change="tab = 'carousel'">
                    <span class="hh-mock" style="display: block; background: #eceff2" aria-hidden="true">
                        <span v-if="firstSlide" class="hh-mock-photo"><img :src="imageUrl(firstSlide.image)" alt=""><span :dir="locale.direction">@{{ shown(firstSlide.title) }}</span></span>
                    </span>
                    <b>@{{ t['carousel-name'] }} <span v-if="saved === 'carousel'" class="hh-badge is-good">@{{ t.current }}</span></b>
                    <span class="hh-note">@{{ t['carousel-info'] }}</span>
                </label>
                <label class="hh-version" :class="{ 'is-on': settings['hero-version'] === 'wardrobe' }">
                    <input type="radio" name="hero-version" value="wardrobe" v-model="settings['hero-version']" @change="tab = 'wardrobe'">
                    <span class="hh-mock" style="display: block" :style="{ background: firstOutfit?.color ?? '#e9ddd3' }" aria-hidden="true">
                        <span class="hh-mock-serif" :dir="locale.direction" :style="{ color: ink(firstOutfit?.color ?? '#e9ddd3') }">@{{ shown('wardrobe-title') }}</span>
                        <img v-if="firstOutfit && outfitUrl(firstOutfit)" class="hh-mock-figure" :src="outfitUrl(firstOutfit)" alt="">
                        <svg v-else class="hh-mock-figure" viewBox="0 0 200 520" fill="#1a1614" opacity=".22"><path d="M84 8h32v22c0 8 34 10 42 24 10 18 0 60-12 92-6 18-6 32 2 52 12 30 18 60 10 96H42c-8-36-2-66 10-96 8-20 8-34 2-52C42 114 32 72 42 54c8-14 42-16 42-24zM97 294h6v190h-6zM56 484h88v10H56z" /></svg>
                        <span v-for="(spot, i) in [[14, 46], [76, 34], [80, 62], [8, 18]]" :key="i" class="hh-mock-dot" :style="{ left: spot[0] + '%', top: spot[1] + '%' }"><img v-if="mockThumbs[i]" :src="mockThumbs[i]" alt=""></span>
                    </span>
                    <b>@{{ t['wardrobe-name'] }} <span v-if="saved === 'wardrobe'" class="hh-badge is-good">@{{ t.current }}</span></b>
                    <span class="hh-note">@{{ t['wardrobe-info'] }}</span>
                    <span class="hh-badge" :class="readyCount ? 'is-good' : 'is-wait'" style="margin-top: 8px; white-space: normal">@{{ readyCount ? fill(t['ready-count'], { count: readyCount }) : t['not-ready'] }}</span>
                </label>
            </div>
            <span v-for="message in errorsFor('settings.hero-version')" :key="message" class="hh-error">@{{ message }}</span>
        </section>

        <div class="hh-tools">
            <div class="hh-tabs" role="tablist">
                <button v-for="name in ['carousel', 'wardrobe', 'texts']" :key="name" type="button" role="tab" :id="'hh-tab-' + name" :aria-selected="String(tab === name)" :aria-controls="'hh-panel-' + name" @click="tab = name">@{{ t['tab-' + name] }}</button>
            </div>
            <div class="hh-langs" role="group" :aria-label="t.language">
                <button v-for="item in state.locales" :key="item.code" type="button" :data-locale="item.code" :aria-pressed="String(lang === item.code)" @click="lang = item.code">@{{ item.name }}<i v-if="missing(item.code)" :title="t['missing-texts']"><span class="sr-only">@{{ t['missing-texts'] }}</span></i></button>
            </div>
        </div>
        <p class="hh-note" style="margin: -4px 0 14px">@{{ t['shared-hint'] }} @{{ t['text-hint'] }}</p>

        <!-- Photo carousel -->
        <div v-show="tab === 'carousel'" id="hh-panel-carousel" role="tabpanel" aria-labelledby="hh-tab-carousel">
            <section class="hh-card">
                <h3>@{{ t.playback }}</h3>
                <div class="hh-fields" style="align-items: end">
                    <label class="hh-switch"><input type="checkbox" v-model="settings['hero-autoplay']" true-value="1" false-value="0" role="switch"><span></span>@{{ labels['hero-autoplay'] }}</label>
                    <label class="hh-field"><span>@{{ labels['hero-interval'] }}</span><input type="number" min="3" max="30" v-model="settings['hero-interval']" data-key="settings.hero-interval" :aria-invalid="invalid('settings.hero-interval')"><span v-for="message in errorsFor('settings.hero-interval')" :key="message" class="hh-error">@{{ message }}</span></label>
                </div>
            </section>

            <draggable :list="order" :item-key="id => id" handle=".hh-drag" :animation="150">
                <template #item="{ element: id, index }">
                    <article class="hh-item" :class="{ 'is-off': settings[slides[id].enabled] !== '1', 'has-error': slideHasError(id) }" :data-slide="id">
                        <div class="hh-item-head">
                            <span class="hh-drag icon-drag" :title="t.drag" aria-hidden="true"></span>
                            <span class="hh-thumb"><img :src="imageUrl(slides[id].image)" alt=""></span>
                            <span class="hh-item-title"><span class="hh-note">@{{ fill(t.slide, { number: index + 1 }) }}</span><strong :dir="locale.direction" style="text-align: start">@{{ shown(slides[id].title) }}</strong></span>
                            <label class="hh-switch"><input type="checkbox" v-model="settings[slides[id].enabled]" true-value="1" false-value="0" role="switch"><span></span>@{{ settings[slides[id].enabled] === '1' ? t.enabled : t.disabled }}</label>
                            <span class="hh-actions">
                                <button type="button" class="hh-btn is-icon" :disabled="index === 0" :aria-label="t['move-up']" :title="t['move-up']" @click="move(order, index, -1)">↑</button>
                                <button type="button" class="hh-btn is-icon" :disabled="index === order.length - 1" :aria-label="t['move-down']" :title="t['move-down']" @click="move(order, index, 1)">↓</button>
                                <button type="button" class="hh-btn" :aria-expanded="String(opened === 'slide-' + id)" @click="toggle('slide-' + id)">@{{ opened === 'slide-' + id ? t.close : t.open }}</button>
                            </span>
                        </div>
                        <div v-if="opened === 'slide-' + id" class="hh-body">
                            <div class="hh-stack">
                                <div class="hh-screens" aria-hidden="true">
                                    <div class="hh-screen is-desktop">
                                        <img :src="imageUrl(slides[id].image)" alt="" :style="{ objectPosition: settings[slides[id].x] + '% ' + settings[slides[id].y] + '%' }">
                                        <div class="hh-screen-copy" :dir="locale.direction" :style="{ background: 'linear-gradient(90deg, rgba(0,0,0,' + settings[slides[id].overlay] / 100 + '), rgba(0,0,0,.32) 52%, rgba(0,0,0,.08))' }">
                                            <small>@{{ shown(slides[id].kicker) }}</small><b>@{{ shown(slides[id].title) }}</b><i>@{{ slides[id].tagline.map(shown).join(' ') }}</i><span>@{{ shown(slides[id].description) }}</span><u>@{{ shown(slides[id].button) }}</u>
                                        </div>
                                    </div>
                                    <div class="hh-screen is-mobile">
                                        <img :src="imageUrl(slides[id].image)" alt="" :style="{ objectPosition: settings[slides[id].mobile] + '% ' + settings[slides[id].y] + '%' }">
                                        <div class="hh-screen-copy" :dir="locale.direction"><small>@{{ shown(slides[id].kicker) }}</small><b>@{{ shown(slides[id].title) }}</b><i>@{{ slides[id].tagline.map(shown).join(' ') }}</i><span>@{{ shown(slides[id].description) }}</span><u>@{{ shown(slides[id].button) }}</u></div>
                                    </div>
                                </div>
                                <v-hero-image :t="t" :label="t.image" :hint="fill(t['slide-image-hint'], { size: size(limits.file) })" accept="image/jpeg,image/png,image/webp" :limit="limits.file" :min-width="1600"
                                    :url="imageUrl(slides[id].image)" :custom="state.images[slides[id].image].custom" :restorable="true" :pending="!!files['images.' + slides[id].image]" :removed="!!removed[slides[id].image]" :errors="errorsFor('images.' + slides[id].image)"
                                    @pick="setFile('images.' + slides[id].image, $event); delete removed[slides[id].image]" @undo="undoImage('images.' + slides[id].image); delete removed[slides[id].image]" @remove="removed[slides[id].image] = true"></v-hero-image>
                                <div>
                                    <h3>@{{ t.framing }}</h3>
                                    <label v-for="key in ['x', 'y', 'mobile', 'overlay']" :key="key" class="hh-field" style="margin-bottom: 8px"><span>@{{ labels[slides[id][key]] }} <em>@{{ settings[slides[id][key]] }} %</em></span><input type="range" min="0" :max="key === 'overlay' ? 90 : 100" v-model="settings[slides[id][key]]"></label>
                                </div>
                            </div>
                            <div class="hh-stack">
                                <label v-for="name in slideTexts(id)" :key="name" class="hh-field"><span>@{{ labels[name] }}</span>
                                    <textarea v-if="name === slides[id].description" v-model="texts[lang][name]" :dir="locale.direction" :placeholder="state.defaults[lang][name]" :data-key="'texts.' + lang + '.' + name" :aria-invalid="invalid('texts.' + lang + '.' + name)"></textarea>
                                    <input v-else type="text" v-model="texts[lang][name]" :dir="locale.direction" :placeholder="state.defaults[lang][name]" :data-key="'texts.' + lang + '.' + name" :aria-invalid="invalid('texts.' + lang + '.' + name)">
                                    <span v-for="message in errorsFor('texts.' + lang + '.' + name)" :key="message" class="hh-error">@{{ message }}</span>
                                </label>
                                <label class="hh-field"><span>@{{ labels[slides[id].url] }}</span><input type="text" dir="ltr" v-model="settings[slides[id].url]" :data-key="'settings.' + slides[id].url" :aria-invalid="invalid('settings.' + slides[id].url)"><span v-for="message in errorsFor('settings.' + slides[id].url)" :key="message" class="hh-error">@{{ message }}</span></label>
                            </div>
                        </div>
                    </article>
                </template>
            </draggable>
        </div>

        <!-- Wardrobe -->
        <div v-show="tab === 'wardrobe'" id="hh-panel-wardrobe" role="tabpanel" aria-labelledby="hh-tab-wardrobe">
            <section class="hh-card">
                <h3>@{{ t.rotation }}</h3>
                <div class="hh-fields">
                    <label v-for="name in ['wardrobe-title', 'wardrobe-kicker', 'wardrobe-intro']" :key="name" class="hh-field"><span>@{{ labels[name] }}</span><input type="text" v-model="texts[lang][name]" :dir="locale.direction" :placeholder="state.defaults[lang][name]" :data-key="'texts.' + lang + '.' + name"><span v-for="message in errorsFor('texts.' + lang + '.' + name)" :key="message" class="hh-error">@{{ message }}</span></label>
                    <label class="hh-field"><span>@{{ labels['wardrobe-speed'] }}</span><input type="number" min="30" max="180" v-model="settings['wardrobe-speed']" data-key="settings.wardrobe-speed" :aria-invalid="invalid('settings.wardrobe-speed')"><span v-for="message in errorsFor('settings.wardrobe-speed')" :key="message" class="hh-error">@{{ message }}</span></label>
                    <label class="hh-switch" style="align-self: end; min-height: 40px"><input type="checkbox" v-model="settings['wardrobe-autorotate']" true-value="1" false-value="0" role="switch"><span></span>@{{ labels['wardrobe-autorotate'] }}</label>
                </div>
            </section>

            <section class="hh-card" style="display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 18px; align-items: center" data-key="intro_image">
                <span class="hh-thumb is-portrait" style="width: 92px; height: 130px"><img v-if="introUrl" :src="introUrl" alt=""></span>
                <div>
                    <h3>@{{ t['intro-image'] }}</h3>
                    <p class="hh-note" style="margin-bottom: 10px">@{{ t['intro-image-hint'] }}</p>
                    <v-hero-image :t="t" :label="t['intro-image']" :hint="fill(t['photo-hint'], { size: size(limits.file) })" accept="image/png,image/webp" :limit="limits.file" :portrait="true"
                        :url="introUrl" :custom="!!state.intro_url" :pending="!!files.intro_image" :removed="introRemoved" :errors="errorsFor('intro_image')"
                        @pick="setFile('intro_image', $event); introRemoved = false" @undo="undoImage('intro_image'); introRemoved = false" @remove="introRemoved = true"></v-hero-image>
                </div>
            </section>

            <div class="hh-tools">
                <h2 style="font-size: 15px; font-weight: 700">@{{ t.outfits }} <span class="hh-badge">@{{ outfits.length }} / {{ \Webkul\Shop\Helpers\Wardrobe::MAX_OUTFITS }}</span></h2>
                <button v-if="outfits.length" type="button" class="hh-btn is-main" :disabled="outfits.length >= maxOutfits" data-add-outfit @click="addOutfit">@{{ t['add-outfit'] }}</button>
            </div>
            <p v-if="outfits.length >= maxOutfits" class="hh-note" style="margin-bottom: 12px">@{{ fill(t['outfit-limit'], { max: maxOutfits }) }}</p>

            <div v-if="!outfits.length" class="hh-empty">
                <h3>@{{ t['empty-title'] }}</h3>
                <p>@{{ t['empty-text'] }}</p>
                <button type="button" class="hh-btn is-main" data-add-outfit @click="addOutfit">@{{ t['add-outfit'] }}</button>
            </div>

            <draggable :list="outfits" item-key="id" handle=".hh-drag" :animation="150">
                <template #item="{ element: outfit, index }">
                    <article class="hh-item" :class="{ 'is-off': !outfit.enabled, 'has-error': hasError('outfits.' + index + '.') || hasError('outfit_images.' + outfit.id) }" :data-outfit="outfit.id">
                        <div class="hh-item-head">
                            <span class="hh-drag icon-drag" :title="t.drag" aria-hidden="true"></span>
                            <span class="hh-thumb is-portrait" :style="{ background: outfit.color }"><img v-if="outfitUrl(outfit)" :src="outfitUrl(outfit)" alt=""></span>
                            <span class="hh-item-title"><strong :dir="locale.direction" style="text-align: start">@{{ outfitName(outfit) }}</strong>
                                <span class="hh-note"><span class="hh-badge" :class="todo(outfit).length ? 'is-wait' : 'is-good'">@{{ todo(outfit).length ? t.incomplete : t.ready }}</span> <template v-if="todo(outfit).length">@{{ todo(outfit).map(key => t.todo[key]).join(', ') }}</template></span>
                            </span>
                            <label class="hh-switch"><input type="checkbox" v-model="outfit.enabled" role="switch"><span></span>@{{ outfit.enabled ? t.enabled : t.disabled }}</label>
                            <span class="hh-actions">
                                <button type="button" class="hh-btn is-icon" :disabled="index === 0" :aria-label="t['move-up']" :title="t['move-up']" @click="move(outfits, index, -1)">↑</button>
                                <button type="button" class="hh-btn is-icon" :disabled="index === outfits.length - 1" :aria-label="t['move-down']" :title="t['move-down']" @click="move(outfits, index, 1)">↓</button>
                                <button type="button" class="hh-btn" :aria-expanded="String(opened === outfit.id)" @click="toggle(outfit.id)">@{{ opened === outfit.id ? t.close : t.open }}</button>
                            </span>
                        </div>

                        <div v-if="opened === outfit.id" class="hh-body">
                            <div class="hh-stack">
                                <h3>@{{ t.photo }}</h3>
                                <div class="hh-photo" :style="{ background: outfit.color }" :data-key="'outfits.' + index + '.image'">
                                    <div v-if="outfitUrl(outfit)" class="hh-photo-box" :class="{ 'is-plain': !outfit.pieces.length }" data-photo @pointerdown.prevent="placeAt($event, outfit)">
                                        <img :src="outfitUrl(outfit)" :alt="outfitName(outfit)" draggable="false">
                                        <button v-for="(piece, p) in outfit.pieces" :key="piece.product_id" type="button" class="hh-mark" :class="{ 'is-on': p === activePiece }" :style="{ left: piece.x + '%', top: piece.y + '%' }"
                                            :aria-label="fill(t.place, { name: productName(piece) })" @pointerdown.stop.prevent="dragMark($event, outfit, p)" @focus="activePiece = p" @keydown="nudge($event, piece)">@{{ p + 1 }}</button>
                                    </div>
                                    <div v-else class="hh-photo-empty" :style="{ color: ink(outfit.color) }">
                                        <svg viewBox="0 0 200 520" fill="currentColor" aria-hidden="true"><path d="M84 8h32v22c0 8 34 10 42 24 10 18 0 60-12 92-6 18-6 32 2 52 12 30 18 60 10 96H42c-8-36-2-66 10-96 8-20 8-34 2-52C42 114 32 72 42 54c8-14 42-16 42-24zM97 294h6v190h-6zM56 484h88v10H56z" /></svg>
                                        <span>@{{ t['photo-empty'] }}</span>
                                    </div>
                                </div>
                                <p v-if="outfitUrl(outfit) && outfit.pieces.length" class="hh-note">@{{ t['place-hint'] }}</p>
                                <v-hero-image :t="t" :label="t.photo" :hint="fill(t['photo-hint'], { size: size(limits.file) })" accept="image/png,image/webp" :limit="limits.file" :portrait="true"
                                    :url="outfitUrl(outfit)" :custom="!!outfit.image_url" :pending="!!files['outfit_images.' + outfit.id]" :removed="!!outfit.remove_image" :errors="errorsFor('outfits.' + index + '.image').concat(errorsFor('outfit_images.' + outfit.id))"
                                    @pick="setFile('outfit_images.' + outfit.id, $event); outfit.remove_image = false" @undo="undoImage('outfit_images.' + outfit.id); outfit.remove_image = false" @remove="outfit.remove_image = true"></v-hero-image>
                            </div>

                            <div class="hh-stack">
                                <label class="hh-field"><span>@{{ t.name }} <em>@{{ locale.name }}</em></span><input type="text" maxlength="60" v-model="outfit.name[lang]" :dir="locale.direction" :data-key="'outfits.' + index + '.name.' + lang" :aria-invalid="invalid('outfits.' + index + '.name.' + lang)"><span v-for="message in errorsFor('outfits.' + index + '.name.' + lang)" :key="message" class="hh-error">@{{ message }}</span></label>
                                <label class="hh-field"><span>@{{ t.phrase }} <em>@{{ locale.name }}</em></span><textarea maxlength="180" v-model="outfit.phrase[lang]" :dir="locale.direction" :data-key="'outfits.' + index + '.phrase.' + lang"></textarea><span v-for="message in errorsFor('outfits.' + index + '.phrase.' + lang)" :key="message" class="hh-error">@{{ message }}</span></label>
                                <div class="hh-field"><span>@{{ t.color }}</span>
                                    <span class="hh-actions"><input type="color" v-model="outfit.color" :aria-label="t.color"><input type="text" dir="ltr" style="width: 110px" maxlength="7" v-model="outfit.color" :aria-label="t.color" :data-key="'outfits.' + index + '.color'" :aria-invalid="invalid('outfits.' + index + '.color')"></span>
                                    <span v-for="message in errorsFor('outfits.' + index + '.color')" :key="message" class="hh-error">@{{ message }}</span>
                                </div>

                                <div :data-key="'outfits.' + index + '.pieces'" tabindex="-1">
                                    <h3 style="margin-bottom: 2px">@{{ t.pieces }} <span class="hh-badge">@{{ outfit.pieces.length }} / @{{ maxPieces }}</span></h3>
                                    <p class="hh-note" style="margin-bottom: 10px">@{{ t['pieces-hint'] }}</p>
                                    <div v-for="(piece, p) in outfit.pieces" :key="piece.product_id" class="hh-piece" :class="{ 'is-on': p === activePiece }" :data-piece="piece.product_id">
                                        <span class="hh-piece-number">@{{ p + 1 }}</span>
                                        <img v-if="products[piece.product_id]?.thumb" class="hh-piece-img" :src="products[piece.product_id].thumb" alt=""><span v-else class="hh-piece-img"></span>
                                        <button type="button" class="hh-piece-text" :aria-pressed="String(p === activePiece)" @click="activePiece = p"><strong>@{{ productName(piece) }}</strong>
                                            <span class="hh-note">@{{ products[piece.product_id]?.price }}</span>
                                            <span :class="['simple', 'options'].includes(mode(piece)) ? 'hh-note' : 'hh-warn'" style="display: block">@{{ t['mode-' + mode(piece)] }}</span>
                                        </button>
                                        <span class="hh-actions">
                                            <button type="button" class="hh-btn is-icon" :disabled="p === 0" :aria-label="t['move-up']" :title="t['move-up']" @click="move(outfit.pieces, p, -1); activePiece = p - 1">↑</button>
                                            <button type="button" class="hh-btn is-icon is-bad" :aria-label="t['remove-piece']" :title="t['remove-piece']" @click="outfit.pieces.splice(p, 1); activePiece = 0">✕</button>
                                        </span>
                                    </div>
                                    <span v-for="message in errorsFor('outfits.' + index + '.pieces')" :key="message" class="hh-error">@{{ message }}</span>
                                    <div v-if="outfit.pieces.length < maxPieces" style="margin-top: 12px">
                                        <input type="search" v-model="search" :placeholder="t['search-product']" :aria-label="t['search-product']" @input="searchProducts" @focus="searchProducts">
                                        <div v-if="results" class="hh-results">
                                            <p v-if="searchFailed || !results.length" class="hh-note" style="padding: 10px" role="status">@{{ searchFailed ? t['search-error'] : t['search-empty'] }}</p>
                                            <button v-for="product in results" :key="product.id" type="button" :disabled="outfit.pieces.some(piece => piece.product_id === product.id)" :data-result="product.id" @click="addPiece(outfit, product)">
                                                <img v-if="product.thumb" :src="product.thumb" alt=""><span v-else></span>
                                                <span><strong>@{{ product.name }}</strong><span class="hh-note" style="display: block">@{{ product.sku }} · @{{ product.price }} · @{{ t['mode-' + product.mode] }}</span></span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <button type="button" class="hh-btn is-bad" @click="deleteOutfit(index)">@{{ t['delete-outfit'] }}</button>
                            </div>
                        </div>
                    </article>
                </template>
            </draggable>
        </div>

        <!-- Buttons and strip under the hero -->
        <div v-show="tab === 'texts'" id="hh-panel-texts" role="tabpanel" aria-labelledby="hh-tab-texts">
            <section class="hh-card">
                <div class="hh-fields">
                    <label v-for="name in ['hero-stores', 'official-socials', 'arrival', 'soft-fabrics', 'edition']" :key="name" class="hh-field"><span>@{{ labels[name] }}</span><input type="text" v-model="texts[lang][name]" :dir="locale.direction" :placeholder="state.defaults[lang][name]" :data-key="'texts.' + lang + '.' + name"><span v-for="message in errorsFor('texts.' + lang + '.' + name)" :key="message" class="hh-error">@{{ message }}</span></label>
                    <label class="hh-field"><span>@{{ labels['hero-stores-url'] }}</span><input type="text" dir="ltr" v-model="settings['hero-stores-url']" data-key="settings.hero-stores-url" :aria-invalid="invalid('settings.hero-stores-url')"><span v-for="message in errorsFor('settings.hero-stores-url')" :key="message" class="hh-error">@{{ message }}</span></label>
                </div>
            </section>
        </div>
    </div>
</script>
