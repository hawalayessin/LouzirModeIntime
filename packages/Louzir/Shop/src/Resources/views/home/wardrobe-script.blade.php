<script>
(() => {
    const initialize = () => {
        const root = document.querySelector('.louzir-wardrobe');
        if (!root || root.dataset.initialized) return;
        root.dataset.initialized = 'true';

        const stage = root.querySelector('.louzir-wardrobe-stage');
        const orbit = root.querySelector('.louzir-wardrobe-orbit');
        const cards = [...root.querySelectorAll('.louzir-outfit-card')];
        const wears = [...root.querySelectorAll('[data-wear]')];
        const intro = root.querySelector('.louzir-wear-intro');
        const looks = [...root.querySelectorAll('.louzir-look')];
        const toggle = root.querySelector('[data-toggle]');
        const messages = JSON.parse(root.dataset.messages);
        const home = root.closest('.louzir-home');
        const preference = window.matchMedia('(prefers-reduced-motion: reduce)');
        const calm = () => preference.matches || home?.dataset.motionEnabled === '0';
        const rtl = () => getComputedStyle(root).direction === 'rtl';
        const globals = window.app?.config?.globalProperties ?? {};
        const text = (key, values = {}) => Object.entries(values).reduce((result, [name, value]) => result.replace(':' + name, () => value), messages[key]);
        const ring = root.querySelector('.louzir-wardrobe-ring');
        // The oval always carries several cards: extra ones repeat the outfits for the pointer only.
        let slots = [...cards], step = Math.PI * 2 / slots.length;
        const FRONT = Math.PI / 2;
        const turn = Math.max(30, Math.min(180, Number(root.dataset.speed) || 60)) * 1000;

        // ---------------------------------------------------------------- images
        const load = wear => {
            const image = wear?.querySelector('img');
            if (image?.dataset.src) { image.src = image.dataset.src; delete image.dataset.src; }
        };
        root.querySelectorAll('img').forEach(image => {
            const missing = () => {
                const wear = image.closest('.louzir-wear');
                if (wear === intro && wear) { wear.remove(); if (index < 0) show(0, false); }
                else if (wear) wear.classList.add('is-missing');
                else image.remove();
            };
            image.addEventListener('error', missing);
            if (image.getAttribute('src') && image.complete && !image.naturalWidth) setTimeout(missing);
        });

        // ---------------------------------------------------------------- orbit
        let base = FRONT, index = intro ? -1 : 0, frame = null, last = 0, glide = null;
        let paused = root.dataset.autorotate !== '1', hovering = false, focused = false, visible = true, held = 0, drag = null;
        // Swiping towards the start of the line brings the next outfit, in both reading directions.
        const flow = rtl() ? -1 : 1;
        const angle = i => base - flow * i * step;
        let size = null, copies = 0, dragged = false;
        const mark = () => {
            cards.forEach((card, i) => card.setAttribute('aria-pressed', String(i === index)));
            slots.slice(cards.length).forEach((slot, i) => slot.classList.toggle('is-chosen', i % cards.length === index));
        };
        const populate = count => {
            if (count === copies) return;
            copies = count;
            slots.slice(cards.length).forEach(slot => slot.parentNode.remove());
            slots = [...cards];
            for (let copy = 1; copy < count; copy++) cards.forEach((card, i) => {
                const item = document.createElement('li'), slot = document.createElement('div');
                item.setAttribute('aria-hidden', 'true');
                slot.className = 'louzir-outfit-card is-copy';
                slot.append(...[...card.children].map(child => child.cloneNode(true)));
                slot.addEventListener('click', () => { if (!dragged) show(i, true, slots.indexOf(slot)); });
                item.append(slot);
                orbit.append(item);
                slots.push(slot);
            });
            // Keep the chosen outfit in front, whatever the number of cards.
            step = Math.PI * 2 / slots.length;
            base = FRONT + flow * Math.max(0, index) * step;
            glide = null;
            mark();
        };
        const measure = () => {
            const width = stage.clientWidth, height = stage.clientHeight, narrow = width < 1100;
            const cardWidth = cards[0].offsetWidth;
            populate(cards.length > 1 ? Math.max(1, Math.round((narrow ? 6 : 9) / cards.length)) : 1);
            // The oval leans away from the two texts: they stand at the bottom of one side and the top of the other.
            const tilt = (narrow ? .1 : .22) * (rtl() ? -1 : 1);
            const rx = Math.max(cardWidth * .75, narrow ? width / 2 - cardWidth / 2 - 8 : Math.min(500, width * .33));
            const ry = height * (narrow ? .15 : .17);
            size = { rx, ry, tilt };
            Object.assign(ring.style, { width: rx * 2 + 'px', height: ry * 2 + 'px', margin: `${-ry}px 0 0 ${-rx}px`, transform: `rotate(${tilt}rad)` });
        };
        const place = () => {
            if (!size) measure();
            const { rx, ry, tilt } = size;
            slots.forEach((card, i) => {
                const a = angle(i), x = Math.cos(a) * rx, y = Math.sin(a) * ry, depth = Math.sin(a);
                const px = x * Math.cos(tilt) - y * Math.sin(tilt), py = x * Math.sin(tilt) + y * Math.cos(tilt);
                card.style.transform = `translate(${px.toFixed(1)}px, ${py.toFixed(1)}px) scale(${(.8 + depth * .2).toFixed(3)})`;
                card.style.zIndex = depth > .12 ? 30 + Math.round(depth * 10) : 5 + Math.round(depth * 4);
                card.style.opacity = (.72 + depth * .28).toFixed(2);
            });
        };
        const turning = () => cards.length > 1 && !paused && !calm() && !hovering && !focused && !drag && Date.now() > held;
        const tick = now => {
            frame = null;
            const elapsed = Math.min(64, now - (last || now));
            last = now;
            if (glide) {
                const progress = Math.min(1, (now - glide.start) / glide.duration);
                base = glide.from + (glide.to - glide.from) * (1 - Math.pow(1 - progress, 3));
                if (progress === 1) glide = null;
                place();
            } else if (turning()) {
                base += Math.PI * 2 * elapsed / turn;
                place();
            }
            run();
        };
        const run = () => {
            if (!visible || document.hidden) { cancelAnimationFrame(frame); frame = null; last = 0; return; }
            // Idle states wake the loop again through run(): no frames are spent while nothing moves.
            if (frame || (!glide && (cards.length < 2 || paused || calm() || hovering || focused || drag))) { if (!frame) last = 0; return; }
            frame = requestAnimationFrame(tick);
        };
        // The copy of the outfit that is closest to the front.
        const nearestSlot = i => {
            const distance = s => Math.abs(Math.atan2(Math.sin(FRONT - angle(s)), Math.cos(FRONT - angle(s))));
            return slots.map((slot, s) => s).filter(s => s % cards.length === i).sort((a, b) => distance(a) - distance(b))[0];
        };
        const bringForward = (i, animate) => {
            let delta = (FRONT - angle(i)) % (Math.PI * 2);
            if (delta > Math.PI) delta -= Math.PI * 2;
            if (delta < -Math.PI) delta += Math.PI * 2;
            glide = null;
            if (!animate) { base += delta; place(); return; }
            glide = { from: base, to: base + delta, start: performance.now(), duration: 750 };
            run();
        };

        // ---------------------------------------------------------------- outfits
        const clearFlights = () => root.querySelectorAll('.louzir-flight').forEach(piece => piece.remove());
        let pending = null;
        const fly = (i, slot) => {
            const origin = root.getBoundingClientRect(), wear = wears[i], photo = wear.querySelector('img');
            const figure = wear.getBoundingClientRect(), from = slots[slot].querySelector('img')?.getBoundingClientRect();
            if (!photo.complete || !photo.naturalWidth || !from?.width) return;
            // Same piece on the small figure of the card and on the large one: only position and scale differ.
            const ratio = Math.min(from.width / figure.width, from.height / figure.height);
            const left = from.left + (from.width - figure.width * ratio) / 2, top = from.top + (from.height - figure.height * ratio) / 2;
            const width = figure.height * .28, height = figure.height * .19;
            [...wear.querySelectorAll('[data-spot]')].forEach((spot, order) => {
                const x = parseFloat(spot.style.left) / 100 * figure.width - width / 2, y = parseFloat(spot.style.top) / 100 * figure.height - height / 2;
                const piece = document.createElement('span');
                piece.className = 'louzir-flight';
                Object.assign(piece.style, {
                    width: width + 'px', height: height + 'px',
                    backgroundImage: `url("${photo.currentSrc || photo.src}")`,
                    backgroundSize: `${figure.width}px ${figure.height}px`, backgroundPosition: `${-x}px ${-y}px`,
                });
                root.append(piece);
                const start = [left - origin.left + (x + width / 2) * ratio - width / 2, top - origin.top + (y + height / 2) * ratio - height / 2];
                const end = [figure.left - origin.left + x, figure.top - origin.top + y];
                const side = order % 2 ? 1 : -1, middle = [(start[0] + end[0]) / 2 + side * figure.height * .3, Math.min(start[1], end[1]) + figure.height * .02];
                const flight = piece.animate([
                    { transform: `translate(${start[0]}px, ${start[1]}px) scale(${ratio})`, opacity: 0 },
                    { transform: `translate(${start[0]}px, ${start[1]}px) scale(${ratio * 1.3})`, opacity: 1, offset: .1 },
                    { transform: `translate(${middle[0]}px, ${middle[1]}px) scale(.62) rotate(${side * 7}deg)`, opacity: 1, offset: .5 },
                    { transform: `translate(${end[0]}px, ${end[1]}px) scale(1)`, opacity: 1, offset: .86 },
                    { transform: `translate(${end[0]}px, ${end[1]}px) scale(1)`, opacity: 0 },
                ], { duration: 1150, delay: order * 120, easing: 'cubic-bezier(.45, .05, .25, 1)', fill: 'both' });
                flight.onfinish = flight.oncancel = () => piece.remove();
            });
        };
        const dress = i => {
            load(wears[i]);
            wears.forEach((wear, w) => {
                wear.classList.toggle('is-active', w === i);
                if (w !== i) wear.setAttribute('aria-hidden', 'true'); else wear.removeAttribute('aria-hidden');
            });
            intro?.classList.toggle('is-active', i < 0);
        };
        const show = (i, animate = true, slot = null) => {
            index = (i + cards.length) % cards.length;
            const moves = animate && !calm();
            clearTimeout(pending);
            clearFlights();
            held = Date.now() + 7000;
            const card = cards[index];
            load(wears[index]);
            mark();
            root.style.setProperty('--wardrobe-color', card.dataset.color);
            root.style.setProperty('--wardrobe-ink', card.dataset.ink);
            looks.forEach(look => {
                look.hidden = Number(look.dataset.look) !== index;
                look.classList.toggle('is-entering', moves && !look.hidden);
            });
            measure();
            slot ??= nearestSlot(index);
            bringForward(slot, moves);
            if (moves && Element.prototype.animate) {
                pending = setTimeout(() => {
                    fly(index, slot);
                    pending = setTimeout(() => dress(index), 780);
                }, 420);
            } else dress(index);
            load(wears[(index + 1) % wears.length]);
            root.dispatchEvent(new CustomEvent('louzir-outfit-change', { bubbles: true, detail: { index } }));
        };

        // ---------------------------------------------------------------- catalogue data and cart
        let catalogue = null;
        const format = price => globals.$shop ? globals.$shop.formatPrice(price) : String(price);
        const rows = look => [...look.querySelectorAll('[data-product]')].map(row => ({ row, name: row.dataset.name, data: catalogue?.[row.dataset.product] ?? null, select: row.querySelector('[data-options]') }));
        const buyable = look => rows(look).filter(({ data }) => data && ['simple', 'options'].includes(data.mode));
        const chosen = ({ data, select }) => data.options.find(option => String(option.id) === select.value);
        const status = (look, message = '', error = false) => {
            const target = look.querySelector('[data-status]');
            target.textContent = message;
            target.classList.toggle('is-error', error);
        };
        const refresh = look => {
            const all = rows(look), list = buyable(look);
            const total = list.reduce((sum, item) => sum + (item.data.mode === 'options' ? (chosen(item)?.price ?? item.data.price) : item.data.price), 0);
            const open = list.some(item => item.data.mode === 'options' && !chosen(item));
            const line = look.querySelector('[data-total]'), add = look.querySelector('[data-add]');
            line.hidden = !list.length;
            line.querySelector('span').textContent = list.length === all.length ? text('total') : text('total-partial', { count: list.length, total: all.length });
            line.querySelector('strong').textContent = (open ? text('from') + ' ' : '') + format(total);
            add.disabled = !list.length;
            add.textContent = list.length && list.length < all.length ? text('add-partial', { count: list.length }) : text('add');
            if (!list.length) status(look, text('none'));
            look.querySelector('.louzir-look-actions').hidden = false;
        };
        const fill = () => looks.filter(look => look.querySelector('[data-add]')).forEach(look => {
            rows(look).forEach(item => {
                const { row, data, select } = item;
                const price = row.querySelector('[data-price]'), note = row.querySelector('[data-note]');
                // A piece withdrawn since the page was cached is no longer returned by the catalogue.
                row.classList.toggle('is-unavailable', !data || data.mode === 'unavailable');
                note.textContent = !data || data.mode === 'unavailable' ? text('unavailable') : data.mode === 'link' ? text('see-options') : '';
                if (!data) return;
                const update = () => { price.textContent = (data.from && !chosen(item) ? text('from') + ' ' : '') + format(chosen(item)?.price ?? data.price); };
                select.hidden = data.mode !== 'options';
                if (data.mode === 'options') {
                    select.replaceChildren(new Option(text('option'), ''), ...data.options.map(option => new Option(option.label, option.id)));
                    if (data.options.length === 1) select.value = data.options[0].id;
                    select.addEventListener('change', () => { select.removeAttribute('aria-invalid'); status(look); update(); refresh(look); });
                }
                update();
            });
            refresh(look);
        });
        const axios = () => globals.$axios ?? window.axios;
        const fetchCatalogue = () => axios().get(root.dataset.src)
            .then(response => { catalogue = response.data.data; fill(); })
            .catch(() => looks.forEach(look => {
                if (!look.querySelector('[data-add]')) return;
                status(look, text('load-error'), true);
                look.querySelector('.louzir-look-actions').hidden = false;
            }));
        const addOutfit = async look => {
            const list = buyable(look), button = look.querySelector('[data-add]');
            const missing = list.filter(item => item.data.mode === 'options' && !chosen(item));
            if (missing.length) {
                missing.forEach(item => item.select.setAttribute('aria-invalid', 'true'));
                missing[0].select.focus();
                status(look, text('select-first', { names: missing.map(item => item.name).join(', ') }), true);
                return;
            }
            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            button.textContent = text('adding');
            status(look);
            const added = [], failed = [];
            let reason = '';
            // One request per piece through the regular cart endpoint: its checks and analytics apply to each.
            for (const item of list) {
                const payload = { product_id: item.data.id, quantity: 1 };
                if (item.data.mode === 'options') payload.selected_configurable_option = chosen(item).id;
                try {
                    const { data } = await axios().post(root.dataset.cart, payload);
                    added.push(item.name);
                    globals.$emitter?.emit('update-mini-cart', data.data);
                } catch (error) {
                    failed.push(item.name);
                    reason = error.response?.data?.message || reason;
                }
            }
            button.removeAttribute('aria-busy');
            const summary = [
                added.length ? text('added', { names: added.join(', ') }) : '',
                failed.length ? text('not-added', { names: failed.join(', ') }) + (reason ? ' — ' + reason : '') : '',
            ].filter(Boolean).join(' ');
            refresh(look);
            status(look, summary, failed.length > 0);
            if (added.length) globals.$emitter?.emit('add-flash', { type: failed.length ? 'warning' : 'success', message: summary });
        };

        // ---------------------------------------------------------------- interactions
        looks.forEach(look => {
            look.querySelector('[data-next]')?.addEventListener('click', event => {
                const keyboard = event.detail === 0;
                show(index + 1);
                // The clicked button belongs to the panel that just left: keep the keyboard on the new one.
                if (keyboard) looks.find(item => !item.hidden)?.querySelector('[data-next]')?.focus();
            });
            look.querySelector('[data-add]')?.addEventListener('click', () => addOutfit(look));
            look.querySelectorAll('[data-product]').forEach(row => {
                const spot = () => wears[Number(look.dataset.look)]?.querySelector(`[data-spot="${row.dataset.product}"]`);
                ['pointerenter', 'focusin'].forEach(name => row.addEventListener(name, () => spot()?.classList.add('is-lit')));
                ['pointerleave', 'focusout'].forEach(name => row.addEventListener(name, () => spot()?.classList.remove('is-lit')));
            });
        });
        cards.forEach((card, i) => card.addEventListener('click', () => { if (!dragged) show(i); }));
        const syncToggle = () => {
            if (!toggle) return;
            toggle.hidden = calm();
            toggle.setAttribute('aria-pressed', String(paused));
            toggle.setAttribute('aria-label', paused ? toggle.dataset.resumeLabel : toggle.dataset.pauseLabel);
            toggle.firstElementChild.textContent = paused ? '▶' : 'Ⅱ';
        };
        toggle?.addEventListener('click', () => { paused = !paused; held = 0; focused = false; syncToggle(); run(); });
        root.addEventListener('keydown', event => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key) || /INPUT|TEXTAREA|SELECT/.test(event.target.tagName) || cards.length < 2) return;
            event.preventDefault();
            const next = event.key === 'Home' ? 0 : event.key === 'End' ? cards.length - 1 : index < 0 ? 0 : index + ((event.key === 'ArrowRight') !== rtl() ? 1 : -1);
            const onCard = cards.includes(document.activeElement);
            if (!onCard && looks.some(look => look.contains(document.activeElement))) root.focus({ preventScroll: true });
            show(next);
            if (onCard) cards[index].focus({ preventScroll: true });
        });
        root.addEventListener('focusin', event => { focused = event.target.matches(':focus-visible'); run(); });
        root.addEventListener('focusout', event => { if (!root.contains(event.relatedTarget)) { focused = false; run(); } });
        orbit.addEventListener('pointerover', event => { if (event.pointerType === 'mouse') hovering = Boolean(event.target.closest('.louzir-outfit-card')); });
        orbit.addEventListener('pointerout', event => { if (event.pointerType === 'mouse') { hovering = false; run(); } });

        stage.addEventListener('pointerdown', event => {
            if (cards.length < 2 || event.button !== 0) return;
            dragged = false;
            drag = { id: event.pointerId, x: event.clientX, y: event.clientY, base };
        });
        stage.addEventListener('pointermove', event => {
            if (!drag || event.pointerId !== drag.id) return;
            const dx = event.clientX - drag.x;
            if (!dragged && Math.abs(dx) < 8) return;
            if (!dragged) { dragged = true; glide = null; stage.setPointerCapture(drag.id); stage.classList.add('is-dragging'); }
            // Cards in front follow the finger.
            base = drag.base - dx / Math.max(240, stage.clientWidth * .55) * Math.PI;
            place();
        });
        const release = event => {
            if (!drag || event.pointerId !== drag.id) return;
            const moved = dragged;
            if (!moved) drag = null;
            stage.classList.remove('is-dragging');
            if (moved) {
                const front = slots.map((slot, s) => [Math.sin(angle(s)), s]).sort((a, b) => b[0] - a[0])[0][1], nearest = front % cards.length;
                const dx = event.clientX - drag.x;
                drag = null;
                if (nearest !== index) show(nearest, true, front);
                // The oval may have turned since the last choice: a clear swipe always changes outfit.
                else if (Math.abs(dx) > 60 && event.type === 'pointerup') show(index + (dx < 0 ? flow : -flow));
                else { held = Date.now() + 7000; bringForward(front, !calm()); }
                // The click that follows a drag must not select the card under the pointer.
                setTimeout(() => { dragged = false; });
            }
            run();
        };
        stage.addEventListener('pointerup', release);
        stage.addEventListener('pointercancel', release);

        // ---------------------------------------------------------------- lifecycle
        if (cards.length > 1 || intro) orbit.hidden = ring.hidden = false;
        if ('IntersectionObserver' in window) new IntersectionObserver(entries => { visible = entries[0].isIntersecting; run(); }, { threshold: .05 }).observe(root);
        if ('ResizeObserver' in window) new ResizeObserver(() => { measure(); place(); }).observe(stage); else window.addEventListener('resize', () => { measure(); place(); });
        document.addEventListener('visibilitychange', run);
        window.addEventListener('pageshow', run);
        preference.addEventListener('change', () => { if (calm()) { clearTimeout(pending); clearFlights(); if (index >= 0) { dress(index); bringForward(nearestSlot(index), false); } } syncToggle(); run(); });
        if (index < 0) {
            dress(-1);
            looks.forEach(look => { look.hidden = look.dataset.look !== '-1'; });
            mark();
        }
        root.classList.add('is-ready');
        syncToggle();
        place();
        run();
        const idle = window.requestIdleCallback ?? (callback => setTimeout(callback, 600));
        idle(() => wears.forEach(load));
        fetchCatalogue();
    };
    // Vue mounts the storefront on load; bind to the resulting DOM.
    const afterMount = () => requestAnimationFrame(initialize);
    if (document.readyState === 'complete') afterMount();
    else window.addEventListener('load', afterMount, { once: true });
})();
</script>
