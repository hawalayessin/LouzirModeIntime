/*
 * Hero editor and wardrobe, from the admin screen to the cart. Writes settings and carts: run it only against
 * a disposable database prepared with wardrobe-fixture.php.
 */
const { chromium, expect } = require('@playwright/test');
const assert = require('node:assert/strict');
const path = require('node:path');

const base = process.env.WARDROBE_TEST_URL || 'http://127.0.0.1:8017';
const fixture = JSON.parse(process.env.WARDROBE_TEST_FIXTURE || 'null');
const images = path.resolve('storage/framework/testing/wardrobe');
const shots = path.resolve('storage/framework/testing');

assert.equal(process.env.WARDROBE_TEST_ALLOW_WRITES, '1', 'Use a disposable database.');
assert.match(base, /^http:\/\/(127\.0\.0\.1|localhost)(:|\/|$)/, 'Local server only.');
assert.ok(fixture, 'Pass the JSON printed by wardrobe-fixture.php in WARDROBE_TEST_FIXTURE.');

const [nuisette, body, ensemble, pyjama, detente, , , parure] = fixture.products;
const outfits = [
    { fr: 'Nuit marine', en: 'Navy night', ar: 'ليلة كحلية', phrase: 'Satin fluide et dentelle, du soir au matin.', color: '#24344d', image: 'marine.png', pieces: [nuisette, pyjama, body] },
    { fr: 'Rose poudré', en: 'Powder pink', ar: 'وردي ناعم', phrase: 'Une parure délicate à offrir ou à s’offrir.', color: '#e7c9c5', image: 'rose.png', pieces: [ensemble, parure] },
    { fr: 'Dimanche écru', en: 'Ecru Sunday', ar: 'أحد هادئ', phrase: 'Des matières douces pour prendre son temps.', color: '#e9ddd3', image: 'ecru.png', pieces: [detente, fixture.configurable] },
];

(async () => {
    const browser = await chromium.launch({ channel: process.env.PLAYWRIGHT_CHANNEL || 'msedge', headless: true });
    let checks = 0;
    const check = (value, message) => { assert.ok(value, message); checks++; };
    const equal = (actual, expected, message) => { assert.deepEqual(actual, expected, message); checks++; };
    const watch = page => {
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.on('console', message => { if (message.type() === 'error' && !/Failed to load resource|favicon|fonts\.g/.test(message.text())) errors.push(message.text()); });
        return errors;
    };
    const open = async (options = {}, locale = 'fr') => {
        const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, ...options });
        context.setDefaultNavigationTimeout(120000);
        const page = await context.newPage();
        const errors = watch(page);
        await page.goto(base + '/?locale=' + locale, { waitUntil: 'load' });
        if (options.javaScriptEnabled !== false) {
            await page.locator('.cookie-reject').click({ timeout: 3000 }).catch(() => {});
            await page.waitForLoadState('networkidle');
        }
        return { context, page, errors };
    };
    const noOverflow = page => page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1);

    try {
        // ------------------------------------------------------------ admin
        const admin = await (await browser.newContext({ viewport: { width: 1440, height: 1000 } })).newPage();
        admin.setDefaultNavigationTimeout(120000);
        const adminErrors = watch(admin);
        await admin.goto(base + '/admin/login', { waitUntil: 'networkidle' });
        await admin.locator('[name=email]').fill('wardrobe@example.com');
        await admin.locator('[name=password]').fill('wardrobe-test-123');
        await admin.locator('button.primary-button, button[type=submit]').first().click();
        await admin.waitForURL('**/admin/dashboard');
        await admin.goto(base + '/admin/configuration/general/louzir_home?locale=fr&channel=default', { waitUntil: 'networkidle' });
        await admin.locator('a[href*="configuration/home-hero"]').click();
        await admin.waitForURL('**/configuration/home-hero**');
        await admin.waitForLoadState('networkidle');

        const save = admin.locator('[data-save]');
        const press = async expected => {
            const response = admin.waitForResponse(r => r.request().method() === 'POST' && r.url().endsWith('/configuration/home-hero'));
            await save.click();
            equal((await response).status(), expected, 'Save answers ' + expected);
            await expect(save).not.toContainText('…');
        };
        const tab = name => admin.locator('#hh-tab-' + name).click();
        const lang = code => admin.locator(`[data-locale="${code}"]`).click();

        check(await admin.locator('input[name="hero-version"][value="carousel"]').isChecked(), 'Existing version is active by default');
        check(await save.isDisabled(), 'Nothing to save at first');
        await admin.screenshot({ path: shots + '/home-hero-admin-versions.png', fullPage: true });

        // Slides: order, text, framing.
        await admin.locator('[data-slide="3"] button[aria-label="Monter"]').click();
        await admin.locator('[data-slide="3"] button[aria-expanded]').click();
        await admin.locator('[data-key="texts.fr.hero-3-title"]').fill('Coton du matin');
        await expect(admin.locator('[data-slide="3"] .is-desktop b')).toHaveText('Coton du matin');
        await expect(admin.locator('.hh-state')).toHaveClass(/is-dirty/);
        await admin.locator('[data-key="settings.hero-3-url"]').fill('javascript:alert(1)');
        await press(422);
        await expect(admin.locator('.hh-alert')).toBeVisible();
        await expect(admin.locator('.hh-alert')).toContainText('Lien du bouton');
        await expect(admin.locator('[data-key="settings.hero-3-url"]')).toHaveAttribute('aria-invalid', 'true');
        await admin.locator('[data-key="settings.hero-3-url"]').fill('/search');
        await admin.screenshot({ path: shots + '/home-hero-admin-slide.png', fullPage: true });

        // Leaving with unsaved changes asks first.
        await admin.locator('.hh-bar a').first().click();
        check(admin.url().includes('home-hero'), 'Unsaved changes hold the page');
        await admin.getByText('Des modifications ne sont pas enregistrées', { exact: false }).waitFor();
        await admin.locator('button.transparent-button:visible').last().click();
        await press(200);
        await expect(admin.locator('.hh-state')).not.toHaveClass(/is-dirty/);
        await admin.reload({ waitUntil: 'networkidle' });
        equal(await admin.locator('[data-slide]').evaluateAll(list => list.map(item => item.dataset.slide)), ['1', '3', '2'], 'Order reloads');

        // Wardrobe cannot go live empty.
        await admin.locator('input[name="hero-version"][value="wardrobe"]').check({ force: true });
        await expect(admin.locator('.hh-empty')).toBeVisible();
        await admin.screenshot({ path: shots + '/home-hero-admin-empty.png', fullPage: true });
        await press(422);

        for (const [number, outfit] of outfits.entries()) {
            await admin.locator('[data-add-outfit]').click();
            const card = admin.locator('[data-outfit]').nth(number);
            const photo = card.locator('input[type=file]');
            if (number === 0) {
                await photo.setInputFiles(images + '/paysage.png');
                await expect(card.locator('.hh-error').first()).toContainText('hauteur');
                await photo.setInputFiles(images + '/paysage.jpg');
                await expect(card.locator('.hh-error').first()).toContainText('Format non accepté');
            }
            await photo.setInputFiles(images + '/' + outfit.image);
            await expect(card.locator('[data-photo] img')).toBeVisible();
            check((await card.locator('[data-photo] img').getAttribute('src')).startsWith('blob:'), 'Image previews immediately');
            equal(await card.locator('.hh-warn[role=status]').count(), 0, 'A cut-out photo raises no warning');
            for (const code of ['fr', 'en', 'ar']) {
                await lang(code);
                await card.locator(`[data-key="outfits.${number}.name.${code}"]`).fill(outfit[code]);
            }
            check(await card.locator(`[data-key="outfits.${number}.name.ar"]`).getAttribute('dir') === 'rtl', 'Arabic fields are right to left');
            await lang('fr');
            await card.locator(`[data-key="outfits.${number}.phrase.fr"]`).fill(outfit.phrase);
            await card.locator('input[type=color]').fill(outfit.color);
            for (const id of outfit.pieces) {
                const query = id === fixture.configurable ? 'Peignoir' : 'LOUZIR-DEMO-00' + (fixture.products.indexOf(id) + 1);
                await card.locator('input[type=search]').fill(query);
                await card.locator(`[data-result="${id}"]`).click();
            }
            equal(await card.locator('.hh-mark').count(), outfit.pieces.length, 'One marker per piece');
            // Click to place the selected piece, then drag and nudge another one.
            const box = card.locator('[data-photo]');
            await card.locator('.hh-piece-text').first().click();
            await box.evaluate(el => el.scrollIntoView({ block: 'center' }));
            const rect = await box.boundingBox();
            await admin.mouse.click(rect.x + rect.width * .6, rect.y + rect.height * .2);
            const mark = card.locator('.hh-mark').first();
            check(Math.abs(parseFloat(await mark.evaluate(el => el.style.top)) - 20) < 2, 'A click on the photo places the piece');
            if (number === 0) {
                const second = await card.locator('.hh-mark').nth(1).boundingBox();
                await admin.mouse.move(second.x + 15, second.y + 15);
                await admin.mouse.down();
                await admin.mouse.move(rect.x + rect.width * .42, rect.y + rect.height * .56, { steps: 5 });
                await admin.mouse.up();
                check(Math.abs(parseFloat(await card.locator('.hh-mark').nth(1).evaluate(el => el.style.left)) - 42) < 2, 'Markers can be dragged');
                await card.locator('.hh-mark').nth(1).press('ArrowRight');
                check(Math.abs(parseFloat(await card.locator('.hh-mark').nth(1).evaluate(el => el.style.left)) - 43) < 2, 'Markers move with the keyboard');
                await admin.screenshot({ path: shots + '/home-hero-admin-outfit.png', fullPage: true });
            }
            await card.locator('.hh-item-head .hh-switch input').check({ force: true });
        }
        await press(200);
        await admin.reload({ waitUntil: 'networkidle' });
        equal(await admin.locator('[data-outfit]').count(), 3, 'Outfits reload');
        await admin.locator('[data-outfit]').first().locator('button[aria-expanded]').click();
        equal(await admin.locator('[data-key="outfits.0.name.fr"]').inputValue(), 'Nuit marine', 'Texts reload');
        check(Math.abs(parseFloat(await admin.locator('.hh-mark').first().evaluate(el => el.style.top)) - 20) < 2, 'Positions reload');
        check(await admin.locator('input[name="hero-version"][value="wardrobe"]').isChecked(), 'Version reloads');
        await expect(admin.locator('[data-outfit]').nth(1).locator('.hh-badge.is-good')).toBeVisible();
        await admin.setViewportSize({ width: 390, height: 844 });
        await admin.waitForTimeout(700); // the admin layout animates its padding
        check(await noOverflow(admin), 'Editor fits a phone');
        await admin.screenshot({ path: shots + '/home-hero-admin-mobile.png' });
        equal(adminErrors, [], 'No admin JavaScript errors');
        await admin.setViewportSize({ width: 1440, height: 1000 });

        // ------------------------------------------------------------ desktop
        for (const locale of ['fr', 'en', 'ar']) {
            const { context, page, errors } = await open({}, locale);
            const root = page.locator('.louzir-wardrobe');
            await expect(root).toHaveClass(/is-ready/);
            equal(await page.locator('.louzir-carousel').count(), 0, 'Only the chosen version is rendered: ' + locale);
            await expect(page.locator('.louzir-look:visible h2')).toHaveText(outfits[0][locale]);
            await expect(page.locator('.louzir-look:visible [data-price]').first()).toContainText(locale === 'ar' ? '٨٩' : '89');
            check(await noOverflow(page), 'No horizontal overflow: ' + locale);
            check(await page.locator('h1').count() === 1, 'One main heading: ' + locale);
            const layout = await page.evaluate(() => {
                const rect = el => { const r = el.getBoundingClientRect(); return { x: r.x, right: r.right, top: r.top, bottom: r.bottom, width: r.width }; };
                const root = document.querySelector('.louzir-wardrobe');
                return { root: rect(root), figure: rect(root.querySelector('.louzir-wear.is-active')), buy: rect(root.querySelector('.louzir-look:not([hidden]) .louzir-look-buy')), copy: rect(root.querySelector('.louzir-look:not([hidden]) .louzir-look-copy')) };
            });
            check(Math.abs((layout.figure.x + layout.figure.right) / 2 - 720) < 3, 'Figure is centred: ' + locale);
            check(layout.buy.bottom <= layout.root.bottom + 1 && layout.buy.top >= layout.root.top, 'Panel fits the stage: ' + locale);
            check(locale === 'ar' ? layout.buy.x < layout.copy.x : layout.buy.x > layout.copy.x, 'Columns follow the reading direction: ' + locale);
            await page.screenshot({ path: `${shots}/wardrobe-desktop-${locale}.png` });

            // Select an outfit: the card comes forward, pieces fly, figure and colour change.
            const before = await root.evaluate(el => getComputedStyle(el).backgroundColor);
            await page.locator('.louzir-outfit-card').nth(1).focus();
            await page.keyboard.press('Enter');
            await page.waitForSelector('.louzir-flight', { state: 'attached', timeout: 3000 });
            check(true, 'Pieces fly: ' + locale);
            if (locale === 'fr') await page.screenshot({ path: shots + '/wardrobe-flight.png' });
            await expect(page.locator('.louzir-wear.is-active')).toHaveAttribute('data-wear', '1');
            await expect(page.locator('.louzir-flight')).toHaveCount(0);
            await page.waitForTimeout(900);
            check(await root.evaluate(el => getComputedStyle(el).backgroundColor) !== before, 'Background takes the outfit colour: ' + locale);
            const front = await page.evaluate(() => { const cards = [...document.querySelectorAll('.louzir-outfit-card')]; const top = cards.sort((a, b) => b.style.zIndex - a.style.zIndex)[0]; return top.querySelector('.louzir-outfit-name').textContent; });
            equal(front, outfits[1][locale], 'Selected card is in front: ' + locale);
            await page.locator('.louzir-outfit-card').nth(1).focus();
            await page.keyboard.press(locale === 'ar' ? 'ArrowLeft' : 'ArrowRight');
            await expect(page.locator('.louzir-look:visible h2')).toHaveText(outfits[2][locale]);
            await page.keyboard.press('Home');
            await expect(page.locator('.louzir-look:visible h2')).toHaveText(outfits[0][locale]);
            await page.waitForTimeout(1800);
            equal(errors, [], 'No storefront JavaScript errors: ' + locale);
            await context.close();
        }

        // ------------------------------------------------------------ cart
        {
            const { context, page, errors } = await open();
            const look = page.locator('.louzir-look:visible');
            const posts = [];
            page.on('request', request => { if (request.method() === 'POST' && request.url().includes('/api/checkout/cart')) posts.push(request.postDataJSON()); });
            await expect(look.locator('[data-total] strong')).toContainText('269'); // 89.9 + 119.9 + 59.9
            await look.locator('[data-add]').click();
            await expect(look.locator('[data-status]')).toContainText('Ajouté au panier');
            equal(posts.map(post => post.product_id), outfits[0].pieces, 'Each piece goes through the cart endpoint');
            const cart = await page.evaluate(() => axios.get('/api/checkout/cart').then(r => r.data.data));
            equal(cart.items.map(item => item.product_id ?? item.id).length, 3, 'Three lines in the cart');
            check(String(cart.formatted_sub_total ?? cart.formatted_grand_total).includes('269'), 'Cart total matches the announced total');

            // One piece is out of stock: it is listed, not sold.
            await look.locator('[data-next]').click();
            await expect(page.locator('.louzir-look:visible h2')).toHaveText('Rose poudré');
            await expect(page.locator('.louzir-look:visible li.is-unavailable')).toHaveCount(1);
            await expect(page.locator('.louzir-look:visible [data-add]')).toContainText('1 pièce');
            await expect(page.locator('.louzir-look:visible [data-total] strong')).toContainText('79');
            posts.length = 0;
            await page.locator('.louzir-look:visible [data-add]').click();
            await expect(page.locator('.louzir-look:visible [data-status]')).toContainText('Ajouté');
            equal(posts.map(post => post.product_id), [ensemble], 'Unavailable pieces are never sent');

            // Configurable piece: an option is required.
            await page.locator('.louzir-look:visible [data-next]').click();
            const options = page.locator('.louzir-look:visible select:visible');
            await expect(options).toHaveCount(1);
            posts.length = 0;
            await page.locator('.louzir-look:visible [data-add]').click();
            await expect(page.locator('.louzir-look:visible [data-status]')).toHaveClass(/is-error/);
            equal(posts, [], 'Nothing is sent before the option is chosen');
            await options.selectOption({ index: 1 });
            await page.screenshot({ path: shots + '/wardrobe-options.png' });
            await page.locator('.louzir-look:visible [data-add]').click();
            await expect(page.locator('.louzir-look:visible [data-status]')).toContainText('Ajouté');
            check(posts.length === 2 && posts[1].selected_configurable_option > 0, 'The chosen option is sent');
            check(!await page.locator('.louzir-look:visible [data-status]').evaluate(el => el.classList.contains('is-error')), 'Configurable piece is accepted');
            equal(errors, [], 'No cart JavaScript errors');
            await context.close();
        }

        // ------------------------------------------------------------ rotation and pause
        {
            const { context, page } = await open();
            const position = () => page.locator('.louzir-outfit-card').first().evaluate(el => el.style.transform);
            await page.mouse.move(720, 20);
            const start = await position();
            await page.waitForTimeout(1200);
            check(await position() !== start, 'Cards turn slowly');
            await page.locator('[data-toggle]').click();
            await page.mouse.move(720, 20);
            const held = await position();
            await page.waitForTimeout(900);
            equal(await position(), held, 'Rotation can be paused');
            // A mouse drag turns the oval without selecting the card under the pointer.
            await page.mouse.move(560, 330);
            await page.mouse.down();
            await page.mouse.move(600, 330, { steps: 4 });
            check(await position() !== held, 'Dragging turns the oval');
            await page.mouse.up();
            await context.close();
        }

        // ------------------------------------------------------------ phones
        for (const [width, locale] of [[320, 'fr'], [390, 'fr'], [390, 'ar'], [768, 'en']]) {
            const { context, page, errors } = await open({ viewport: { width, height: 844 }, hasTouch: true, isMobile: true }, locale);
            check(await noOverflow(page), 'No horizontal overflow: ' + width + locale);
            const cards = await page.locator('.louzir-outfit-card').evaluateAll(list => list.map(card => { const r = card.getBoundingClientRect(); return [r.left, r.right]; }));
            check(cards.every(([left, right]) => left >= -1 && right <= width + 1), 'Cards stay on screen: ' + width);
            const button = await page.locator('.louzir-look:visible [data-add]').boundingBox();
            check(button.height >= 44 && button.x >= 0 && button.x + button.width <= width, 'Cart button is easy to tap: ' + width);
            await page.screenshot({ path: `${shots}/wardrobe-mobile-${width}-${locale}.png`, fullPage: true, clip: { x: 0, y: 0, width, height: 1300 } });
            if (width === 390 && locale === 'fr') {
                const client = await context.newCDPSession(page);
                await page.locator('.louzir-wardrobe-stage').evaluate(el => el.scrollIntoView({ block: 'center' }));
                const box = await page.locator('.louzir-wardrobe-stage').boundingBox();
                const y = box.y + box.height / 2, points = [300, 250, 200, 140, 90];
                await client.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x: points[0], y }] });
                for (const x of points.slice(1)) await client.send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x, y }] });
                await client.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
                await page.waitForTimeout(1800);
                check(await page.locator('.louzir-look:visible').getAttribute('data-look') !== '0', 'A swipe selects another outfit');
            }
            equal(errors, [], 'No mobile JavaScript errors: ' + width);
            await context.close();
        }

        // ------------------------------------------------------------ reduced motion, no JavaScript, missing image
        {
            const { context, page, errors } = await open({ reducedMotion: 'reduce' });
            const position = () => page.locator('.louzir-outfit-card').first().evaluate(el => el.style.transform);
            const start = await position();
            await page.waitForTimeout(700);
            equal(await position(), start, 'Reduced motion stops the rotation');
            await expect(page.locator('[data-toggle]')).toBeHidden();
            await page.locator('.louzir-look:visible [data-next]').click();
            await expect(page.locator('.louzir-wear.is-active')).toHaveAttribute('data-wear', '1');
            equal(await page.locator('.louzir-flight').count(), 0, 'Reduced motion removes the flight');
            equal(errors, [], 'No reduced motion errors');
            await context.close();
        }
        {
            const { context, page } = await open({ javaScriptEnabled: false });
            await expect(page.locator('.louzir-look:visible h2')).toHaveText('Nuit marine');
            check(await page.locator('.louzir-look:visible .louzir-look-pieces a[href]').count() >= 3, 'Pieces link to their page without JavaScript');
            await expect(page.locator('.louzir-wardrobe-orbit')).toBeHidden();
            await page.screenshot({ path: shots + '/wardrobe-no-js.png' });
            await context.close();
        }
        {
            const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
            const page = await context.newPage();
            const errors = watch(page);
            await page.route(/configuration\/wardrobe|\/cache\/medium\//, route => route.abort());
            await page.route('**/api/home/wardrobe', route => route.abort());
            await page.goto(base + '/?locale=fr', { waitUntil: 'load' });
            await expect(page.locator('.louzir-wear.is-active')).toHaveClass(/is-missing/);
            await expect(page.locator('.louzir-wear.is-active .louzir-wear-form')).toBeVisible();
            await expect(page.locator('.louzir-look:visible [data-status]')).toContainText('momentanément');
            await page.screenshot({ path: shots + '/wardrobe-missing.png' });
            equal(errors.filter(error => !/Network Error|ERR_FAILED/.test(error)), [], 'Missing images raise no error');
            await context.close();
        }

        // ------------------------------------------------------------ opening image, then back to the carousel
        await tab('wardrobe');
        await admin.locator('[data-key="intro_image"] input[type=file]').setInputFiles(images + '/entree.png');
        await press(200);
        {
            const { context, page, errors } = await open();
            await expect(page.locator('.louzir-wear-intro')).toHaveClass(/is-active/);
            await expect(page.locator('.louzir-look-intro')).toBeVisible();
            await page.screenshot({ path: shots + '/wardrobe-intro.png' });
            await page.locator('.louzir-outfit-card').first().dispatchEvent('click');
            await expect(page.locator('.louzir-look:visible h2')).toHaveText('Nuit marine');
            await expect(page.locator('.louzir-wear.is-active')).toHaveAttribute('data-wear', '0');
            equal(errors, [], 'No opening image errors');
            await context.close();
        }
        await admin.locator('input[name="hero-version"][value="carousel"]').check({ force: true });
        await press(200);
        {
            const { context, page, errors } = await open();
            await expect(page.locator('.louzir-carousel')).toBeVisible();
            equal(await page.locator('.louzir-slide').count(), 3, 'The existing carousel returns with its slides');
            equal(await page.locator('.louzir-wardrobe').count(), 0, 'The wardrobe is gone');
            check((await page.locator('.louzir-slide h2').first().textContent()).includes('Coton du matin'), 'Order and texts reach the storefront');
            equal(errors, [], 'No carousel errors');
            await context.close();
        }
        // Delete the outfits: their files leave the disk too.
        await tab('wardrobe');
        for (let i = 0; i < 3; i++) {
            const expand = admin.locator('[data-outfit]').first().locator('button[aria-expanded]');
            if (await expand.getAttribute('aria-expanded') === 'false') await expand.click();
            await admin.locator('[data-outfit]').first().getByRole('button', { name: 'Supprimer la tenue' }).click();
            await admin.locator('button.primary-button:visible').last().click();
            await expect(admin.locator('[data-outfit]')).toHaveCount(2 - i);
        }
        await admin.locator('[data-key="intro_image"]').getByRole('button', { name: 'Supprimer' }).click();
        await press(200);
        equal(adminErrors.filter(error => !/422/.test(error)), [], 'No admin JavaScript errors at the end');
    } finally {
        await browser.close();
    }
    console.log('Wardrobe: ' + checks + ' browser checks passed.');
})().catch(error => { console.error(error); process.exitCode = 1; });
