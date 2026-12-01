<script>
    /* Single reader/writer for cookie choices, shared by the banner, the preferences page and the Pixel. */
    window.louzirConsent = (() => {
        const domain = @json(config('session.domain') ?: null);
        const flags = @json((config('session.secure') ? ';secure' : '').(config('session.same_site') ? ';samesite='.config('session.same_site') : ''));
        const keys = ['basic_interaction', 'experience_enhancement', 'measurements', 'targeting_advertising'];

        const write = (name, value, days, scope) => {
            document.cookie = `${name}=${value};expires=${new Date(Date.now() + days * 864e5).toUTCString()}${scope ? ';domain=' + scope : ''};path=/${flags}`;
        };

        const set = (name, value) => {
            /* Older versions stored host-only and domain cookies under the same name. */
            write(name, '', -1);
            write(name, '', -1, location.hostname);
            write(name, value, 365, domain);
        };

        const get = name => document.cookie.split('; ').find(cookie => cookie.startsWith(name + '='))?.slice(name.length + 1);

        return {
            decided: () => ['true', 'false'].includes(get('targeting_advertising')),
            allows: name => get(name) === 'true',
            save(choices) {
                set('strictly_necessary', true);
                keys.forEach(key => set(key, Boolean(choices[key])));
                set('cookie-consent', 1);
                window.dispatchEvent(new CustomEvent('louzir:consent'));
            },
            saveAll(value) {
                this.save(Object.fromEntries(keys.map(key => [key, value])));
            },
        };
    })();
</script>
