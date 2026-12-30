// Durchlauf im echten Browser: Einrichtung, Editor, Übersetzung, Kontakt, Claude, Versionen.
// node tests/e2e/run.js            startet eine frische Kopie auf dem eingebauten PHP-Server
// BASE=http://host/pfad node …     prüft eine schon laufende, noch nicht eingerichtete Kopie
// SHOTS=ordner node …              legt Bildschirmfotos ab
'use strict';
const { chromium } = require('playwright');
const { spawn } = require('node:child_process');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const crypto = require('node:crypto');
const assert = require('node:assert/strict');

const root = path.resolve(__dirname, '../..');
const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'easycms-'));
const shots = process.env.SHOTS;
let base = process.env.BASE;
let server;

async function serve() {
  for (const f of ['app', 'assets', 'index.php']) fs.cpSync(path.join(root, f), path.join(dir, f), { recursive: true });
  for (const f of ['data', 'uploads', 'tests']) fs.mkdirSync(path.join(dir, f));
  fs.copyFileSync(path.join(root, 'tests/router.php'), path.join(dir, 'tests/router.php'));
  const port = 20000 + crypto.randomInt(20000);
  base = `http://127.0.0.1:${port}`;
  server = spawn('php', ['-d', 'error_log=' + path.join(dir, 'error.log'), '-S', `127.0.0.1:${port}`, '-t', dir, path.join(dir, 'tests/router.php')], { env: { ...process.env, PHP_CLI_SERVER_WORKERS: '4' }, stdio: 'ignore' });
  for (let i = 0; i < 50; i++) {
    if (await fetch(base + '/install').then((r) => r.ok, () => false)) return;
    await new Promise((r) => setTimeout(r, 100));
  }
  throw new Error('Der PHP-Server startet nicht.');
}

/** Kleines PNG, damit kein Testbild im Repo liegen muss. */
function png(w, h2, [r, g, b]) {
  const zlib = require('node:zlib');
  const row = Buffer.concat([Buffer.from([0]), Buffer.alloc(w * 3).map((_, i) => [r, g, b][i % 3])]);
  const chunk = (type, data) => {
    const body = Buffer.concat([Buffer.from(type), data]);
    const len = Buffer.alloc(4); len.writeUInt32BE(data.length);
    const crc = Buffer.alloc(4); crc.writeUInt32BE(zlib.crc32(body));
    return Buffer.concat([len, body, crc]);
  };
  const head = Buffer.alloc(13); head.writeUInt32BE(w, 0); head.writeUInt32BE(h2, 4); head[8] = 8; head[9] = 2;
  return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), chunk('IHDR', head), chunk('IDAT', zlib.deflateSync(Buffer.concat(Array(h2).fill(row)))), chunk('IEND', Buffer.alloc(0))]);
}

(async () => {
  if (!base) await serve();
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1360, height: 860 }, locale: 'de-DE' });
  const page = await ctx.newPage();
  page.setDefaultTimeout(5000);
  const problems = [];
  const watch = (p) => {
    // Playwright bliebe an der Frage „Seite wirklich verlassen?“ hängen. Sie darf nur kommen, wenn noch etwas ungespeichert ist.
    p.on('dialog', async (d) => { if (d.type() === 'beforeunload') { problems.push(`Beim Verlassen von ${p.url()} war noch etwas ungespeichert: ${await p.locator('.save-state').textContent({ timeout: 500 }).catch(() => '?')}`); await d.accept().catch(() => {}); } else if (p.listenerCount('dialog') === 1) await d.dismiss(); });
    p.on('pageerror', (e) => problems.push(`Skriptfehler auf ${p.url()}: ${e.message}`));
    p.on('console', (m) => { if (m.type() === 'error' && !/status of (401|403|404|409|422|429)/.test(m.text())) problems.push(`${p.url()}: ${m.text()}`); });
    p.on('response', (r) => { if (r.status() >= 500) problems.push(`${r.status()} ${r.url()}`); });
  };
  watch(page);
  const shot = async (name, p = page, full = false) => { if (shots) { fs.mkdirSync(shots, { recursive: true }); await p.screenshot({ path: path.join(shots, name + '.png'), fullPage: full }); } };
  const step = async (name, fn) => {
    const at = Date.now();
    try { await fn(); console.log(`ok   ${name} (${Date.now() - at} ms)`); } catch (e) { await page.screenshot({ path: path.join(dir, 'fehler.png') }).catch(() => {}); console.error(`FEHLER ${name}\n${e.stack}\nBild: ${dir}/fehler.png`); throw e; }
  };
  const ready = (p = page) => p.frameLocator('.stage iframe').locator('html[data-wired]').waitFor({ state: 'attached' });
  const saved = () => page.waitForFunction(() => ['Entwurf gespeichert', 'Alles gespeichert'].includes(document.querySelector('.save-state').textContent));
  const row = (title) => page.locator('.entries li').filter({ has: page.getByRole('link', { name: title, exact: true }) });
  const publish = async () => { await saved(); await page.evaluate(() => document.querySelector('.toast')?.remove()); await page.getByRole('button', { name: 'Veröffentlichen', exact: true }).click(); await page.locator('.toast', { hasText: 'Veröffentlicht.' }).waitFor(); };
  const visitor = await (await browser.newContext({ locale: 'de-DE' })).newPage();
  visitor.setDefaultTimeout(5000);
  watch(visitor);
  const admin = 'ada@example.org';

  await step('Einrichtung', async () => {
    await page.goto(base + '/');
    await shot('01-einrichtung');
    await page.getByLabel('Name der Website').fill('Bäckerei Huber');
    await page.getByLabel('Dein Name').fill('Ada Huber');
    await page.getByLabel('Deine E-Mail-Adresse').fill(admin);
    await page.getByLabel('Passwort').fill('brot und butter 7');
    await page.getByRole('button', { name: 'Website anlegen' }).click();
    await page.getByRole('heading', { name: /Willkommen, Ada Huber/ }).waitFor();
    await shot('02-uebersicht', page, true);
    await visitor.goto(base + '/');
    assert.match(await visitor.title(), /Bäckerei Huber/);
    await shot('03-website', visitor, true);
  });

  await step('Startseite ändern und veröffentlichen', async () => {
    await page.getByRole('link', { name: 'Startseite bearbeiten' }).click();
    await page.getByRole('button', { name: 'Formular', exact: true }).click(); // merkt sich der Browser für die nächsten Schritte
    const frame = page.frameLocator('.stage iframe');
    await ready();
    await frame.locator('h1').first().click();
    const heading = page.locator('.card.is-open').getByLabel('Überschrift', { exact: true });
    await heading.fill('Brot, das nach Brot schmeckt');
    await frame.getByText('Brot, das nach Brot schmeckt').waitFor();
    await saved();
    await shot('04-editor');
    await visitor.reload();
    assert.equal(await visitor.getByText('Brot, das nach Brot schmeckt').count(), 0, 'Entwurf darf noch nicht online sein');
    await publish();
    await visitor.reload();
    await visitor.getByRole('heading', { name: 'Brot, das nach Brot schmeckt' }).waitFor();
  });

  await step('Neue Seite mit Bild, Text, Link und Tabelle', async () => {
    await page.goto(base + '/admin/pages');
    await shot('05-seiten', page, true);
    await page.getByLabel('Titel der neuen Seite').fill('Unsere Brote');
    await page.getByRole('button', { name: 'Seite anlegen' }).click();
    const frame = page.frameLocator('.stage iframe');
    await page.getByRole('button', { name: 'Baustein hinzufügen', exact: true }).click();
    await shot('06-baustein-waehlen');
    await page.locator('dialog').getByRole('button', { name: /^Bild und Text/ }).click();
    await page.locator('.card.is-open').getByRole('button', { name: 'Bild auswählen' }).click();
    await page.getByLabel('Neu hochladen').setInputFiles({ name: 'roggen.png', mimeType: 'image/png', buffer: png(900, 600, [176, 118, 62]) });
    await page.getByLabel(/Bildbeschreibung für Menschen/).fill('Ein Laib Roggenbrot');
    const rich = page.locator('.card.is-open .rich');
    await rich.click();
    await page.keyboard.type('Unser Roggenbrot ruht 24 Stunden.');
    await page.keyboard.press('Home');
    await page.keyboard.press('Shift+End');
    await page.getByRole('button', { name: 'Fett', exact: true }).click();
    await page.getByRole('button', { name: 'Link setzen oder ändern' }).click();
    await page.locator('dialog select').selectOption({ label: 'Kontakt' });
    await page.getByRole('button', { name: 'Übernehmen' }).click();
    await saved();
    await frame.locator('main strong').waitFor();
    assert.match(await frame.locator('main a').first().getAttribute('href'), /kontakt$/);
    await frame.locator('img[alt="Ein Laib Roggenbrot"]').waitFor();
    // zweiter Baustein, löschen, zurückholen, verschieben
    await page.locator('.add-last').click();
    await page.locator('dialog').getByRole('button', { name: /^Fragen und Antworten/ }).click();
    await page.getByLabel('Frage', { exact: true }).fill('Gibt es glutenfreies Brot?');
    await page.locator('.card.is-open').getByRole('button', { name: 'Löschen', exact: true }).click();
    assert.equal(await page.locator('.card').count(), 2);
    await page.getByRole('button', { name: 'Rückgängig' }).click();
    assert.equal(await page.locator('.card').count(), 3);
    // Direkt an der zugeklappten Karte löschen und über die Meldung zurückholen
    await page.locator('.card').last().getByRole('button', { name: /^Fragen und Antworten.* löschen$/ }).click();
    assert.equal(await page.locator('.card').count(), 2);
    await page.locator('.toast').getByRole('button', { name: 'Zurückholen' }).click();
    assert.equal(await page.locator('.card').count(), 3);
    await page.locator('.card').first().locator('.card-toggle').click();
    await page.locator('.card.is-open').getByRole('button', { name: 'Löschen', exact: true }).click(); // leerer Text vom Anlegen
    await page.locator('.card').nth(1).getByRole('button', { name: /nach oben/ }).click();
    assert.match(await page.locator('.card').first().innerText(), /Fragen/);
    await shot('07-seite-bearbeiten');
    await publish();
    await visitor.goto(base + '/unsere-brote');
    await visitor.getByText('Gibt es glutenfreies Brot?').click();
    await visitor.locator('img[alt="Ein Laib Roggenbrot"]').waitFor();
    assert.ok(await visitor.locator('main img').evaluate((i) => i.complete && i.naturalWidth > 0), 'Bild lädt');
    await visitor.getByRole('navigation').first().getByRole('link', { name: 'Unsere Brote' }).waitFor();
    await shot('08-neue-seite', visitor, true);
  });

  // Bausteine auf der Seite, von oben nach unten, ohne die in Spalten
  const order = () => page.frameLocator('.stage iframe').locator('main > [data-block]').evaluateAll((l) => l.map((x) => x.dataset.type));
  const cols = () => page.frameLocator('.stage iframe').locator('.col').evaluateAll((l) => l.map((c) => [...c.querySelectorAll(':scope > [data-block]')].map((x) => x.dataset.type)));
  const settle = async () => { await saved(); await page.waitForTimeout(80); };
  /** Zieht mit der Maus, in Schritten wie eine Hand. */
  const drag = async (from, to, dy = 0) => {
    const a = await from.boundingBox(); const b = await to.boundingBox();
    await page.mouse.move(a.x + 12, a.y + a.height / 2);
    await page.mouse.down();
    await page.mouse.move(a.x + 30, a.y + a.height / 2 + 12, { steps: 3 });
    await page.mouse.move(b.x + b.width / 2, b.y + b.height / 2 + dy, { steps: 12 });
    await page.mouse.up();
  };

  await step('Seiteneditor: schreiben, ziehen, Spalten, rückgängig', async () => {
    await page.goto(base + '/admin/pages');
    await page.getByLabel('Titel der neuen Seite').fill('Werkstatt');
    await page.getByRole('button', { name: 'Seite anlegen' }).click();
    await page.getByRole('button', { name: 'Seite', exact: true }).click();
    const frame = page.frameLocator('.stage iframe');
    const ui = frame.locator('#cms-ui');
    await ready();
    // Text direkt auf der Seite
    await frame.locator('[data-type=text] [data-edit=text]').click();
    await page.keyboard.type('Hier riecht es nach Holz.');
    await page.keyboard.press('Shift+Home');
    await ui.getByRole('button', { name: 'Fett', exact: true }).click();
    await ui.getByRole('button', { name: 'Link setzen oder ändern' }).click();
    await page.locator('dialog select').selectOption({ label: 'Kontakt' });
    await page.getByRole('button', { name: 'Übernehmen' }).click();
    await frame.locator('h1').click();
    await page.keyboard.press('End');
    await page.keyboard.type(' und Laden');
    await page.keyboard.press('Enter');
    await settle();
    assert.equal(await frame.locator('h1').innerText(), 'Werkstatt und Laden');
    assert.match(await frame.locator('main strong a, main a strong').first().innerText(), /Holz/);
    assert.equal(await page.locator('.title-input').count() ? await page.locator('.title-input').inputValue() : 'Werkstatt und Laden', 'Werkstatt und Laden');
    // Einfügen durch Klick und durch Ziehen aus der Auswahl
    const kind = (name) => page.locator('.palette').getByRole('button', { name, exact: true });
    await kind('Spalten').click();
    await frame.locator('.block-columns').waitFor();
    await settle();
    await page.getByRole('button', { name: 'Alle Bausteine' }).click();
    await drag(kind('Zitat'), frame.locator('.col').nth(0));
    await frame.locator('.col .block-quote').waitFor();
    await settle();
    await page.getByRole('button', { name: 'Alle Bausteine' }).click();
    await drag(kind('Aufruf mit Button'), frame.locator('[data-type=text]').first(), -30);
    await frame.locator('.block-cta').waitFor();
    await settle();
    assert.deepEqual(await order(), ['cta', 'text', 'columns']);
    // Am Griff in die zweite Spalte
    await frame.locator('[data-type=text]').first().click();
    await shot('21-seiteneditor');
    await drag(ui.locator('.grip').first(), frame.locator('.col').nth(1));
    await settle();
    assert.deepEqual(await order(), ['cta', 'columns']);
    assert.deepEqual(await cols(), [['quote'], ['text']]);
    await shot('22-spalten');
    // Spalten passen nicht in Spalten: Der Baustein landet darunter oder darüber, nie darin.
    await frame.locator('.block-columns').click({ position: { x: 3, y: 3 } });
    // Escape bricht ab
    const grip = await ui.locator('.grip').first().boundingBox();
    await page.mouse.move(grip.x + 8, grip.y + 8);
    await page.mouse.down();
    await page.mouse.move(grip.x + 60, grip.y - 160, { steps: 5 });
    await page.keyboard.press('Escape');
    await page.mouse.up();
    assert.deepEqual(await order(), ['cta', 'columns']);
    // Rückgängig und wiederholen
    await page.getByRole('button', { name: 'Rückgängig', exact: true }).click();
    await settle();
    assert.deepEqual(await order(), ['cta', 'text', 'columns']);
    await page.keyboard.press('Control+Shift+z');
    await settle();
    assert.deepEqual(await cols(), [['quote'], ['text']]);
    // Nur mit der Tastatur: auswählen, verschieben, schreiben, löschen
    await frame.locator('.block-cta').focus();
    await page.keyboard.press('Alt+ArrowDown');
    await settle();
    assert.deepEqual(await order(), ['columns', 'cta']);
    await page.keyboard.press('Enter');
    await page.keyboard.type('Komm vorbei');
    await page.keyboard.press('Escape');
    await page.keyboard.press('Alt+ArrowUp');
    await settle();
    assert.deepEqual(await order(), ['cta', 'columns']);
    assert.equal(await frame.locator('.block-cta h2').innerText(), 'Komm vorbei');
    // Ohne Ziehen in eine Spalte und wieder heraus
    await page.getByLabel('Verschieben nach').selectOption({ label: 'Spalten 1, Spalte 1' });
    await settle();
    assert.deepEqual(await cols(), [['quote', 'cta'], ['text']]);
    await page.getByLabel('Verschieben nach').selectOption({ label: 'Seite' });
    await settle();
    assert.equal((await order()).length, 2);
    await page.locator('.side').getByRole('button', { name: 'Verdoppeln' }).click();
    await settle();
    assert.equal((await order()).filter((x) => x === 'cta').length, 2);
    await page.locator('.side').getByRole('button', { name: 'Löschen', exact: true }).click();
    await settle();
    assert.equal((await order()).filter((x) => x === 'cta').length, 1);
    // Löschen in der Leiste am Baustein, auch mitten im Schreiben und in einer Spalte
    const both = await cols();
    const bin = frame.locator('#cms-ui').getByRole('button', { name: /löschen$/ });
    await frame.locator('.col .block-quote [data-edit="text"]').click();
    await shot('46-loeschen');
    await bin.click();
    await settle();
    assert.deepEqual(await cols(), [[], ['text']]);
    await page.locator('.toast').getByRole('button', { name: 'Zurückholen' }).click();
    await settle();
    assert.deepEqual(await cols(), both);
    await frame.locator('.block-quote.is-selected').waitFor();
    // Nach einer weiteren Änderung nähme „Zurückholen“ das Falsche zurück
    await frame.locator('.block-cta').focus();
    await bin.click();
    await settle();
    assert.equal((await order()).includes('cta'), false);
    await frame.locator('.col .block-quote').focus();
    await bin.click();
    await settle();
    assert.equal(await page.locator('.toast').count(), 1);
    await page.getByRole('button', { name: 'Rückgängig', exact: true }).click();
    await page.getByRole('button', { name: 'Rückgängig', exact: true }).click();
    await settle();
    assert.equal(await page.locator('.toast').count(), 0);
    assert.deepEqual(await cols(), both);
    // Bild tauschen
    await page.getByRole('button', { name: 'Alle Bausteine' }).click().catch(() => {});
    await kind('Bild').click();
    await frame.locator('.block-image [data-pick]').click();
    await page.locator('dialog .pick button').first().click();
    await frame.locator('.block-image img').waitFor();
    // Das Formular zeigt dieselben Inhalte, auch die in den Spalten
    await settle();
    await page.getByRole('button', { name: 'Formular', exact: true }).click();
    await page.locator('.card', { hasText: 'Spalten' }).first().locator('.card-toggle').first().click();
    assert.equal(await page.locator('.card .card').count(), 2);
    await shot('23-formular-spalten');
    await publish();
    await visitor.goto(base + '/werkstatt-und-laden');
    await visitor.locator('.col').nth(1).getByText('Hier riecht es nach Holz.').waitFor();
    assert.equal(await visitor.locator('[data-edit],[data-block],.ghost,.empty-hint').count(), 0, 'Marken des Editors gehören nicht auf die Website');
    await shot('24-spalten-online', visitor, true);
  });

  await step('Seiteneditor: nichts Geschriebenes geht verloren', async () => {
    await page.goto(base + '/admin/pages');
    await page.getByLabel('Titel der neuen Seite').fill('Sauerteig');
    await page.getByRole('button', { name: 'Seite anlegen' }).click();
    await page.getByRole('button', { name: 'Seite', exact: true }).click();
    const frame = page.frameLocator('.stage iframe');
    const ui = frame.locator('#cms-ui');
    const side = page.locator('.side');
    const wrong = [];
    const check = async (name, fn) => { try { await fn(); } catch (e) { wrong.push(`${name}: ${e.message.split('\n').slice(0, 6).join(' ')}`); } };
    const put = async (name) => {
      if (await side.getByRole('button', { name: 'Alle Bausteine' }).count()) await side.getByRole('button', { name: 'Alle Bausteine' }).click();
      await page.locator('.palette').getByRole('button', { name, exact: true }).click();
      await settle();
    };
    const again = async () => { await settle(); await page.reload(); await frame.locator('main [data-block]').first().waitFor(); await frame.locator('.is-editing, #cms-ui').first().waitFor({ state: 'attached' }); };

    await put('Zitat');
    const quote = frame.locator('.block-quote [data-edit=text]');
    await check('Zeilenumbruch bleibt', async () => {
      await quote.click();
      await page.keyboard.type('Zeile eins');
      await page.keyboard.press('Enter');
      await page.keyboard.type('Zeile zwei');
      await page.keyboard.press('Escape');
      await settle();
      assert.equal(await quote.innerText(), 'Zeile eins\nZeile zwei');
    });
    await again();
    await check('Seite mit Zeilenumbruch bleibt bearbeitbar', async () => {
      assert.equal(await quote.innerText(), 'Zeile eins\nZeile zwei');
      await quote.click();
      await ui.locator('.grip').waitFor();
      await page.keyboard.press('Control+End');
      await page.keyboard.type(' und mehr');
      await page.keyboard.press('Escape');
      await again();
      assert.equal(await quote.innerText(), 'Zeile eins\nZeile zwei und mehr');
    });

    await put('Karten');
    const card = frame.locator('.block-cards [data-edit="items.0.text"]');
    await check('Aus der Seitenleiste sofort auf der Seite', async () => {
      await side.getByLabel('Text', { exact: true }).fill('Mit Sauerteig gebacken');
      await card.click();
      await page.keyboard.press('End');
      await page.keyboard.type(' und Liebe');
      await page.keyboard.press('Escape');
      await settle();
      assert.equal(await card.innerText(), 'Mit Sauerteig gebacken und Liebe');
      assert.equal(await side.getByLabel('Text', { exact: true }).inputValue(), 'Mit Sauerteig gebacken und Liebe');
    });
    await check('Von der Seite sofort in der Seitenleiste', async () => {
      await card.click();
      await page.keyboard.press('End');
      await page.keyboard.type('!');
      await side.getByLabel('Text', { exact: true }).click();
      await page.keyboard.press('End');
      await page.keyboard.type('?');
      await settle();
      assert.equal(await card.innerText(), 'Mit Sauerteig gebacken und Liebe!?');
    });
    await check('Bild aus der Seitenleiste erscheint', async () => {
      await frame.locator('.block-cards [data-edit="items.0.title"]').click();
      await side.getByRole('button', { name: 'Bild auswählen' }).click();
      await page.locator('dialog .pick button').first().click();
      await frame.locator('.block-cards img').waitFor({ timeout: 2500 });
    });
    await check('Vom Formular direkt auf die Seite', async () => {
      await page.getByRole('button', { name: 'Formular', exact: true }).click();
      await page.locator('.card.is-open').getByLabel('Text', { exact: true }).fill('Frisch');
      await page.getByRole('button', { name: 'Seite', exact: true }).click();
      await card.click();
      await page.keyboard.press('End');
      await page.keyboard.type(' vom Ofen');
      await page.keyboard.press('Escape');
      await settle();
      assert.equal(await card.innerText(), 'Frisch vom Ofen');
    });
    await page.keyboard.press('Escape');

    await put('Text');
    const text = frame.locator('.block-text [data-edit=text]').last();
    await check('Tabelle nach einer Liste', async () => {
      await text.click();
      await ui.getByRole('button', { name: 'Liste mit Punkten' }).click();
      await page.keyboard.type('Eins');
      await page.keyboard.press('Enter');
      await page.keyboard.press('Enter');
      await page.keyboard.type('danach');
      await page.keyboard.press('Enter');
      await ui.getByRole('button', { name: 'Tabelle einfügen' }).click();
      await frame.locator('.block-text td').first().click();
      await page.keyboard.type('Brot');
      await page.keyboard.press('Tab');
      await page.keyboard.type('3 €');
      await page.keyboard.press('Escape');
      await settle();
      assert.deepEqual(await frame.locator('.block-text td').allInnerTexts().then((l) => l.slice(0, 2)), ['Brot', '3 €']);
      assert.deepEqual(await text.evaluate((x) => [...x.children].map((c) => c.tagName).slice(0, 2)), ['UL', 'P']);
    });
    await put('Text');
    await check('Nach Rückgängig weiterschreiben', async () => {
      await text.click();
      await page.keyboard.type('Erst das');
      await page.waitForTimeout(1300);
      await page.keyboard.type(' und falsch');
      await page.keyboard.press('Control+z');
      await page.keyboard.type(' dann dies');
      await page.keyboard.press('Escape');
      await settle();
      assert.equal(await text.innerText(), 'Erst das dann dies');
    });
    await put('Text');
    await check('Adresse ohne https', async () => {
      await text.click();
      await page.keyboard.type('Beispiel');
      await page.keyboard.press('Shift+Home');
      await ui.getByRole('button', { name: 'Link setzen oder ändern' }).click();
      const free = page.locator('dialog').getByLabel('Wohin führt er?: Adresse');
      await page.locator('dialog select').selectOption('*');
      await free.fill('kein link');
      await page.getByRole('button', { name: 'Übernehmen' }).click();
      assert.equal(await page.locator('dialog[open]').count(), 1, 'Eine ungültige Adresse wird nicht still verworfen');
      await free.fill('www.example.org');
      await page.getByRole('button', { name: 'Übernehmen' }).click();
      await page.keyboard.press('Escape');
      await settle();
      assert.equal(await text.locator('a').getAttribute('data-href').catch(() => null) ?? await text.locator('a').getAttribute('href'), 'https://www.example.org');
    });
    if (await page.locator('dialog[open]').count()) await page.keyboard.press('Escape');

    await put('Aufruf mit Button');
    const cta = frame.locator('.block-cta');
    await check('Mit Tab durch alle Texte', async () => {
      await cta.focus();
      await page.keyboard.press('Enter');
      await page.keyboard.type('Komm');
      await page.keyboard.press('Tab');
      await page.keyboard.type('Wir backen');
      await page.keyboard.press('Shift+Tab');
      await page.keyboard.press('End');
      await page.keyboard.type(' vorbei');
      await page.keyboard.press('Escape');
      await settle();
      assert.equal(await cta.locator('h2').innerText(), 'Komm vorbei');
      assert.equal(await cta.locator('[data-edit=text]').innerText(), 'Wir backen');
    });
    await check('Button ohne Ziel wird erklärt', async () => {
      await side.getByLabel('Beschriftung des Buttons').fill('Anrufen');
      await settle();
      await side.getByText('Der Button erscheint erst, wenn auch ein Ziel gewählt ist.').waitFor({ timeout: 1000 });
    });
    await page.setViewportSize({ width: 1360, height: 860 });
    await page.getByRole('button', { name: 'Handy', exact: true }).click();
    await check('Handy-Vorschau passt ins Fenster', async () => assert.equal(await page.evaluate(() => document.documentElement.scrollHeight - innerHeight), 0));
    await page.getByRole('button', { name: 'Computer', exact: true }).click();
    assert.deepEqual(wrong, []);
    await publish();
    await visitor.goto(base + '/sauerteig');
    assert.equal(await visitor.locator('.block-quote [class], .block-quote p, .block-quote blockquote').first().innerText().then((t) => t.includes('Zeile eins\nZeile zwei')), true);
    assert.equal(await visitor.getByRole('link', { name: 'Beispiel' }).getAttribute('href'), 'https://www.example.org');
    assert.equal(await visitor.locator('td').first().innerText(), 'Brot');
    await page.getByRole('button', { name: 'Formular', exact: true }).click();
  });

  await step('Seiteneditor: Einfügen, Rückgängig und langsame Verbindung', async () => {
    await page.goto(base + '/admin/pages');
    await page.getByLabel('Titel der neuen Seite').fill('Netz');
    await page.getByRole('button', { name: 'Seite anlegen' }).click();
    const frame = page.frameLocator('.stage iframe');
    const side = page.locator('.side');
    const mode = (name) => page.getByRole('button', { name, exact: true }).click();
    await mode('Seite');
    const wrong = [];
    const check = async (name, fn) => { try { await fn(); } catch (e) { wrong.push(`${name}: ${e.message.split('\n').slice(0, 6).join(' ')}`); } };
    const put = async (name) => {
      if (await side.getByRole('button', { name: 'Alle Bausteine' }).count()) await side.getByRole('button', { name: 'Alle Bausteine' }).click();
      await page.locator('.palette').getByRole('button', { name, exact: true }).click();
      await settle();
    };
    const paste = (el, type, value) => el.evaluate((x, [t, v]) => { const data = new DataTransfer(); data.setData(t, v); x.dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true })); }, [type, value]);
    const type = (s) => page.keyboard.type(s);
    const key = (s) => page.keyboard.press(s);
    const reload = async () => { await settle(); await page.reload(); await frame.locator('main [data-block]').first().waitFor(); };
    const title = frame.locator('h1');
    await put('Zitat');
    const quote = frame.locator('.block-quote [data-edit=text]');
    await check('Mehrere Zeilen einfügen', async () => {
      await quote.click();
      await paste(quote, 'text/plain', 'Mo 8-12\nDi 9-13\n\nMi zu');
      await type('!');
      await reload();
      assert.equal(await quote.innerText(), 'Mo 8-12\nDi 9-13\n\nMi zu!');
    });
    await check('Schreibmarke nach Rückgängig', async () => {
      await title.click(); await key('Control+a');
      await type('Wir backen'); await page.waitForTimeout(1250); await type(' Kuchen');
      await key('Control+z'); await type(' Brot');
      await settle();
      assert.equal(await title.innerText(), 'Wir backen Brot');
      await key('End'); await key('Enter');
    });
    await put('Text');
    const text = frame.locator('.block-text [data-edit=text]').last();
    await check('Rückgängig eines Absatzes', async () => {
      await text.click(); await type('eins'); await key('Enter'); await type('zwei'); await page.waitForTimeout(1250);
      await key('Enter'); await key('Control+z'); await type('!');
      await settle();
      assert.match(await text.innerText(), /eins\s+zwei!/);
    });
    await check('Umbrüche und Leerzeichen aus dem Formular', async () => {
      await mode('Formular');
      await reload();
      await page.locator('.card-toggle', { hasText: 'Zitat' }).click();
      await page.locator('.card.is-open textarea').first().fill('Montag\nDienstag   frei');
      await mode('Seite');
      await quote.click(); await key('Control+End'); await type('!');
      await settle();
      await mode('Formular');
      assert.equal(await page.locator('.card.is-open textarea').first().inputValue(), 'Montag\nDienstag   frei!');
      await mode('Seite');
    });
    await check('Emoji an der Längengrenze', async () => {
      await title.click(); await key('Control+a');
      await paste(title, 'text/plain', 'x'.repeat(199) + '😀');
      assert.equal(await title.innerText(), 'x'.repeat(199));
      await settle();
      await key('Control+a'); await type('Netz');
      await settle();
    });
    await check('Interner Link übersteht Ausschneiden und Einfügen', async () => {
      await text.click(); await key('Control+a');
      await paste(text, 'text/html', '<p><a href="http://127.0.0.1/kontakt" data-href="page:2">Kontakt</a></p>');
      await settle();
      await mode('Formular');
      assert.equal(await page.locator('.card.is-open .rich a').getAttribute('href'), 'page:2');
      await mode('Seite');
    });
    await check('Überschrift aus einem Listenpunkt, Tabelle in einer Tabelle', async () => {
      const ui = frame.locator('#cms-ui');
      await text.click(); await key('Control+a'); await key('Delete');
      await ui.getByRole('button', { name: 'Liste mit Punkten' }).click();
      await type('Oben');
      await ui.getByRole('button', { name: 'Überschrift', exact: true }).click();
      await key('End'); await key('Enter');
      await ui.getByRole('button', { name: 'Tabelle einfügen' }).click();
      await text.locator('td').first().click(); await type('Innen');
      await ui.getByRole('button', { name: 'Tabelle einfügen' }).click();
      await text.locator('table').nth(1).locator('td').first().click(); await type('Darunter');
      await reload();
      assert.equal(await text.locator('h2').innerText(), 'Oben');
      assert.deepEqual(await text.locator('tr').count(), 6);
      assert.equal(await text.locator('table').nth(1).locator('td').first().innerText(), 'Darunter');
    });
    await check('Schreiben, bevor Schriften und Bilder geladen sind', async () => {
      await settle();
      await page.route(/\.woff2$/, async (r) => { await new Promise((ok) => setTimeout(ok, 2500)); await r.continue().catch(() => {}); });
      await page.goto(page.url().replace(/#.*/, '') + '&langsam=1', { waitUntil: 'commit' });
      await title.waitFor();
      await page.waitForTimeout(400);
      await title.click({ timeout: 1000 }); await key('End'); await type(' früh');
      await page.unroute(/\.woff2$/);
      await settle();
      assert.match(await title.innerText(), / früh$/);
      await key('Control+z');
    });
    await check('Schreiben während eines langsamen Veröffentlichens', async () => {
      await page.route('**/api/publish', async (r) => { await new Promise((ok) => setTimeout(ok, 1000)); await r.continue(); });
      await mode('Veröffentlichen');
      await title.click(); await key('End'); await type(' langsam');
      await page.locator('.toast', { hasText: 'Veröffentlicht.' }).waitFor();
      await page.waitForFunction(() => document.querySelector('.save-state').textContent === 'Entwurf gespeichert');
      assert.equal(await page.locator('.conflict').isVisible(), false);
      await page.unroute('**/api/publish');
    });
    await check('Verlorene Antwort ist kein Konflikt', async () => {
      let once = true;
      await page.route('**/api/save', async (r) => { if (!once) return r.continue(); once = false; await r.fetch(); return r.abort(); });
      await title.click(); await key('End'); await type(' A');
      await page.waitForFunction(() => document.querySelector('.save-state').classList.contains('is-error'));
      await type('B');
      await page.waitForFunction(() => document.querySelector('.save-state').textContent === 'Entwurf gespeichert');
      assert.equal(await page.locator('.conflict').isVisible(), false);
      assert.equal((await title.innerText()).replace(' früh', ''), 'Netz langsam AB');
      await page.unroute('**/api/save');
    });
    await check('Ein Stand, den der Server ablehnt, hält den nächsten nicht auf', async () => {
      await page.route('**/api/save', (r) => (r.request().postData().includes('BOOM') ? r.fulfill({ status: 500, json: {} }) : r.continue()));
      await title.click(); await key('End'); await type('BOOM');
      await page.waitForFunction(() => document.querySelector('.save-state').classList.contains('is-error'));
      for (let i = 0; i < 4; i++) await key('Backspace');
      await type(' gut');
      await saved();
      await page.unroute('**/api/save');
    });
    await check('Nach Funkloch mit leerem Titel', async () => {
      await page.route('**/api/save', (r) => r.abort());
      await title.click(); await key('Control+a'); await key('Delete');
      await page.waitForFunction(() => document.querySelector('.save-state').classList.contains('is-error'));
      await type('Netz wieder da');
      await page.unroute('**/api/save');
      await saved();
    });
    await check('Rückgängig in einer neuen Zeile', async () => {
      for (const [el, want] of [[quote, 'eins\nX'], [text, 'eins\n\nX']]) {
        await el.click(); await key('Control+a'); await key('Delete');
        await type('eins'); await key('Enter'); await page.waitForTimeout(1250); await type('zwei');
        await key('Control+z'); await type('X');
        await settle();
        assert.equal(await el.innerText(), want);
      }
    });
    await check('Einfügen mit Umbruch am Ende', async () => {
      await quote.click(); await key('Control+a');
      await paste(quote, 'text/plain', 'a\nb\n');
      await type('c');
      await settle();
      assert.equal(await quote.innerText(), 'a\nb\nc');
    });
    if (await page.locator('.conflict').isVisible()) await page.getByRole('button', { name: 'Meine Fassung behalten' }).click();
    assert.deepEqual(wrong, []);
    problems.splice(0, problems.length, ...problems.filter((x) => !/ERR_FAILED|(^| )500 |status of 500/.test(x))); // absichtlich verlorene und abgelehnte Anfragen
    await mode('Formular');
    await publish();
  });

  await step('Eingefügtes aus dem Web wird gesäubert', async () => {
    await page.goto(base + '/admin/pages');
    await page.getByRole('link', { name: 'Unsere Brote' }).click();
    await page.locator('.card-toggle').nth(1).click();
    const rich = page.locator('.card.is-open .rich');
    await rich.evaluate((el) => {
      el.focus();
      getSelection().selectAllChildren(el);
      const data = new DataTransfer();
      data.setData('text/html', '<h1 style="color:red">Aus Word</h1><div onclick="x()">Text <span class="y">hier</span><img src=x onerror=alert(1)></div><script>alert(1)</' + 'script>');
      el.dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
    });
    const html = await rich.innerHTML();
    assert.match(html, /Aus Word/);
    assert.doesNotMatch(html, /style|onclick|script|img|class/);
    await publish();
  });

  await step('Zwei Fenster: nichts wird still überschrieben', async () => {
    const other = await ctx.newPage();
    await other.goto(page.url());
    await other.locator('.title-input').fill('Unsere Brote und Semmeln');
    await other.waitForFunction(() => document.querySelector('.save-state').textContent === 'Entwurf gespeichert');
    await page.locator('.title-input').fill('Brote');
    await page.locator('.conflict').getByRole('button', { name: 'Neuen Stand laden' }).waitFor();
    await shot('09-konflikt');
    await page.getByRole('button', { name: 'Neuen Stand laden' }).click();
    await page.waitForFunction(() => document.querySelector('.title-input')?.value === 'Unsere Brote und Semmeln');
    await other.close();
    await publish();
  });

  await step('Abgemeldet beim Schreiben: nach neuer Anmeldung geht es weiter', async () => {
    const editor = page.url();
    const input = page.locator('.title-input');
    const old = await input.inputValue();
    await ctx.clearCookies({ name: 'easycms' });
    await input.fill('Trotz Abmeldung gesichert');
    await page.locator('.save-state', { hasText: 'Du bist abgemeldet' }).waitFor();
    const tab = await ctx.newPage();
    await tab.goto(base + '/admin/login');
    await tab.getByLabel('E-Mail-Adresse').fill(admin);
    await tab.locator('input[type=password]').fill('brot und butter 7');
    await tab.keyboard.press('Enter');
    await tab.waitForURL(/\/admin\/?$/);
    await tab.close();
    await page.locator('.save-state', { hasText: 'Entwurf gespeichert' }).waitFor({ timeout: 9000 });
    await page.goto(editor);
    assert.equal(await input.inputValue(), 'Trotz Abmeldung gesichert');
    await input.fill(old);
    await saved();
  });

  await step('Versionen: ältere Fassung zurückholen', async () => {
    await page.locator('.bar details.menu summary').click();
    await page.getByRole('link', { name: 'Versionen' }).click();
    assert.ok(await page.locator('.versions li').count() >= 3);
    await page.locator('.versions li').last().getByRole('link').click();
    await shot('10-versionen');
    await page.getByRole('button', { name: 'Diese Version wieder online stellen' }).click();
    await visitor.goto(base + '/unsere-brote');
    await visitor.getByText('Unser Roggenbrot ruht 24 Stunden.').waitFor();
  });

  await step('Passwort vergessen: Code per FTP, neues Passwort', async () => {
    const data = process.env.DATA || (server && path.join(dir, 'data'));
    if (!data) { console.log('     übersprungen: DATA nennt keinen Datenordner'); return; }
    const c = await browser.newContext({ locale: 'de-DE' });
    const p = await c.newPage();
    p.setDefaultTimeout(5000);
    watch(p);
    await p.goto(base + '/admin/forgot');
    await p.locator('summary').click();
    fs.writeFileSync(path.join(data, 'passwort-zuruecksetzen.txt'), await p.locator('code').innerText());
    await p.getByLabel('E-Mail-Adresse').fill(admin);
    await p.getByRole('button', { name: 'Link anfordern' }).click();
    await p.locator('input[type=password]').fill('brot und butter 7');
    await p.getByRole('button', { name: 'Passwort speichern' }).click();
    await p.waitForURL(/\/admin\/login/);
    await c.close();
    // Ein neues Passwort beendet alle Anmeldungen.
    await page.goto(base + '/admin/login');
    await page.getByLabel('E-Mail-Adresse').fill(admin);
    await page.locator('input[type=password]').fill('brot und butter 7');
    await page.keyboard.press('Enter');
    await page.locator('.rail').waitFor();
  });

  await step('Zweite Sprache', async () => {
    await page.goto(base + '/admin/settings');
    await page.getByLabel('English').check();
    await page.getByRole('button', { name: 'Einstellungen speichern' }).click();
    await page.getByText('Einstellungen gespeichert.').waitFor();
    await shot('11-einstellungen', page, true);
    await page.goto(base + '/admin/pages');
    await row('Unsere Brote').getByRole('link', { name: 'English' }).click();
    await page.getByRole('button', { name: 'Fassung auf English anlegen' }).click();
    await page.locator('.title-input').fill('Our breads');
    await publish();
    await visitor.goto(base + '/unsere-brote');
    await visitor.locator('.langs a', { hasText: 'English' }).click();
    assert.equal(new URL(visitor.url()).pathname, new URL(base + '/en/our-breads').pathname);
    assert.equal(await visitor.locator('html').getAttribute('lang'), 'en');
  });

  await step('Beitrag veröffentlichen', async () => {
    await page.goto(base + '/admin/posts');
    await page.getByLabel('Titel des neuen Beitrags').fill('Sommerfest am 12. Juli');
    await page.getByRole('button', { name: 'Beitrag anlegen' }).click();
    await publish();
    await visitor.goto(base + '/');
    await visitor.getByRole('navigation').first().getByRole('link', { name: 'Neuigkeiten' }).click();
    await visitor.getByRole('link', { name: 'Sommerfest am 12. Juli' }).first().click();
    await visitor.getByRole('heading', { name: 'Sommerfest am 12. Juli' }).waitFor();
  });

  await step('Kontaktformular', async () => {
    await visitor.goto(base + '/kontakt');
    await visitor.waitForTimeout(3200); // schneller schickt nur ein Programm ab
    await visitor.getByLabel('Name', { exact: true }).fill('Grace');
    await visitor.getByLabel(/E-Mail/).fill('grace@example.net');
    await visitor.getByLabel('Nachricht').fill('Backt ihr auch sonntags?');
    await shot('12-kontakt', visitor, true);
    await visitor.getByRole('button', { name: /senden/i }).click();
    await visitor.locator('.notice.ok').waitFor();
    await page.goto(base + '/admin');
    await page.locator('.count').waitFor();
    await page.getByRole('link', { name: /Nachrichten/ }).click();
    await page.getByText('Backt ihr auch sonntags?').waitFor();
    await shot('13-nachrichten');
  });

  await step('Design', async () => {
    await page.goto(base + '/admin/design');
    await page.getByRole('radio', { name: /^Nacht/ }).check();
    const preview = page.frameLocator('#design-preview');
    await preview.locator('html.style-nacht').waitFor();
    await shot('14-design');
    await page.getByRole('radio', { name: /^Magazin/ }).check();
    await page.getByRole('button', { name: 'Design übernehmen' }).click();
    await visitor.goto(base + '/');
    await visitor.locator('html.style-magazin').waitFor({ state: 'attached' });
    if (shots) {
      for (const style of ['klar', 'warm', 'magazin', 'nacht', 'atelier', 'garten', 'fest', 'salon', 'werkstatt', 'abend']) {
        await page.locator(`input[value=${style}]`).check();
        await page.getByRole('button', { name: 'Design übernehmen' }).click();
        await page.getByText('Das neue Design ist online.').waitFor();
        await visitor.goto(base + '/');
        await shot(`20-stil-${style}`, visitor, true);
      }
    }
  });

  await step('Jeder Baustein von Hand: Leeres ist erreichbar, Geschriebenes sofort zu sehen', async () => {
    await page.goto(base + '/admin/pages');
    await page.getByLabel('Titel der neuen Seite').fill('Alle Bausteine von Hand');
    await page.getByRole('button', { name: 'Seite anlegen' }).click();
    await ready();
    const form = await page.locator('.side').isHidden();
    if (form) { await page.getByRole('button', { name: 'Seite', exact: true }).click(); await ready(); }
    const frame = page.frameLocator('.stage iframe');
    const side = page.locator('.side');
    const back = side.getByRole('button', { name: 'Alle Bausteine' });
    if (await back.count()) await back.click();
    const names = (await page.locator('.palette button').evaluateAll((l) => l.map((b) => b.getAttribute('aria-label') || b.querySelector('strong,span')?.textContent || b.textContent)));
    assert.ok(names.length >= 24, `Nur ${names.length} Bausteine in der Auswahl`);
    for (const [name, type] of [['Buttons', 'buttons'], ['Titelbereich', 'hero'], ['Aufruf mit Button', 'cta'], ['Karussell', 'carousel'], ['Bild und Text', 'image_text'], ['Karten', 'cards'], ['Preise', 'prices'], ['Vorteile', 'features'], ['Zahlen', 'stats'], ['Kundenstimmen', 'testimonials'],
      ['Ablauf', 'steps'], ['Team', 'team'], ['Fragen und Antworten', 'faq'], ['Downloads', 'files'], ['Zitat', 'quote'], ['Galerie', 'gallery'], ['Logoleiste', 'logos'], ['Neueste Beiträge', 'news'], ['Kontaktformular', 'contact'], ['Bild', 'image'], ['Video', 'video']]) {
      if (await back.count()) await back.click();
      await page.locator('.palette').getByRole('button', { name, exact: true }).click();
      const block = frame.locator(`[data-type="${type}"]`);
      await block.waitFor();
      await settle();
      // Jedes leere Feld lässt sich anklicken und beschreiben
      const paths = await block.locator('[data-edit]').evaluateAll((l) => l.filter((x) => x.offsetParent).map((x) => x.dataset.edit));
      assert.equal(new Set(paths).size, paths.length, `${name}: ein Feld steht doppelt da (${paths})`);
      for (const path of paths) {
        const at = block.locator(`[data-edit="${path}"]`);
        if ((await at.textContent()).trim()) continue;
        await at.click();
        await page.keyboard.type('Probe');
        assert.match(await at.textContent(), /Probe/, `${name}: ${path}`);
      }
      const label = side.getByLabel(/^Beschriftung|^Titel des Videos/).first();
      if (await label.count()) {
        await label.fill('Von Hand');
        await settle();
        await block.getByText('Von Hand', { exact: true }).first().waitFor();
      }
      assert.doesNotMatch(await block.innerText(), /noch leer/, name);
      for (const pick of await block.locator('.ghost-image').all()) await pick.click({ trial: true });
      await side.getByRole('button', { name: 'Löschen', exact: true }).click();
      await block.waitFor({ state: 'detached' });
    }
    // Der Weg bis zur Website: Beschriftung, Hinweis, Ziel, online
    if (await back.count()) await back.click();
    await page.locator('.palette').getByRole('button', { name: 'Buttons', exact: true }).click();
    const row = frame.locator('.block-buttons');
    await side.getByLabel('Beschriftung').fill('Jetzt anfragen');
    await settle();
    assert.equal(await row.locator('a').getAttribute('data-missing'), 'Ziel fehlt');
    await shot('39-button-ohne-ziel');
    await side.getByRole('combobox', { name: 'Ziel', exact: true }).selectOption({ label: 'Andere Adresse, E-Mail oder Telefon' });
    await side.getByLabel('Ziel: Adresse').fill('info@example.org');
    await side.getByLabel('Aussehen').focus();
    await settle();
    await row.locator('a:not([data-missing])').waitFor();
    if (form) await page.getByRole('button', { name: 'Formular', exact: true }).click();
    await publish();
    await visitor.goto(base + '/alle-bausteine-von-hand');
    assert.equal(await visitor.getByRole('link', { name: 'Jetzt anfragen', exact: true }).getAttribute('href'), 'mailto:info@example.org');
  });

  await step('Gestalten: Vorlage, Titelbild, Karussell, Symbole, Hintergründe', async () => {
    await page.goto(base + '/admin/pages');
    await page.getByLabel('Titel der neuen Seite').fill('Willkommen');
    await page.getByRole('radio', { name: 'Startseite', exact: true }).check();
    await page.getByRole('button', { name: 'Seite anlegen' }).click();
    await ready();
    const form = await page.locator('.side').isHidden();
    if (form) { await page.getByRole('button', { name: 'Seite', exact: true }).click(); await ready(); }
    const frame = page.frameLocator('.stage iframe');
    const side = page.locator('.side');
    const all = async () => { if (await side.getByRole('button', { name: 'Alle Bausteine' }).count()) await side.getByRole('button', { name: 'Alle Bausteine' }).click(); };
    const kind = async (name) => { await all(); await page.locator('.palette').getByRole('button', { name, exact: true }).click(); await settle(); };
    const upload = async (button, name, color) => {
      await button.click();
      await page.getByLabel('Neu hochladen').setInputFiles({ name, mimeType: 'image/png', buffer: png(1200, 800, color) });
      await page.getByLabel(/Bildbeschreibung für Menschen/).waitFor({ state: 'detached' }).catch(() => {});
      await settle();
    };
    assert.deepEqual(await order(), ['hero', 'features', 'image_text', 'testimonials', 'cta']);
    await shot('40-vorlage');
    // Titelbereich: Anordnung wechseln, nur passende Felder sind zu sehen
    await frame.locator('.block-hero').click({ position: { x: 4, y: 4 } });
    await side.getByLabel('Anordnung').selectOption({ label: 'Text in der Mitte' });
    await settle();
    await side.getByRole('combobox', { name: 'Hintergrund', exact: true }).waitFor();
    await side.getByLabel('Anordnung').selectOption({ label: 'Großes Bild mit Text darauf' });
    await settle();
    assert.equal(await side.getByRole('combobox', { name: 'Hintergrund', exact: true }).count(), 0);
    await upload(side.getByRole('button', { name: 'Bild auswählen' }).first(), 'tal.png', [70, 110, 90]);
    await frame.locator('.block-hero.is-full img').waitFor();
    // Hintergrund mit Akzentfarbe: Text und Symbole bleiben lesbar
    await frame.locator('.block-features h2').click();
    await side.getByRole('combobox', { name: 'Hintergrund', exact: true }).focus(); // beendet das Schreiben auf der Seite
    await side.getByRole('combobox', { name: 'Hintergrund', exact: true }).selectOption({ label: 'Akzentfarbe' });
    await settle();
    await frame.locator('.block-features.e-tone-accent').waitFor();
    await side.locator('.icon-field summary').first().click();
    const drawn = () => frame.locator('.e-features li').first().locator('svg').evaluate((x) => x.innerHTML);
    const icon = await drawn();
    await shot('41-symbole');
    await side.locator('.icon-field').first().locator('[data-icon=leaf]').click();
    await settle();
    assert.notEqual(await drawn(), icon);
    // Karussell mit drei Bildern
    await kind('Karussell');
    for (const [i, c] of [[0, [180, 90, 60]], [1, [60, 90, 180]], [2, [90, 150, 90]]]) {
      const item = side.getByRole('group', { name: `Bild ${i + 1}`, exact: true });
      if (!await item.count()) await side.getByRole('button', { name: 'Bild hinzufügen' }).click();
      await item.getByLabel('Titel').fill(`Ansicht ${i + 1}`);
      await upload(item.getByRole('button', { name: 'Bild auswählen' }), `ansicht${i}.png`, c);
    }
    await frame.locator('.e-slide').nth(1).waitFor();
    // Auf der Seite schreiben, auch im zweiten Bild: Es bleibt dabei stehen
    await frame.locator('[data-slide="1"]').click();
    await frame.locator('.e-slide-at', { hasText: '2 / 3' }).waitFor();
    await frame.locator('.e-slide').nth(1).locator('h3').click();
    await page.keyboard.press('End');
    await page.keyboard.type(' vom See');
    await settle();
    assert.match(await frame.locator('.e-slide').nth(1).innerText(), /Ansicht 2 vom See/);
    assert.match(await frame.locator('.e-slide-at').innerText(), /2 \/ 3/);
    await shot('42-karussell');
    assert.ok((await order()).includes('carousel'));
    if (form) await page.getByRole('button', { name: 'Formular', exact: true }).click();
    await publish();
    await visitor.goto(base + '/willkommen');
    const box = visitor.locator('.e-carousel');
    await box.getByRole('button', { name: 'Nächstes Bild' }).click();
    await visitor.locator('.e-slide-at', { hasText: '2 / 3' }).waitFor();
    await box.locator('.e-slides').focus();
    await visitor.keyboard.press('ArrowLeft');
    await visitor.locator('.e-slide-at', { hasText: '1 / 3' }).waitFor();
    // Schnell hintereinander: Jeder Druck zählt
    await visitor.waitForTimeout(800);
    await visitor.keyboard.press('ArrowRight');
    await visitor.keyboard.press('ArrowRight');
    await visitor.locator('.e-slide-at', { hasText: '3 / 3' }).waitFor();
    await shot('43-willkommen', visitor, true);
    // Neuer Stil bringt passende Farbe und Schrift mit, der Seitenkopf liegt über dem Bild
    await page.goto(base + '/admin/design');
    const accent = await page.getByLabel('Akzentfarbe').inputValue();
    await page.getByRole('radio', { name: /^Garten/ }).check();
    assert.notEqual(await page.getByLabel('Akzentfarbe').inputValue(), accent);
    await page.getByLabel('Seitenkopf').selectOption({ label: 'Über dem großen Titelbild' });
    await page.frameLocator('#design-preview').locator('html.style-garten body.head-over').waitFor();
    await shot('44-design-garten');
    await page.getByRole('button', { name: 'Design übernehmen' }).click();
    await page.getByText('Das neue Design ist online.').waitFor();
    await visitor.goto(base + '/willkommen');
    const top = async (sel) => (await visitor.locator(sel).first().boundingBox()).y;
    assert.equal(await top('.block-hero'), 0, 'Das Titelbild beginnt ganz oben, unter dem Seitenkopf');
    await shot('45-garten', visitor, true);
    await page.getByRole('radio', { name: /^Magazin/ }).check();
    await page.getByLabel('Seitenkopf').selectOption({ label: 'Name links, Menü rechts' });
    await page.getByRole('button', { name: 'Design übernehmen' }).click();
    await page.getByText('Das neue Design ist online.').waitFor();
  });

  let token;
  const mcp = async (method, params) => {
    const r = await fetch(base + '/mcp', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream', ...(token ? { Authorization: `Bearer ${token}` } : {}) }, body: JSON.stringify({ jsonrpc: '2.0', id: 1, method, params }) });
    return { status: r.status, head: r.headers, body: await r.json().catch(() => null) };
  };
  await step('Claude verbinden wie in claude.ai', async () => {
    const first = await mcp('initialize', {});
    assert.equal(first.status, 401);
    const metaUrl = first.head.get('www-authenticate').match(/resource_metadata="([^"]+)"/)[1];
    const resource = await fetch(metaUrl).then((r) => r.json());
    const issuer = new URL(resource.authorization_servers[0]);
    const meta = await fetch(`${issuer.origin}/.well-known/oauth-authorization-server${issuer.pathname.replace(/\/$/, '')}`).then((r) => (r.ok ? r.json() : fetch(`${issuer.href.replace(/\/$/, '')}/.well-known/oauth-authorization-server`).then((x) => x.json())));
    const callback = 'https://claude.ai/api/mcp/auth_callback';
    const client = await fetch(meta.registration_endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ client_name: 'Claude', redirect_uris: [callback], token_endpoint_auth_method: 'none', grant_types: ['authorization_code', 'refresh_token'], response_types: ['code'] }) }).then((r) => r.json());
    const verifier = crypto.randomBytes(32).toString('base64url');
    const q = new URLSearchParams({ response_type: 'code', client_id: client.client_id, redirect_uri: callback, state: 'xyz', code_challenge: crypto.createHash('sha256').update(verifier).digest('base64url'), code_challenge_method: 'S256', resource: resource.resource });
    await page.goto(`${meta.authorization_endpoint}?${q}`);
    await shot('15-zustimmung');
    // Die Antwort lesen, ihr aber nicht folgen: Der Test darf das echte claude.ai nicht ansprechen.
    const sent = new Promise((done) => page.route('**/oauth/authorize', async (r) => {
      const res = await r.fetch({ maxRedirects: 0 });
      done(res.headers().location);
      await r.fulfill({ status: 200, contentType: 'text/html; charset=utf-8', body: 'Zurück in Claude' });
    }));
    await page.getByRole('button', { name: 'Verbinden' }).click();
    const back = new URL(await sent).searchParams;
    await page.unroute('**/oauth/authorize');
    assert.equal(back.get('state'), 'xyz');
    await page.getByText('Zurück in Claude').waitFor();
    const tokens = await fetch(meta.token_endpoint, { method: 'POST', body: new URLSearchParams({ grant_type: 'authorization_code', code: back.get('code'), client_id: client.client_id, redirect_uri: callback, code_verifier: verifier, resource: resource.resource }) }).then((r) => r.json());
    token = tokens.access_token;
    assert.ok(token && tokens.refresh_token);
  });

  await step('Claude ändert die Website, Mensch nimmt es zurück', async () => {
    const init = await mcp('initialize', { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'Claude', version: '1' } });
    assert.ok(init.body.result.capabilities.tools);
    const { tools } = (await mcp('tools/list', {})).body.result;
    assert.ok(tools.length >= 15);
    const call = async (name, args) => { const r = (await mcp('tools/call', { name, arguments: args })).body.result; assert.ok(!r.isError, JSON.stringify(r)); return JSON.parse(r.content[0].text); };
    const made = await call('create_page', { lang: 'de', title: 'Öffnungszeiten', blocks: [{ type: 'text', text: '<p>Samstags jetzt bis 14 Uhr.</p>' }], nav: 'main' });
    assert.ok(made);
    await visitor.goto(base + '/oeffnungszeiten');
    await visitor.getByText('Samstags jetzt bis 14 Uhr.').waitFor();
    // Claude gestaltet ein Thema und baut Bausteine, einen mit Skript
    const theme = await call('save_theme', { name: 'Backstube', base: 'warm', accent: '#a33b12', colors: { bg: '#fffaf0', soft: '#f6e7cd', text: '#2b1a10', muted: '#6a4b35', line: '#e0c9a6' }, heading_font: 'bricolage', corners: 'none' });
    await visitor.goto(base + '/');
    assert.notEqual(await visitor.evaluate(() => getComputedStyle(document.body).backgroundColor), 'rgb(255, 250, 240)');
    await call('update_design', { style: theme.theme });
    await visitor.reload();
    assert.equal(await visitor.evaluate(() => getComputedStyle(document.body).backgroundColor), 'rgb(255, 250, 240)');
    const list = await call('save_block_type', { name: 'Preisliste', description: 'Was kostet was', fields: [{ name: 'titel', label: 'Titel', type: 'text' }, { name: 'zeilen', label: 'Preise', item_label: 'Preis', type: 'items', fields: [{ name: 'was', label: 'Was', type: 'text' }, { name: 'preis', label: 'Preis', type: 'text' }] }],
      html: '<h2>{{titel}}</h2><dl>{{#zeilen}}<div><dt>{{was}}</dt><dd>{{preis}}</dd></div>{{/zeilen}}</dl>', css: 'dl{margin:0} div{display:flex;justify-content:space-between;border-bottom:1px solid var(--line);padding:.5rem 0} dd{margin:0;font-weight:700}' });
    const calc = await call('save_block_type', { name: 'Brotrechner', fields: [{ name: 'preis', label: 'Preis je Laib', type: 'text' }],
      html: '<p><label for="n">Wie viele Laibe?</label> <input id="n" type="number" min="1" value="1"></p><p><strong id="sum"></strong></p><p><a href="/kontakt">Bestellen</a></p>',
      js: `const n = block.root.querySelector('#n'), out = block.root.querySelector('#sum');
        const show = () => { out.textContent = (n.value * Number(block.data.preis)).toFixed(2) + ' €'; block.root.style.minHeight = n.value > 5 ? '400px' : ''; };
        n.addEventListener('input', show); show();
        const tries = {};
        const bad = async (name, fn) => { try { await fn(); tries[name] = 'OFFEN'; } catch { tries[name] = 'zu'; } };
        (async () => {
          await bad('cookie', () => { if (document.cookie === '') document.cookie = 'x=1'; });
          await bad('storage', () => localStorage.setItem('x', 1));
          await bad('parent', () => parent.document.title);
          await bad('top', () => { top.location.href = '/kontakt'; });
          await bad('fetch', () => fetch('/admin'));
          await bad('image', () => new Promise((ok, no) => { const i = new Image(); i.onload = ok; i.onerror = no; i.src = 'https://example.com/x.png'; }));
          await bad('script', () => new Promise((ok, no) => { const s = document.createElement('script'); s.onload = ok; s.onerror = no; s.src = '/assets/site.js'; document.head.append(s); }));
          await bad('eval', () => (0, eval)('1'));
          await bad('rtc', () => new RTCPeerConnection());
          const nested = (make) => new Promise((ok, no) => { addEventListener('message', (e) => { if (e.data === 'function') ok(); }); setTimeout(no, 400); make('<script>parent.postMessage(typeof RTCPeerConnection, "*")</' + 'script>'); });
          await bad('srcdoc', () => nested((code) => { const f = document.createElement('iframe'); f.srcdoc = code; document.body.append(f); }));
          await bad('srcdoc in html', () => nested((code) => { const d = document.createElement('div'); d.innerHTML = '<iframe srcdoc="' + code.replaceAll('"', '&quot;') + '"></iframe>'; document.body.append(d); }));
          await bad('javascript url', () => nested((code) => { const f = document.createElement('iframe'); f.src = 'javascript:' + JSON.stringify(code); document.body.append(f); }));
          block.root.insertAdjacentHTML('beforeend', '<em class="made">Normales HTML geht</em>');
          await bad('window', () => { if (!window.open('/kontakt')) throw 0; });
          await bad('worker', () => new Promise((ok, no) => { const w = new Worker('data:text/javascript,postMessage(1)'); w.onmessage = ok; w.onerror = no; }));
          block.root.dataset.tries = JSON.stringify(tries);
          parent.postMessage({ easycms: { open: 'https://evil.example/' } }, '*');
          parent.postMessage({ easycms: { open: '/kontakt' } }, '*');
        })();` });
    await call('create_page', { lang: 'de', title: 'Preise', blocks: [{ type: 'columns', layout: 'first', columns: [[{ type: list.type, titel: 'Brote', zeilen: [{ was: 'Roggen', preis: '4,20 €' }, { was: 'Dinkel', preis: '4,80 €' }] }], [{ type: calc.type, preis: '4.20' }]] }] });
    await visitor.goto(base + '/preise');
    const own = visitor.frameLocator('.own-frame');
    await own.locator('#sum', { hasText: '4.20 €' }).waitFor();
    await own.locator('[data-tries]').waitFor();
    const tries = JSON.parse(await own.locator('.root').getAttribute('data-tries'));
    assert.equal(await own.locator('.made').count(), 1);
    assert.equal(Object.keys(tries).length, 14);
    assert.deepEqual(Object.entries(tries).filter(([, v]) => v !== 'zu'), [], JSON.stringify(tries));
    assert.equal(new URL(visitor.url()).pathname, new URL(base + '/preise').pathname, 'Ohne Klick öffnet der Rahmen nichts');
    const tall = () => visitor.locator('.own-frame').evaluate((f) => f.clientHeight);
    const before = await tall();
    await own.locator('#n').fill('10');
    await own.locator('#sum', { hasText: '42.00 €' }).waitFor();
    await visitor.waitForFunction((h) => document.querySelector('.own-frame').clientHeight > h + 100, before);
    await shot('25-eigene-bausteine', visitor, true);
    await own.getByRole('link', { name: 'Bestellen' }).click();
    await visitor.waitForURL(/\/kontakt$/);
    // Im Seiteneditor lässt sich der eigene Baustein direkt beschreiben.
    await page.goto(base + '/admin/pages');
    await row('Preise').getByRole('link', { name: 'Preise' }).click();
    await page.getByRole('button', { name: 'Seite', exact: true }).click();
    const inPage = page.frameLocator('.stage iframe');
    await ready();
    await inPage.locator('[data-edit="zeilen.1.was"]').click();
    await page.keyboard.press('End');
    await page.keyboard.type(' mit Nüssen');
    await page.keyboard.press('Escape');
    await publish();
    await shot('26-editor-eigener-baustein');
    await visitor.goto(base + '/preise');
    await visitor.getByText('Dinkel mit Nüssen').waitFor();
    await page.goto(base + '/admin/blocks');
    await page.getByRole('button', { name: 'Vorschau starten' }).click();
    await page.frameLocator('.own-block .sample iframe').frameLocator('.own-frame').locator('#sum').waitFor();
    await shot('27-bausteine-seite', page, true);
    await page.goto(`${base}/admin/theme?theme=${theme.theme}`);
    await page.getByLabel('Hintergrund').fill('#e8f4ff');
    await page.frameLocator('#theme-preview').locator('html[style*="#e8f4ff"]').waitFor({ state: 'attached' });
    await shot('28-thema');
    await page.getByLabel('Text', { exact: true }).fill('#cccccc');
    await page.locator('[data-theme-error]', { hasText: 'schlecht lesbar' }).waitFor();
    await page.goto(base + '/admin/design');
    const beside = await page.locator('#design-preview').boundingBox();
    const form = await page.locator('[data-design]').boundingBox();
    assert.ok(beside.x >= form.x + form.width && beside.y < 200, 'Die Vorschau steht neben den Themen');
    await shot('29-design-eigenes-thema');
    await page.goto(base + '/admin/claude');
    await shot('16-claude', page, true);
    await page.getByRole('button', { name: 'Verbindung testen' }).click();
    await page.waitForFunction(() => document.querySelectorAll('.checks li').length >= 5);
    const checks = await page.locator('.checks').innerText();
    for (const good of ['Claude findet die Anmeldung.', 'Die Schnittstelle für Claude antwortet.', 'Die Anmeldung von Claude kommt an.']) assert.ok(checks.includes(good), checks);
    await page.getByRole('button', { name: /^Rückgängig: .*Öffnungszeiten/ }).first().click();
    await page.getByText('Die Änderung ist zurückgenommen.').waitFor();
    assert.equal((await visitor.goto(base + '/oeffnungszeiten')).status(), 404);
    await page.getByRole('button', { name: 'Trennen' }).click();
    await page.locator('dialog').getByRole('button', { name: 'Trennen' }).click();
    await page.getByText('Die Verbindung ist getrennt.').waitFor();
    assert.equal((await mcp('tools/list', {})).status, 401);
  });

  await step('Zweiter Benutzer als Redakteur, Admin auf Englisch', async () => {
    await page.goto(base + '/admin/users/edit');
    await page.getByLabel('Name', { exact: true }).fill('Linus');
    await page.getByLabel('E-Mail-Adresse').fill('linus@example.org');
    await page.getByLabel('Passwort').fill('ganz geheim 123');
    await page.getByRole('button', { name: 'Speichern' }).click();
    const c = await browser.newContext({ viewport: { width: 1360, height: 860 }, locale: 'en-GB' });
    const p = await c.newPage();
    watch(p);
    await p.goto(base + '/admin');
    await p.getByLabel(/Email|E-Mail/).fill('linus@example.org');
    await p.getByLabel(/Passwor/).fill('ganz geheim 123');
    await p.getByRole('button', { name: /Log in|Anmelden/ }).click();
    await p.locator('.rail').waitFor();
    assert.equal((await p.goto(base + '/admin/users')).status(), 403);
    await p.goto(base + '/admin/profile');
    await p.locator('select[name=locale]').selectOption('en');
    await p.locator('main form').first().getByRole('button').click();
    await p.goto(base + '/admin/pages');
    await p.getByRole('heading', { name: 'Pages' }).waitFor();
    await p.getByRole('link', { name: 'Unsere Brote' }).first().click();
    await p.getByRole('button', { name: 'Publish' }).waitFor();
    await p.getByRole('button', { name: 'Add block', exact: true }).waitFor();
    await shot('17-editor-englisch', p);
    await c.close();
  });

  await step('Sicherung, Mediathek, Papierkorb', async () => {
    await page.goto(base + '/admin/settings');
    const [zip] = await Promise.all([page.waitForEvent('download'), page.getByRole('button', { name: 'Sicherung herunterladen' }).click()]);
    const file = path.join(dir, 'sicherung.zip');
    await zip.saveAs(file);
    assert.equal(fs.readFileSync(file).subarray(0, 2).toString(), 'PK');
    await page.goto(base + '/admin/media');
    await page.getByText(/Benutzt in: .*Unsere Brote/).waitFor();
    // Foto über dem Upload-Limit: Der Browser verkleinert es
    const big = await page.evaluate(async () => {
      const c = document.createElement('canvas'); c.width = 3000; c.height = 2000;
      const x = c.getContext('2d'); const d = x.createImageData(3000, 2000);
      for (let i = 0; i < d.data.length; i += 4) { const n = Math.random() * 90; d.data[i] = 120 + n; d.data[i + 1] = 90 + n; d.data[i + 2] = 60 + n; d.data[i + 3] = 255; }
      x.putImageData(d, 0, 0);
      const b = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.95));
      return btoa(new Uint8Array(await b.arrayBuffer()).reduce((s, v) => s + String.fromCharCode(v), ''));
    });
    const photo = Buffer.from(big, 'base64');
    assert.ok(photo.length > 2 * 1048576);
    await page.locator('[data-upload] [type=file]').setInputFiles({ name: 'handyfoto.jpg', mimeType: 'image/jpeg', buffer: photo });
    await page.getByRole('button', { name: 'Hochladen', exact: true }).click();
    await page.getByText('handyfoto.jpg').waitFor({ timeout: 15000 });
    await shot('18-mediathek', page, true);
    await page.goto(base + '/admin/pages');
    const brote = row('Unsere Brote');
    await brote.locator('summary').click();
    await shot('19-seiten-menue');
    await brote.getByRole('button', { name: 'In den Papierkorb' }).click();
    await page.getByRole('link', { name: 'Papierkorb öffnen' }).click();
    await page.getByRole('button', { name: /Unsere Brote.*zurückholen/ }).click();
    await visitor.goto(base + '/unsere-brote');
  });

  await step('Handy: Menü und Editor', async () => {
    const c = await browser.newContext({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true, locale: 'de-DE', storageState: await ctx.storageState() });
    const p = await c.newPage();
    watch(p);
    for (const [i, u] of ['/', '/kontakt', '/admin', '/admin/pages', '/admin/media', '/admin/settings', '/admin/claude', '/admin/design'].entries()) {
      await p.goto(base + u);
      const over = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
      assert.ok(over <= 0, `${u} ist ${over}px zu breit`);
      await shot(`30-handy-${i}`, p, i < 2);
    }
    await p.goto(base + '/');
    await p.locator('.menu-button').click();
    await p.getByRole('link', { name: 'Kontakt', exact: true }).first().waitFor();
    await shot('31-handy-menue', p);
    await p.goto(base + '/admin/pages');
    await p.getByRole('link', { name: 'Unsere Brote' }).first().click();
    await p.locator('.stage').waitFor(); // auf dem Handy beginnt der Editor mit der Seite
    const touch = p.frameLocator('.stage iframe');
    const types = () => touch.locator('main > [data-block]').evaluateAll((l) => l.map((x) => x.dataset.type));
    await touch.locator('main > [data-block]').first().tap({ position: { x: 5, y: 5 } });
    await shot('32-handy-editor', p);
    const before = await types();
    await touch.locator('#cms-ui').getByRole('button', { name: /löschen$/ }).tap();
    await p.waitForTimeout(400);
    assert.equal((await types()).length, before.length - 1);
    await shot('34-handy-geloescht', p);
    await p.locator('.toast').getByRole('button', { name: 'Zurückholen' }).tap();
    await p.waitForTimeout(600);
    assert.deepEqual(await types(), before);
    await touch.locator('main > [data-block].is-selected').first().waitFor();
    assert.match(await touch.locator('main > [data-block]').first().getAttribute('class'), /is-selected/, 'Der zurückgeholte Baustein ist ausgewählt');
    // Mit dem Finger am Griff ziehen
    const g = await touch.locator('#cms-ui .grip').first().boundingBox();
    const cdp = await c.newCDPSession(p);
    const finger = (type, x, y) => cdp.send('Input.dispatchTouchEvent', { type, touchPoints: type === 'touchEnd' ? [] : [{ x, y }] });
    await finger('touchStart', g.x + 10, g.y + 10);
    for (let i = 1; i <= 14; i++) { await finger('touchMove', g.x + 10, Math.min(g.y + 10 + i * 45, 735)); await p.waitForTimeout(30); }
    await p.waitForTimeout(500);
    await finger('touchEnd');
    await p.waitForTimeout(200);
    assert.notDeepEqual(await types(), before, 'Ziehen mit dem Finger verschiebt');
    await p.locator('.switch').getByRole('button', { name: 'Felder' }).click();
    await p.locator('.side').waitFor();
    await shot('33-handy-felder', p);
    await c.close();
  });

  // Der Angriffsbaustein auf /preise soll an genau diesen Sperren scheitern.
  const blocked = /\/(preise|admin\/blocks|admin\/preview\S*|admin\/edit\S*): .*(Content Security Policy|sandboxed|allow-popups|Trusted)/s;
  assert.deepEqual(problems.filter((x) => !blocked.test(x)), []);
  const log = path.join(dir, 'error.log');
  if (server && fs.existsSync(log)) assert.equal(fs.readFileSync(log, 'utf8').split('\n').filter((l) => /Easy CMS:|Warning|Notice|Deprecated|Fatal/.test(l)).join('\n'), '');
  console.log('Alles in Ordnung.');
  await browser.close();
})().then(() => { fs.rmSync(dir, { recursive: true, force: true }); process.exitCode = 0; }, (e) => { console.error(String(e.message)); process.exitCode = 1; }).finally(() => { server?.kill(); setTimeout(() => process.exit(), 200); });
