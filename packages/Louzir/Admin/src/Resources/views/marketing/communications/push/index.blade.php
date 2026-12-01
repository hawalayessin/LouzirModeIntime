<x-admin::layouts>
    <x-slot:title>
        @lang('admin::louzir-app.menu')
    </x-slot>

    @push('styles')
        @include('admin::configuration.home-hero.styles')
        <style>
            .pn-grid { display: grid; grid-template-columns: minmax(0, 1fr) 340px; gap: 16px; align-items: start; margin-top: 16px; }
            .pn-grid > *, .pn-stack { min-width: 0; }
            .pn-stack { display: grid; gap: 14px; }
            .pn-field { display: grid; gap: 5px; font-weight: 600; }
            .pn-field > small { display: flex; justify-content: space-between; gap: 12px; font-weight: 400; }
            .pn-field :is(input, textarea, select) { width: 100%; min-height: 42px; padding: 9px 12px; border: 1px solid var(--hh-line); border-radius: 8px; background: var(--hh-card); color: var(--hh-text); font-weight: 400; }
            .pn-field [aria-invalid="true"] { border-color: var(--hh-bad); }
            .pn-figures { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 12px; }
            .pn-figures div { padding: 12px 14px; border: 1px solid var(--hh-line); border-radius: 10px; background: var(--hh-card); }
            .pn-figures b { display: block; font-size: 24px; line-height: 1.2; font-variant-numeric: tabular-nums; }
            .pn-phone { padding: 26px 14px; border-radius: 26px; background: linear-gradient(160deg, #3b4a63, #8b7386); min-height: 300px; }
            .pn-note { overflow: hidden; border-radius: 16px; background: rgba(255,255,255,.94); color: #111827; }
            .pn-note > div { display: grid; grid-template-columns: 38px minmax(0, 1fr); gap: 2px 10px; padding: 12px; font-size: 13px; line-height: 1.4; overflow-wrap: anywhere; }
            .pn-note > div img { grid-row: span 3; width: 38px; height: 38px; border-radius: 9px; }
            .pn-note small { color: #6b7280; }
            .pn-note > img { display: block; width: 100%; aspect-ratio: 2; object-fit: cover; }
            .pn-actions { display: flex; flex-wrap: wrap; gap: 10px; }
            .pn-table { width: 100%; min-width: 760px; border-collapse: collapse; font-size: 13px; }
            .pn-table :is(th, td) { padding: 10px 12px; border-top: 1px solid var(--hh-line); text-align: start; vertical-align: top; }
            .pn-table td.is-number { font-variant-numeric: tabular-nums; }
            .pn-table td > span { display: block; max-width: 46ch; color: var(--hh-muted); overflow-wrap: anywhere; }
            .pn-scroll { overflow-x: auto; }
            @media (max-width: 1023px) { .pn-grid { grid-template-columns: minmax(0, 1fr); } }
        </style>
    @endpush

    <v-push>
        <div class="shimmer mt-3.5 h-10 w-full"></div>
        <div class="shimmer mt-6 h-64 w-full"></div>
    </v-push>

    @php
        $canSend = bouncer()->hasPermission('marketing.communications.push.send');
        $canDelete = bouncer()->hasPermission('marketing.communications.push.delete');
    @endphp

    @pushOnce('scripts')
        <script type="text/x-template" id="v-push-template">
            <div class="hh">
                <div class="hh-tools" style="margin: 14px 0 6px">
                    <h1 style="font-size: 20px; font-weight: 700">@{{ t.menu }}</h1>
                    <label v-if="channels.length > 1" class="hh-note">@{{ t.channel }}
                        <select class="hh-btn" :value="channel" @change="change($event.target.value)"><option v-for="item in channels" :value="item.code" :key="item.code">@{{ item.name }}</option></select>
                    </label>
                </div>
                <p class="hh-lead" style="margin-block: 0 14px">@{{ t.intro }} @{{ t['orders-only'] }}</p>

                <div class="pn-figures" aria-live="polite">
                    <div v-for="name in ['all', 'customers', 'guests']" :key="name"><b>@{{ state.devices[name] }}</b><span class="hh-note">@{{ name === 'all' ? t.devices : t[name] }}</span></div>
                    <div v-for="(total, code) in state.languages" :key="code"><b>@{{ total }}</b><span class="hh-note">@{{ code.toUpperCase() }}</span></div>
                </div>

                @if ($canSend)
                    <div class="pn-grid">
                        <form class="hh-card pn-stack" @submit.prevent="ask" novalidate>
                            <div class="hh-tools" style="margin: 0"><h2>@{{ t.compose }}</h2>
                                <div class="hh-langs" role="group" :aria-label="t.language">
                                    <button type="button" v-for="item in locales" :key="item.code" :aria-pressed="String(locale === item.code)" @click="locale = item.code">@{{ item.name }}<i v-if="problem('title.' + item.code) || problem('body.' + item.code)"></i></button>
                                </div>
                            </div>
                            <div v-if="Object.keys(errors).length" class="hh-alert" role="alert" ref="alert" tabindex="-1" style="margin: 0"><ul><li v-for="(list, name) in errors" :key="name">@{{ list[0] }}</li></ul></div>
                            <label class="pn-field">@{{ t['title-field'] }}
                                <input type="text" v-model="form.title[locale]" maxlength="60" :dir="direction" :aria-invalid="String(Boolean(problem('title.' + locale)))" data-field="title">
                                <small class="hh-note"><span class="hh-error" v-if="problem('title.' + locale)">@{{ problem('title.' + locale) }}</span><span v-else>@{{ t.discreet }}</span><span>@{{ (form.title[locale] || '').length }}/60</span></small>
                            </label>
                            <label class="pn-field">@{{ t.body }}
                                <textarea rows="3" v-model="form.body[locale]" maxlength="180" :dir="direction" :aria-invalid="String(Boolean(problem('body.' + locale)))" data-field="body"></textarea>
                                <small class="hh-note"><span class="hh-error" v-if="problem('body.' + locale)">@{{ problem('body.' + locale) }}</span><span v-else>@{{ t['text-hint'] }}</span><span>@{{ (form.body[locale] || '').length }}/180</span></small>
                            </label>
                            <label class="pn-field">@{{ t.url }}
                                <input type="text" v-model="form.url" maxlength="255" dir="ltr" placeholder="/" :aria-invalid="String(Boolean(problem('url')))" data-field="url">
                                <small class="hh-note"><span class="hh-error" v-if="problem('url')">@{{ problem('url') }}</span><span v-else>@{{ t['url-hint'] }}</span></small>
                            </label>
                            <label class="pn-field">@{{ t.image }}
                                <input type="file" accept="image/jpeg,image/png,image/webp" ref="file" @change="pick" data-field="image">
                                <small class="hh-note"><span class="hh-error" v-if="problem('image')">@{{ problem('image') }}</span><span v-else>@{{ t['image-hint'] }}</span></small>
                            </label>
                            <button v-if="image" type="button" class="hh-btn is-bad" style="justify-self: start" @click="unpick">@{{ t['remove-image'] }}</button>
                            <label class="pn-field">@{{ t.audience }}
                                <select v-model="form.audience" data-field="audience"><option v-for="name in ['all', 'customers', 'guests']" :value="name" :key="name">@{{ t[name] }} (@{{ state.devices[name] }})</option></select>
                            </label>
                            <div class="pn-actions">
                                <button type="submit" class="hh-btn is-main" :disabled="busy || !state.devices[form.audience]" data-send>@{{ t.send }}</button>
                                <button type="button" class="hh-btn" :disabled="busy" @click="test" data-test>@{{ t.test }}</button>
                            </div>
                            <p class="hh-note" v-if="!state.devices[form.audience]">@{{ t['no-device'] }}</p>
                        </form>

                        <aside class="hh-card">
                            <h2 style="margin-bottom: 12px">@{{ t.preview }}</h2>
                            <div class="pn-phone"><div class="pn-note" :dir="direction">
                                <div><img src="{{ asset('assets/app/icon-192.png') }}" alt=""><small>Louzir · @{{ t.now }}</small><b>@{{ text('title') || '…' }}</b><span>@{{ text('body') || '…' }}</span></div>
                                <img v-if="image" :src="image" alt="">
                            </div></div>
                        </aside>
                    </div>
                @endif

                <section class="hh-card" style="margin-top: 16px">
                    <h2 style="margin-bottom: 10px">@{{ t.history }}</h2>
                    <p v-if="!state.messages.length" class="hh-note">@{{ t.empty }}</p>
                    <div v-else class="pn-scroll">
                        <table class="pn-table">
                            <thead><tr><th scope="col">@{{ t['title-field'] }}</th><th scope="col">@{{ t.audience }}</th><th scope="col">@{{ t.sent }}</th><th scope="col">@{{ t.clicked }}</th><th scope="col">@{{ t.expired }}</th><th scope="col">@{{ t.failed }}</th><th></th></tr></thead>
                            <tbody><tr v-for="message in state.messages" :key="message.id" data-message>
                                <td><b>@{{ message.title }}</b><span>@{{ message.body }}</span><span>@{{ message.date }} · <bdi>@{{ message.url }}</bdi></span></td>
                                <td>@{{ t[message.audience] }}</td>
                                <td class="is-number">@{{ message.counts.sent || 0 }}/@{{ message.counts.total || 0 }}<span v-if="message.counts.pending">@{{ t.pending }} : @{{ message.counts.pending }}</span></td>
                                <td class="is-number">@{{ message.counts.clicked || 0 }}</td>
                                <td class="is-number">@{{ message.counts.expired || 0 }}</td>
                                <td class="is-number">@{{ message.counts.failed || 0 }}</td>
                                <td><div class="pn-actions">
                                    @if ($canSend)<button v-if="message.counts.pending && !polling" type="button" class="hh-btn" :disabled="busy" @click="resume(message.id)">@{{ t.resume }}</button>@endif
                                    @if ($canDelete)<button type="button" class="hh-btn is-bad" :disabled="busy" @click="remove(message.id)">@{{ t.delete }}</button>@endif
                                </div></td>
                            </tr></tbody>
                        </table>
                    </div>
                </section>
            </div>
        </script>

        <script type="module">
            const setup = {{ \Illuminate\Support\Js::from([
                't' => trans('admin::louzir-app'),
                'state' => $state,
                'locales' => $locales,
                'channel' => $channel->code,
                'channels' => $channels->map(fn ($item) => ['code' => $item->code, 'name' => $item->name ?: $item->code])->values(),
                'urls' => [
                    'page' => route('admin.marketing.communications.push.index'),
                    'status' => route('admin.marketing.communications.push.status'),
                    'send' => route('admin.marketing.communications.push.send'),
                    'test' => route('admin.marketing.communications.push.test'),
                    'resume' => route('admin.marketing.communications.push.resume', ':id'),
                    'delete' => route('admin.marketing.communications.push.delete', ':id'),
                ],
            ]) }};
            const key = () => crypto.randomUUID?.() ?? 'k' + Date.now().toString(36) + Math.random().toString(36).slice(2);

            app.component('v-push', {
                template: '#v-push-template',
                data() {
                    return {
                        ...setup, locale: setup.locales[0].code, busy: false, polling: false, errors: {}, image: null, file: null, key: key(),
                        form: { title: {}, body: {}, url: '', audience: 'all' },
                    };
                },
                computed: { direction() { return this.locales.find(item => item.code === this.locale).direction; } },
                mounted() { if (this.leaving()) this.poll(); },
                methods: {
                    problem(name) { return this.errors[name]?.[0] ?? ''; },
                    text(field) { return this.form[field][this.locale] || this.form[field][this.locales[0].code]; },
                    change(code) { location.href = this.urls.page + '?channel=' + encodeURIComponent(code); },
                    pick(event) {
                        this.unpick(false);
                        this.file = event.target.files[0] ?? null;
                        this.image = this.file ? URL.createObjectURL(this.file) : null;
                    },
                    unpick(clear = true) {
                        if (this.image) URL.revokeObjectURL(this.image);
                        this.image = this.file = null;
                        if (clear) this.$refs.file.value = '';
                    },
                    body(extra = {}) {
                        const data = new FormData();
                        const add = (name, value) => data.append(name, value ?? '');
                        this.locales.forEach(({ code }) => { add(`title[${code}]`, this.form.title[code]); add(`body[${code}]`, this.form.body[code]); });
                        Object.entries({ key: this.key, channel: this.channel, url: this.form.url, audience: this.form.audience, ...extra }).forEach(([name, value]) => add(name, value));
                        if (this.file && !extra.endpoint) data.append('image', this.file);
                        return data;
                    },
                    flash(type, message) { this.$emitter.emit('add-flash', { type, message }); },
                    async run(request) {
                        this.busy = true;
                        this.errors = {};
                        try {
                            const { data } = await request();
                            if (data.state) this.state = data.state;
                            if (data.message) this.flash('success', data.message);
                            return true;
                        } catch (error) {
                            const response = error.response;
                            if (response?.status === 422 && response.data.errors) {
                                this.errors = response.data.errors;
                                const language = Object.keys(this.errors).map(name => name.split('.')[1]).find(code => this.locales.some(item => item.code === code));
                                if (language) this.locale = language;
                                this.$nextTick(() => this.$refs.alert?.focus());
                            } else this.flash('error', response?.status === 422 ? response.data.message : this.t.error);
                            return false;
                        } finally { this.busy = false; }
                    },
                    ask() {
                        this.$emitter.emit('open-confirm-modal', {
                            title: this.t['confirm-title'],
                            message: this.t.confirm.replace(':count', this.state.devices[this.form.audience]),
                            options: { btnDisagree: this.t.cancel, btnAgree: this.t.send },
                            agree: () => this.send(),
                        });
                    },
                    async send() {
                        if (this.busy || !await this.run(() => this.$axios.post(this.urls.send, this.body()))) return;
                        this.form = { title: {}, body: {}, url: '', audience: this.form.audience };
                        this.unpick();
                        this.key = key();
                        this.poll();
                    },
                    async test() {
                        const registration = await navigator.serviceWorker?.getRegistration('/').catch(() => null);
                        const device = await registration?.pushManager?.getSubscription().catch(() => null);
                        if (!device) return this.flash('warning', this.t['test-missing']);
                        this.run(() => this.$axios.post(this.urls.test, this.body({ endpoint: device.endpoint, locale: this.locale })));
                    },
                    async resume(id) { if (await this.run(() => this.$axios.post(this.urls.resume.replace(':id', id)))) this.poll(); },
                    remove(id) {
                        this.$emitter.emit('open-confirm-modal', {
                            title: this.t['delete-title'], message: this.t['delete-confirm'],
                            options: { btnDisagree: this.t.cancel, btnAgree: this.t.delete },
                            agree: () => this.run(() => this.$axios.delete(this.urls.delete.replace(':id', id))),
                        });
                    },
                    leaving() { return this.state.messages.some(message => message.counts.pending || message.counts.sending); },
                    async poll(left = 60) {
                        this.polling = true;
                        await new Promise(resolve => setTimeout(resolve, 2000));
                        try { this.state = (await this.$axios.get(this.urls.status, { params: { channel: this.channel } })).data; } catch { left = 0; }
                        if (left > 0 && this.leaving()) return this.poll(left - 1);
                        this.polling = false;
                    },
                },
            });
        </script>
    @endPushOnce
</x-admin::layouts>
