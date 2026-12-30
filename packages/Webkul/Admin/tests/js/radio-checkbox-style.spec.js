// Keuzerondjes en vinkvakjes zonder eigen class mogen niet de brede invoervak-stijl van de globale
// input-regel in app.css krijgen (ticket #282: relevantiekeuze bij publiceren van een infokaart).
// Laadt de echte gebouwde admin-CSS en de echte fieldset uit show.blade.php; geen Laravel nodig.
// Run: cd packages/Webkul/Admin && npm run build && npm test
import { test, expect } from '@playwright/test';
import { existsSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const buildDir = fileURLToPath(new URL('../../../../../public/admin/build/', import.meta.url));
const showBlade = fileURLToPath(new URL('../../../../../resources/views/adminc/info_cards/show.blade.php', import.meta.url));

function builtCss() {
    const manifestPath = `${buildDir}manifest.json`;

    if (! existsSync(manifestPath)) {
        throw new Error(`Geen admin-build gevonden (${manifestPath}); draai eerst npm run build.`);
    }

    const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));

    return readFileSync(`${buildDir}${manifest['src/Resources/assets/css/app.css'].file}`, 'utf8');
}

function relevanceFieldset() {
    const match = readFileSync(showBlade, 'utf8').match(/<fieldset>[\s\S]*?<\/fieldset>/);

    if (! match) {
        throw new Error('Relevantie-fieldset niet gevonden in show.blade.php');
    }

    return match[0];
}

async function mount(page, body) {
    const html = `<!doctype html><html><head><style>${builtCss()}</style></head>
        <body><div id="app" style="width: 1024px; padding: 24px">${body}</div></body></html>`;

    await page.setContent(html);
}

async function expectCompactControl(locator) {
    const box = await locator.boundingBox();

    expect(box.width).toBeLessThanOrEqual(24);
    expect(box.height).toBeLessThanOrEqual(24);
    await expect(locator).toHaveCSS('padding', '0px');
}

test('relevantiekeuze bij publiceren toont gewone keuzerondjes met het label op één regel', async ({ page }) => {
    await mount(page, `<form class="flex flex-col gap-2 rounded-md border p-3 text-sm">${relevanceFieldset()}</form>`);

    const yes = page.locator('input[name="is_relevant_change"][value="1"]');
    const no = page.locator('input[name="is_relevant_change"][value="0"]');

    await expectCompactControl(yes);
    await expectCompactControl(no);

    for (const label of [page.locator('label', { has: yes }), page.locator('label', { has: no })]) {
        const box = await label.boundingBox();

        expect(box.height).toBeLessThanOrEqual(30);
    }

    await page.getByText('Ja, de patiënt moet dit opnieuw lezen').click();
    await expect(yes).toBeChecked();
    await expectCompactControl(yes);
});

test('kaal vinkvakje en kaal keuzerondje krijgen geen invoervak-stijl', async ({ page }) => {
    await mount(page, `
        <label><input type="checkbox" id="kaal-vink"> Vink</label>
        <label><input type="radio" id="kaal-rond" checked> Rond</label>
        <label><input type="radio" id="form-rond" class="form-radio"> Rond met class</label>`);

    await expectCompactControl(page.locator('#kaal-vink'));
    await expectCompactControl(page.locator('#kaal-rond'));
    await expectCompactControl(page.locator('#form-rond'));
});

test('tekstvelden en velden zonder type houden de globale invoervak-stijl', async ({ page }) => {
    await mount(page, `
        <div style="width: 400px">
            <input type="text" id="tekst">
            <input id="zonder-type">
            <input type="number" id="getal">
        </div>`);

    for (const id of ['#tekst', '#zonder-type', '#getal']) {
        const box = await page.locator(id).boundingBox();

        expect(box.width).toBeGreaterThan(390);
        await expect(page.locator(id)).toHaveCSS('display', 'block');
    }
});
