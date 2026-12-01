@php
    $labels = collect(\Webkul\Shop\Helpers\HomeContent::heroFields())
        ->flatMap(fn ($fields) => array_keys($fields))
        ->mapWithKeys(fn ($name) => [$name => trans('admin::louzir-home.fields.'.$name)]);
    $editor = [
        'state' => $state,
        'limits' => $limits,
        'labels' => $labels,
        'texts' => trans('admin::home-hero'),
        'channel' => $channel->code,
        'maxOutfits' => \Webkul\Shop\Helpers\Wardrobe::MAX_OUTFITS,
        'maxPieces' => \Webkul\Shop\Helpers\Wardrobe::MAX_PIECES,
        'minPieces' => \Webkul\Shop\Helpers\Wardrobe::MIN_PIECES,
        'color' => \Webkul\Shop\Helpers\Wardrobe::COLOR,
        'urls' => [
            'save' => route('admin.configuration.home_hero.update'),
            'edit' => route('admin.configuration.home_hero.edit'),
            'products' => route('admin.configuration.home_hero.products'),
        ],
    ];
@endphp

<script type="module">
    const editor = {{ \Illuminate\Support\Js::from($editor) }};
    const copy = value => JSON.parse(JSON.stringify(value));
    const fill = (text, values) => Object.entries(values).reduce((result, [name, value]) => result.replace(':' + name, () => value), text);
    const units = document.documentElement.lang === 'fr' ? ['Mo', 'Ko'] : ['MB', 'KB'];
    const size = bytes => bytes >= 1048576 ? (bytes / 1048576).toFixed(bytes % 1048576 ? 1 : 0) + ' ' + units[0] : Math.round(bytes / 1024) + ' ' + units[1];

    app.component('v-hero-image', {
        template: '#v-hero-image-template',
        props: { t: Object, label: String, hint: String, accept: String, limit: Number, minWidth: { type: Number, default: 0 }, portrait: Boolean, url: String, custom: Boolean, restorable: Boolean, pending: Boolean, removed: Boolean, errors: { type: Array, default: () => [] } },
        emits: ['pick', 'undo', 'remove'],
        data: () => ({ problem: '', warning: '' }),
        watch: { pending(value) { if (!value) this.warning = this.problem = ''; } },
        methods: {
            async pick(event) {
                const file = event.target.files[0];
                event.target.value = '';
                if (!file) return;
                this.problem = this.warning = '';
                if (!this.accept.split(',').includes(file.type)) {
                    this.problem = fill(this.t['file-type'], { types: this.accept.replaceAll('image/', '').replaceAll(',', ', ').toUpperCase() });
                    return;
                }
                if (file.size > this.limit) {
                    this.problem = fill(this.t['file-size'], { size: size(file.size), max: size(this.limit) });
                    return;
                }
                const bitmap = await createImageBitmap(file).catch(() => null);
                if (!bitmap) { this.problem = fill(this.t['file-type'], { types: this.accept.replaceAll('image/', '').replaceAll(',', ', ').toUpperCase() }); return; }
                if (this.portrait && (bitmap.height < 600 || bitmap.height < bitmap.width * 1.2)) { this.problem = this.t['file-portrait']; return; }
                if (bitmap.width < this.minWidth) this.warning = fill(this.t['warn-small'], { width: bitmap.width, height: bitmap.height });
                if (this.portrait && this.isOpaque(bitmap)) this.warning = this.t['warn-opaque'];
                this.$emit('pick', file);
            },
            /** A cut-out figure leaves the upper corners transparent. */
            isOpaque(bitmap) {
                const canvas = Object.assign(document.createElement('canvas'), { width: 20, height: 20 });
                const context = canvas.getContext('2d');
                context.drawImage(bitmap, 0, 0, 20, 20);
                return [[0, 0], [19, 0]].every(([x, y]) => context.getImageData(x, y, 1, 1).data[3] > 250);
            },
        },
    });

    app.component('v-home-hero', {
        template: '#v-home-hero-template',

        data() {
            return Object.assign({
                t: editor.texts,
                labels: editor.labels,
                limits: editor.limits,
                maxOutfits: editor.maxOutfits,
                maxPieces: editor.maxPieces,
                lang: editor.state.locales[0].code,
                opened: null,
                activePiece: 0,
                saving: false,
                leaving: false,
                errors: {},
                failure: '',
                search: '',
                results: null,
                searchFailed: false,
                searchTimer: null,
                slides: {
                    1: { image: 'image-1', enabled: 'hero-slide-1-enabled', x: 'hero-position-x', y: 'hero-position-y', mobile: 'hero-mobile-x', overlay: 'hero-overlay', kicker: 'hero-kicker', title: 'hero-brand-title', tagline: ['hero-title-start', 'hero-title-emphasis'], description: 'hero-description', button: 'hero-discover', alt: 'hero-image-alt', url: 'hero-discover-url' },
                    ...Object.fromEntries([2, 3].map(id => [id, Object.assign(Object.fromEntries(['image', 'enabled', 'overlay', 'kicker', 'title', 'description', 'button', 'alt', 'url'].map(key => [key, `hero-${id}-${key}`])), { x: `hero-${id}-position-x`, y: `hero-${id}-position-y`, mobile: `hero-${id}-mobile-x`, tagline: [`hero-${id}-tagline`] })])),
                },
            }, this.fresh(editor.state), { tab: editor.state.settings['hero-version'] });
        },

        computed: {
            locale() { return this.state.locales.find(item => item.code === this.lang); },
            dirty() { return this.snapshot() !== this.baseline || Object.keys(this.files).length > 0; },
            saved() { return this.state.settings['hero-version']; },
            firstSlide() { return this.slides[this.order.find(id => this.settings[this.slides[id].enabled] === '1') ?? 1]; },
            firstOutfit() { return this.outfits.find(outfit => outfit.enabled) ?? this.outfits[0]; },
            mockThumbs() { return this.outfits.flatMap(outfit => outfit.pieces).map(piece => this.products[piece.product_id]?.thumb).filter(Boolean); },
            readyCount() { return this.outfits.filter(outfit => outfit.enabled && !this.todo(outfit).length).length; },
            introUrl() { return this.introRemoved ? null : this.previews.intro_image ?? this.state.intro_url; },
            errorList() { return Object.entries(this.errors).flatMap(([key, messages]) => messages.map(message => ({ key, message: this.errorPlace(key) + message }))); },
        },

        mounted() {
            window.addEventListener('beforeunload', this.warn);
            document.addEventListener('click', this.guardLinks, true);
        },

        beforeUnmount() {
            window.removeEventListener('beforeunload', this.warn);
            document.removeEventListener('click', this.guardLinks, true);
        },

        methods: {
            fill,
            size,

            fresh(state) {
                const draft = {
                    state,
                    settings: copy(state.settings),
                    texts: copy(state.texts),
                    order: state.settings['hero-order'].split(',').map(Number),
                    outfits: copy(state.outfits).map(outfit => ({ ...outfit, remove_image: false })),
                    products: copy(state.products),
                    files: {},
                    previews: {},
                    removed: {},
                    introRemoved: false,
                };
                draft.baseline = this.serialize(draft);
                return draft;
            },
            serialize({ settings, texts, order, outfits, removed, introRemoved }) {
                const trimmed = value => Object.fromEntries(Object.entries(value).filter(([, text]) => text).sort());
                return JSON.stringify([
                    Object.fromEntries(Object.entries(settings).map(([key, value]) => [key, String(value)])), Object.values(texts).map(trimmed), order,
                    outfits.map(outfit => [outfit.id, outfit.enabled, outfit.color.toLowerCase(), trimmed(outfit.name), trimmed(outfit.phrase), outfit.pieces, outfit.remove_image]),
                    Object.keys(removed).sort(), introRemoved,
                ]);
            },
            snapshot() { return this.serialize(this); },

            // ---------------------------------------------------------- shared helpers
            shown(name) { return this.texts[this.lang][name] || this.state.defaults[this.lang][name]; },
            move(list, index, step) { const [item] = list.splice(index, 1); list.splice(index + step, 0, item); },
            toggle(id) { this.opened = this.opened === id ? null : id; this.activePiece = 0; this.search = ''; this.results = null; },
            ink(color) {
                if (!/^#[0-9a-f]{6}$/i.test(color)) return '#1a1614';
                const [r, g, b] = [1, 3, 5].map(i => parseInt(color.slice(i, i + 2), 16) / 255).map(v => v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4);
                const luminance = .2126 * r + .7152 * g + .0722 * b;
                return (luminance + .05) / .0595 >= 1.05 / (luminance + .05) ? '#1a1614' : '#ffffff';
            },
            missing(code) { return this.outfits.some(outfit => outfit.enabled && !outfit.name[code]?.trim()); },

            // ---------------------------------------------------------- images
            setFile(key, file) {
                this.undoImage(key);
                this.files[key] = file;
                this.previews[key] = URL.createObjectURL(file);
                this.clearErrors(key);
            },
            undoImage(key) {
                if (this.previews[key]) URL.revokeObjectURL(this.previews[key]);
                delete this.previews[key];
                delete this.files[key];
            },
            imageUrl(name) { return this.previews['images.' + name] ?? (this.removed[name] ? this.state.images[name].default : this.state.images[name].url); },
            outfitUrl(outfit) { return this.previews['outfit_images.' + outfit.id] ?? (outfit.remove_image ? null : outfit.image_url); },

            // ---------------------------------------------------------- slides
            slideTexts(id) { const slide = this.slides[id]; return [slide.kicker, slide.title, ...slide.tagline, slide.description, slide.button, slide.alt]; },
            slideHasError(id) { const slide = this.slides[id]; return this.hasError('images.' + slide.image) || Object.keys(this.errors).some(key => [...this.slideTexts(id), slide.url].includes(key.split('.').pop())); },

            // ---------------------------------------------------------- outfits
            addOutfit() {
                const id = Array.from(crypto.getRandomValues(new Uint8Array(8)), byte => byte.toString(16).padStart(2, '0')).join('');
                const empty = () => Object.fromEntries(this.state.locales.map(item => [item.code, '']));
                this.outfits.push({ id, enabled: false, color: editor.color, name: empty(), phrase: empty(), pieces: [], image_url: null, remove_image: false });
                this.toggle(id);
                this.$nextTick(() => this.$el.querySelector(`[data-outfit="${id}"]`)?.scrollIntoView({ block: 'center' }));
            },
            deleteOutfit(index) {
                this.$emitter.emit('open-confirm-modal', { message: this.t['delete-outfit-confirm'], agree: () => {
                    this.undoImage('outfit_images.' + this.outfits[index].id);
                    this.outfits.splice(index, 1);
                    this.errors = {};
                } });
            },
            outfitName(outfit) { return outfit.name[this.lang]?.trim() || Object.values(outfit.name).find(name => name?.trim()) || this.t['new-outfit']; },
            mode(piece) { return this.products[piece.product_id]?.mode ?? 'unpublished'; },
            productName(piece) { return this.products[piece.product_id]?.name ?? '#' + piece.product_id; },
            todo(outfit) {
                return Object.entries({
                    name: outfit.name[this.state.locales[0].code]?.trim(),
                    image: this.outfitUrl(outfit),
                    pieces: outfit.pieces.length >= editor.minPieces,
                    published: !outfit.pieces.length || outfit.pieces.some(piece => this.mode(piece) !== 'unpublished'),
                }).filter(([, done]) => !done).map(([key]) => key);
            },
            searchProducts() {
                clearTimeout(this.searchTimer);
                this.searchTimer = setTimeout(() => {
                    const query = this.search;
                    this.$axios.get(editor.urls.products, { params: { query, channel: editor.channel } })
                        .then(response => { if (query === this.search) { this.results = response.data.data; this.searchFailed = false; } })
                        .catch(() => { this.results = []; this.searchFailed = true; });
                }, 250);
            },
            addPiece(outfit, product) {
                this.products[product.id] = product;
                outfit.pieces.push({ product_id: product.id, x: 50, y: [28, 52, 78][outfit.pieces.length] ?? 50 });
                this.activePiece = outfit.pieces.length - 1;
                this.search = '';
                this.results = null;
            },
            point(event, box) {
                const rect = box.getBoundingClientRect();
                const percent = value => Math.round(Math.max(0, Math.min(100, value)) * 10) / 10;
                return { x: percent((event.clientX - rect.left) / rect.width * 100), y: percent((event.clientY - rect.top) / rect.height * 100) };
            },
            placeAt(event, outfit) {
                const piece = outfit.pieces[this.activePiece];
                if (piece) Object.assign(piece, this.point(event, event.currentTarget));
            },
            dragMark(event, outfit, index) {
                this.activePiece = index;
                const mark = event.currentTarget, box = mark.parentElement;
                mark.focus();
                mark.setPointerCapture(event.pointerId);
                const follow = moved => Object.assign(outfit.pieces[index], this.point(moved, box));
                const stop = () => { mark.removeEventListener('pointermove', follow); mark.removeEventListener('pointerup', stop); mark.removeEventListener('pointercancel', stop); };
                mark.addEventListener('pointermove', follow);
                mark.addEventListener('pointerup', stop);
                mark.addEventListener('pointercancel', stop);
            },
            nudge(event, piece) {
                const step = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[event.key];
                if (!step) return;
                event.preventDefault();
                ['x', 'y'].forEach((axis, i) => { piece[axis] = Math.round(Math.max(0, Math.min(100, piece[axis] + step[i] * (event.shiftKey ? 5 : 1))) * 10) / 10; });
            },

            // ---------------------------------------------------------- errors
            errorsFor(key) { return this.errors[key] ?? []; },
            invalid(key) { return this.errors[key] ? 'true' : null; },
            hasError(prefix) { return Object.keys(this.errors).some(key => key.startsWith(prefix)); },
            clearErrors(key) { delete this.errors[key]; if (!Object.keys(this.errors).length) this.failure = ''; },
            errorPlace(key) {
                const outfit = key.match(/^outfits\.(\d+)/), photo = key.match(/^outfit_images\.(.+)$/);
                const index = outfit ? Number(outfit[1]) : photo ? this.outfits.findIndex(item => item.id === photo[1]) : -1;
                return index >= 0 && this.outfits[index] ? `${this.t.outfit} ${index + 1} · ${this.outfitName(this.outfits[index])} : ` : '';
            },
            /** Open the place an error belongs to, then focus its field. */
            reveal(key) {
                const parts = key.split('.'), name = parts[parts.length - 1];
                if (parts[0] === 'texts') this.lang = parts[1];
                if (parts[0] === 'outfits' && ['name', 'phrase'].includes(parts[2]) && parts[3]) this.lang = parts[3];
                const slide = Object.keys(this.slides).find(id => [...this.slideTexts(id), this.slides[id].url, this.slides[id].image].includes(name));
                const outfit = parts[0] === 'outfits' ? this.outfits[parts[1]] : parts[0] === 'outfit_images' ? this.outfits.find(item => item.id === parts[1]) : null;
                if (outfit) { this.tab = 'wardrobe'; this.opened = outfit.id; }
                else if (slide) { this.tab = 'carousel'; this.opened = 'slide-' + slide; }
                else if (key.startsWith('intro') || name.startsWith('wardrobe')) this.tab = 'wardrobe';
                else if (name === 'hero-interval') this.tab = 'carousel';
                else if (['hero-stores', 'official-socials', 'arrival', 'soft-fabrics', 'edition', 'hero-stores-url'].includes(name)) this.tab = 'texts';
                this.$nextTick(() => {
                    const target = this.$el.querySelector(`[data-key="${CSS.escape(key)}"]`) ?? (outfit && this.$el.querySelector(`[data-outfit="${outfit.id}"]`)) ?? (slide && this.$el.querySelector(`[data-slide="${slide}"]`));
                    target?.scrollIntoView({ block: 'center' });
                    target?.focus({ preventScroll: true });
                });
            },

            // ---------------------------------------------------------- save
            save() {
                const total = Object.values(this.files).reduce((sum, file) => sum + file.size, 0);
                this.errors = {};
                this.failure = '';
                if (this.limits.post && total + 65536 > this.limits.post) { this.fail(fill(this.t['error-size'], { size: size(this.limits.post) })); return; }

                const data = new FormData();
                data.append('channel', editor.channel);
                data.append('payload', JSON.stringify({
                    settings: { ...this.settings, 'hero-order': this.order.join(',') },
                    texts: this.texts,
                    remove_images: this.removed,
                    remove_intro: this.introRemoved,
                    outfits: this.outfits.map(({ id, enabled, color, name, phrase, pieces, remove_image }) => ({ id, enabled, color, name, phrase, pieces, remove_image })),
                }));
                Object.entries(this.files).forEach(([key, file]) => { const [group, name] = key.split('.'); data.append(name ? `${group}[${name}]` : group, file); });

                this.saving = true;
                this.$axios.post(editor.urls.save, data, { headers: { Accept: 'application/json' } })
                    .then(response => {
                        Object.keys(this.previews).forEach(this.undoImage);
                        Object.assign(this, this.fresh(response.data.state));
                        this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                    })
                    .catch(error => {
                        const status = error.response?.status;
                        if (status === 422) { this.errors = error.response.data.errors; this.fail(''); }
                        else this.fail([401, 419].includes(status) ? this.t['error-session'] : status === 413 ? fill(this.t['error-size'], { size: size(this.limits.post) }) : this.t['error-network']);
                    })
                    .finally(() => { this.saving = false; });
            },
            fail(message) {
                this.failure = message;
                this.$nextTick(() => { this.$refs.alert?.scrollIntoView({ block: 'center' }); this.$refs.alert?.focus({ preventScroll: true }); });
            },
            discard() {
                this.$emitter.emit('open-confirm-modal', { message: this.t['discard-confirm'], agree: () => {
                    Object.keys(this.previews).forEach(this.undoImage);
                    Object.assign(this, this.fresh(this.state), { errors: {}, failure: '', opened: null });
                } });
            },

            // ---------------------------------------------------------- leaving
            warn(event) { if (this.dirty && !this.leaving) { event.preventDefault(); event.returnValue = ''; } },
            guardLinks(event) {
                const link = event.target.closest?.('a[href]');
                if (!this.dirty || !link || link.target === '_blank' || link.getAttribute('href').startsWith('#') || event.ctrlKey || event.metaKey) return;
                event.preventDefault();
                event.stopPropagation();
                this.leave(link.href);
            },
            leave(url) { this.$emitter.emit('open-confirm-modal', { message: this.t['leave-confirm'], agree: () => { this.leaving = true; window.location.href = url; } }); },
            switchChannel(event) {
                const url = editor.urls.edit + '?channel=' + encodeURIComponent(event.target.value);
                if (!this.dirty) { window.location.href = url; return; }
                event.target.value = editor.channel;
                this.leave(url);
            },
        },
    });
</script>
