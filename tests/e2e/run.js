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
  const saved = () => page.waitForFunction(() => ['Entwurf gespeichert', 'Alles gespeichert'].includes(document.querySelector('.save-state').textContent));
  const row = (title) => page.locator('.entries li').filter({ has: page.getByRole('link', { name: title, exact: true }) });
  const publish = async () => { await saved(); await page.getByRole('button', { name: 'Veröffentlichen', exact: true }).click(); await page.locator('.toast', { hasText: 'Veröffentlicht.' }).waitFor(); };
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
    const frame = page.frameLocator('.stage iframe');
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
    await page.getByLabel(/^Nacht/).check();
    const preview = page.frameLocator('#design-preview');
    await preview.locator('html.style-nacht').waitFor();
    await shot('14-design');
    await page.getByLabel(/^Magazin/).check();
    await page.getByRole('button', { name: 'Design übernehmen' }).click();
    await visitor.goto(base + '/');
    await visitor.locator('html.style-magazin').waitFor({ state: 'attached' });
    if (shots) {
      for (const style of ['klar', 'warm', 'magazin', 'nacht']) {
        await page.locator(`input[value=${style}]`).check();
        await page.getByRole('button', { name: 'Design übernehmen' }).click();
        await page.getByText('Das neue Design ist online.').waitFor();
        await visitor.goto(base + '/');
        await shot(`20-stil-${style}`, visitor, true);
      }
    }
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
    await p.locator('.switch').getByRole('button', { name: 'Vorschau' }).click();
    await p.locator('.stage').waitFor();
    await p.locator('.switch').getByRole('button', { name: 'Bearbeiten' }).click();
    await shot('32-handy-editor', p);
    await c.close();
  });

  assert.deepEqual(problems, []);
  const log = path.join(dir, 'error.log');
  if (server && fs.existsSync(log)) assert.equal(fs.readFileSync(log, 'utf8').split('\n').filter((l) => /Easy CMS:|Warning|Notice|Deprecated|Fatal/.test(l)).join('\n'), '');
  console.log('Alles in Ordnung.');
  await browser.close();
})().then(() => { fs.rmSync(dir, { recursive: true, force: true }); process.exitCode = 0; }, (e) => { console.error(String(e.message)); process.exitCode = 1; }).finally(() => { server?.kill(); setTimeout(() => process.exit(), 200); });
