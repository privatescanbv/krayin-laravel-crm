// View Person: readonly weergavewaarden en telefoon/e-mail in de kaart moeten met de muis te
// selecteren en te kopiëren zijn (ticket #793). Laadt de echte gebouwde admin-CSS (./build.sh),
// geen Laravel nodig. De markup volgt x-adminc::components.field en adminc/components/entity-card.
// Run: cd packages/Webkul/Admin && npm run build && npm test
import { test, expect } from '@playwright/test';
import { existsSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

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
async function mount(page, body) {
    const html = `<!doctype html><html><head><style>${builtCss()}</style></head>
        <body><div id="app" style="width: 1024px; padding: 24px">${body}</div></body></html>`;

    await page.route('http://localhost/', (route) => route.fulfill({ contentType: 'text/html', body: html }));
    await page.goto('http://localhost/');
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

const card = `<div class="contact-panel flex flex-col gap-2" id="card">
    <h3 class="text-md font-bold">Testa Voorbeeld</h3>
    <div class="contact-row"><span class="contact-icon"></span><span>01-02-1980</span></div>
    <a draggable="false" href="tel:+31612345678" class="contact-link"><span class="contact-icon"></span><span class="contact-value">+31612345678</span></a>
    <a draggable="false" href="mailto:testa@example.test" class="contact-link"><span class="contact-icon"></span><span class="contact-value">testa@example.test</span></a>
</div>`;

test('slepen over de kaart selecteert naam t/m e-mail', async ({ page, context }) => {
    await mount(page, card);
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
});

for (const value of ['+31612345678', 'testa@example.test']) {
    test(`${value} in de kaart is apart te selecteren`, async ({ page, context }) => {
        await mount(page, card);

        await dragAcross(page, page.locator('.contact-value', { hasText: value }), 3);

        expect((await copiedText(page, context)).trim()).toBe(value);
    });
}

test('oude situatie: zonder de contact-link-regel start slepen over een link geen selectie', async ({ page, browserName }) => {
    test.skip(browserName !== 'chromium', 'Linksleep in plaats van selectie is Chromium/Edge-gedrag.');
    await mount(page, card + '<style>.contact-link { -webkit-user-drag: auto; user-select: auto; }</style>');

    await dragAcross(page, page.locator('.contact-value', { hasText: '+31612345678' }), 3);

    expect(await page.evaluate(() => window.getSelection().toString())).toBe('');
});

test('enkele klik op telefoon en e-mail volgt nog de link', async ({ page }) => {
    await mount(page, card);
    await page.evaluate(() => {
        window.followed = [];
        document.addEventListener('click', (event) => {
            const link = event.target.closest('a');

            if (link) {
                window.followed.push(link.getAttribute('href'));
                event.preventDefault();
            }
        });
    });

    await page.getByText('+31612345678').click();
    await page.getByText('testa@example.test').click();

    expect(await page.evaluate(() => window.followed)).toEqual(['tel:+31612345678', 'mailto:testa@example.test']);
});
