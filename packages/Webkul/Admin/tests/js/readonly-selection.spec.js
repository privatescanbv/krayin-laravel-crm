// View Person: readonly weergavewaarden en telefoon/e-mail in de kaart moeten met de muis te
// selecteren en te kopiëren zijn (ticket #793). Laadt de echte gebouwde admin-CSS (./build.sh),
// geen Laravel nodig. Readonly velden volgen x-adminc::components.field (de class zelf toetst
// PersonViewTextSelectionTest); de telefoon/e-mail-links komen uit de echte entity-card-Blade en
// draaien met de echte v-selectable-link-directive in Vue.
// Run: cd packages/Webkul/Admin && npm run build && npm test
import { test, expect } from '@playwright/test';
import { existsSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../..', import.meta.url));
const buildDir = fileURLToPath(new URL('../../../../../public/admin/build/', import.meta.url));

function builtCss() {
    const manifestPath = `${buildDir}manifest.json`;

    if (! existsSync(manifestPath)) {
        throw new Error(`Geen admin-build gevonden (${manifestPath}); draai eerst npm run build.`);
    }

    const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));

    return readFileSync(`${buildDir}${manifest['src/Resources/assets/css/app.css'].file}`, 'utf8');
}

const floatingLabel = 'absolute left-0 top-4 ml-2 z-10 -translate-y-6 max-w-[80%] overflow-auto text-ellipsis text-xs pointer-events-none bg-gradient-to-t from-neutral-bg to-white px-1';

function field(name, label, value, extraClass = 'readonly-value') {
    return `<div class="relative mb-4">
        <input type="text" name="${name}" value="${value}" readonly class="${extraClass} peer placeholder:text-transparent">
        <label class="${floatingLabel}">${label}</label>
    </div>`;
}

// Via http://localhost (secure context), zodat navigator.clipboard het echte klembord leest.
// withVue: monteert #app met Vue en de echte v-selectable-link-directive (zoals app.js).
async function mount(page, body, { withVue = false, withDirective = true } = {}) {
    const vue = withVue ? `<script src="/vue.js"></script>
        <script type="module">
            import SelectableLink from '/selectable-link.js';
            const app = Vue.createApp({});
            ${withDirective ? "app.directive('selectable-link', SelectableLink);" : "app.directive('selectable-link', {});"}
            app.mount('#app');
            window.vueMounted = true;
        </script>` : '';
    const html = `<!doctype html><html><head><style>${builtCss()}</style></head>
        <body><div id="app" style="width: 1024px; padding: 24px">${body}</div>${vue}</body></html>`;

    await page.route('http://localhost/', (route) => route.fulfill({ contentType: 'text/html', body: html }));
    await page.route('http://localhost/vue.js', (route) => route.fulfill({ path: `${root}node_modules/vue/dist/vue.global.js` }));
    await page.route('http://localhost/selectable-link.js', (route) => route.fulfill({
        contentType: 'text/javascript',
        path: `${root}src/Resources/assets/js/directives/selectable-link.js`,
    }));
    await page.goto('http://localhost/');

    if (withVue) {
        await page.waitForFunction(() => window.vueMounted === true);
    }
}

// Begint net binnen de linkerrand; endMargin > 0 eindigt net voorbij de tekst.
async function dragAcross(page, locator, endMargin = -2) {
    const box = await locator.boundingBox();
    const y = box.y + box.height / 2;

    await page.mouse.move(box.x + 1, y);
    await page.mouse.down();
    await page.mouse.move(box.x + box.width / 2, y, { steps: 5 });
    await page.mouse.move(box.x + box.width + endMargin, y, { steps: 5 });
    await page.mouse.up();
}

async function copiedText(page, context) {
    if (context.browser()?.browserType().name() === 'chromium') {
        await context.grantPermissions(['clipboard-read', 'clipboard-write']);
        await page.keyboard.press('ControlOrMeta+c');

        return page.evaluate(() => navigator.clipboard.readText());
    }

    // Firefox geeft geen clipboard-leesrecht in tests: controleer wat het copy-event zou kopiëren.
    return page.evaluate(() => {
        const el = document.activeElement;

        if (el && 'selectionStart' in el && el.selectionStart !== null && el.selectionEnd > el.selectionStart) {
            return el.value.substring(el.selectionStart, el.selectionEnd);
        }

        return window.getSelection().toString();
    });
}

for (const [name, label, value] of [
    ['first_name', 'Voornaam', 'Testa'],
    ['last_name', 'Achternaam', 'Voorbeeld'],
    ['street', 'Straat en huisnummer', 'Teststraat 12'],
    ['postal_code', 'Postcode', '1234 AB'],
    ['city', 'Woonplaats', 'Teststad'],
    ['country', 'Land', 'Nederland'],
    ['phone', 'Telefoonnummer', '+31612345678'],
    ['email', 'E-mailadres', 'testa@example.test'],
    ['preferred_language', 'Voorkeurstaal', 'Nederlands'],
]) {
    test(`readonly ${label} is met slepen te selecteren en te kopiëren`, async ({ page, context }) => {
        await mount(page, field(name, label, value));
        const input = page.locator(`input[name=${name}]`);

        await dragAcross(page, input);

        expect(await copiedText(page, context)).toBe(value);
    });
}

test('readonly weergavewaarde blijft onwijzigbaar', async ({ page }) => {
    await mount(page, field('postal_code', 'Postcode', '1234 AB'));
    const input = page.locator('input[name=postal_code]');

    await input.click();
    await page.keyboard.type('9999 ZZ');
    await page.keyboard.press('Backspace');

    await expect(input).toHaveValue('1234 AB');
});

test('oude situatie: readonly invoer zonder readonly-value (bijv. inline lookup) blijft onklikbaar', async ({ page }) => {
    await mount(page, field('lookup', 'Organisatie', 'Testbedrijf', '')
        + '<select name="status" readonly><option>Actief</option></select>');

    for (const selector of ['input[name=lookup]', 'select[name=status]']) {
        expect(await page.locator(selector).evaluate((el) => getComputedStyle(el).pointerEvents)).toBe('none');
    }
});

// De echte <a>-links (telefoon/e-mail, ook "Overige contactgegevens") uit entity-card.blade.php,
// met de Blade-expressies vervangen door fictieve waarden.
const entityCard = readFileSync(fileURLToPath(new URL('../../../../../resources/views/adminc/components/entity-card.blade.php', import.meta.url)), 'utf8');
const cardLinks = entityCard.match(/<a v-selectable-link[\s\S]*?<\/a>/g);

function cardLink(index, value, label = 'mobiel') {
    return cardLinks[index]
        .replace(/\{\{\s*\$\w+\['value'\][^}]*\}\}/g, value)
        .replace(/\{\{\s*\$\w+\['label'\][^}]*\}\}/g, label)
        .replace(/^\s*@\w+.*$/gm, '');
}

const card = `<div class="contact-panel flex flex-col gap-2" id="card">
    <h3 class="text-md font-bold">Testa Voorbeeld</h3>
    <div class="contact-row"><span class="contact-icon"></span><span>01-02-1980</span></div>
    ${cardLink(0, '+31612345678')}
    ${cardLink(1, 'testa@example.test')}
    <div class="contact-extra">
        ${cardLink(2, '+31201234567', 'werk')}
        ${cardLink(3, 'werk@example.test', 'werk')}
    </div>
</div>`;

const cardValues = [
    ['+31612345678', 'tel:+31612345678'],
    ['testa@example.test', 'mailto:testa@example.test'],
    ['+31201234567', 'tel:+31201234567'],
    ['werk@example.test', 'mailto:werk@example.test'],
];

// Houdt elke navigatie tegen en noteert welke clicks de link zouden volgen.
async function recordFollowedLinks(page) {
    await page.evaluate(() => {
        window.followed = [];
        document.addEventListener('click', (event) => {
            const link = event.target.closest('a');

            if (link) {
                if (! event.defaultPrevented) {
                    window.followed.push(link.getAttribute('href'));
                }

                event.preventDefault();
            }
        });
    });
}

const followedLinks = (page) => page.evaluate(() => window.followed);

test('kaart: alle telefoon- en e-maillinks in de Blade hebben v-selectable-link en draggable=false', () => {
    expect(entityCard.match(/href="(tel|mailto):/g)).toHaveLength(4);
    expect(cardLinks).toHaveLength(4);

    for (const link of cardLinks) {
        expect(link).toMatch(/^<a v-selectable-link draggable="false" href="(tel|mailto):/);
    }
});

test('slepen over de kaart selecteert naam t/m e-mail en volgt geen link', async ({ page, context }) => {
    await mount(page, card, { withVue: true });
    await recordFollowedLinks(page);
    const name = await page.getByText('Testa Voorbeeld').boundingBox();
    const email = await page.getByText('testa@example.test').boundingBox();

    await page.mouse.move(name.x + 1, name.y + name.height / 2);
    await page.mouse.down();
    await page.mouse.move(email.x + email.width - 1, email.y + email.height / 2, { steps: 10 });
    await page.mouse.up();

    const copied = await copiedText(page, context);

    for (const part of ['Testa Voorbeeld', '01-02-1980', '+31612345678', 'testa@example.test']) {
        expect(copied).toContain(part);
    }
    expect(await followedLinks(page)).toEqual([]);
});

for (const [value] of cardValues) {
    test(`${value} in de kaart is apart te selecteren zonder de link te volgen`, async ({ page, context }) => {
        await mount(page, card, { withVue: true });
        await recordFollowedLinks(page);

        await dragAcross(page, page.locator('a', { hasText: value }).locator('span', { hasText: value }).first(), 3);

        expect((await copiedText(page, context)).trim()).toBe(value);
        expect(await followedLinks(page)).toEqual([]);
    });

    test(`deel van ${value} selecteren volgt de link niet`, async ({ page }) => {
        await mount(page, card, { withVue: true });
        await recordFollowedLinks(page);
        const box = await page.locator('a', { hasText: value }).locator('span', { hasText: value }).first().boundingBox();
        const y = box.y + box.height / 2;

        await page.mouse.move(box.x + box.width * 0.35, y);
        await page.mouse.down();
        await page.mouse.move(box.x + box.width * 0.7, y, { steps: 5 });
        await page.mouse.up();

        expect((await page.evaluate(() => window.getSelection().toString())).length).toBeGreaterThan(0);
        expect(await followedLinks(page)).toEqual([]);
    });
}

test('dubbel- en driemaal klikken op e-mail: alleen de eerste (enkele) klik volgt de link', async ({ page }) => {
    await mount(page, card, { withVue: true });
    await recordFollowedLinks(page);
    const email = page.getByText('testa@example.test');

    await email.dblclick();
    expect(await page.evaluate(() => window.getSelection().toString())).not.toBe('');
    expect(await followedLinks(page)).toEqual(['mailto:testa@example.test']);

    await page.mouse.click(0, 0);
    await email.click({ clickCount: 3 });
    expect(await followedLinks(page)).toEqual(['mailto:testa@example.test', 'mailto:testa@example.test']);
});

test('enkele klik op telefoon en e-mail volgt nog de link, ook na een selectie elders', async ({ page, context }) => {
    await mount(page, card, { withVue: true });
    await recordFollowedLinks(page);

    await dragAcross(page, page.getByText('Testa Voorbeeld'));
    expect(await copiedText(page, context)).toContain('Testa');

    for (const [value] of cardValues) {
        await page.locator('a', { hasText: value }).locator('span', { hasText: value }).first().click();
    }

    expect(await followedLinks(page)).toEqual(cardValues.map(([, href]) => href));
});

test('oude situatie: zonder de directive volgt slepen over het telefoonnummer de link', async ({ page }) => {
    await mount(page, card, { withVue: true, withDirective: false });
    await recordFollowedLinks(page);

    await dragAcross(page, page.locator('.contact-value', { hasText: '+31612345678' }), 3);

    expect(await page.evaluate(() => window.getSelection().toString())).toContain('+31612345678');
    expect(await followedLinks(page)).toEqual(['tel:+31612345678']);
});

test('oude situatie: zonder de contact-link-regel start slepen over een link geen selectie', async ({ page, browserName }) => {
    test.skip(browserName !== 'chromium', 'Linksleep in plaats van selectie is Chromium/Edge-gedrag.');
    await mount(page, card.replaceAll('draggable="false"', '') + '<style>.contact-link { -webkit-user-drag: auto; user-select: auto; }</style>');

    await dragAcross(page, page.locator('.contact-value', { hasText: '+31612345678' }), 3);

    expect(await page.evaluate(() => window.getSelection().toString())).toBe('');
});
