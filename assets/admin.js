'use strict';
// Gemeinsames für alle Admin-Seiten. Seiten funktionieren auch ohne Skript, der Editor braucht es.
document.documentElement.classList.add('js');
const readJson = (id) => JSON.parse(document.getElementById(id)?.textContent || 'null');
const texts = readJson('texts') || {};
const T = (s, ...args) => args.reduce((out, a) => out.replace('%s', () => a), texts[s] || s);

/** Element bauen: h('p', {class: 'x', onclick: fn}, 'Text', kind) */
function h(tag, attrs = {}, ...kids) {
  const el = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs)) {
    if (v === false || v === null || v === undefined) continue;
    if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
    else if (k === 'value' || k === 'checked' || k === 'selected') el[k] = v;
    else el.setAttribute(k, v === true ? '' : v);
  }
  el.append(...kids.flat().filter((x) => x !== null && x !== undefined && x !== false));
  return el;
}

const Cms = {
  csrf: document.body.dataset.csrf || '',

  /** Anfrage an den eigenen Server; Fehler kommen als Error mit .status und .data. */
  async send(url, body, again = true) {
    const form = body instanceof FormData;
    let res;
    try {
      res = await fetch(url, { method: body === undefined ? 'GET' : 'POST', credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF': Cms.csrf, ...(form || body === undefined ? {} : { 'Content-Type': 'application/json' }) },
        body: body === undefined ? undefined : form ? body : JSON.stringify(body, (k, v) => (typeof v === 'string' ? v.replace(/\p{Surrogate}/gu, '') : v)) }); // halbe Emojis versteht der Server nicht
    } catch {
      throw Object.assign(new Error(T('Keine Verbindung zum Server.')), { status: 0, data: {} });
    }
    if (res.status === 403 && again && await Cms.renew()) return Cms.send(url, body, false);
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw Object.assign(new Error(data.error || T('Der Server meldet einen Fehler (%s).', res.status)), { status: res.status, data });
    return data;
  },

  /** Nach neuer Anmeldung in einem anderen Tab das Prüfzeichen holen, aber nur für denselben Benutzer. */
  async renew() {
    const now = await fetch(`${location.pathname.replace(/\/admin(\/.*)?$/, '')}/admin/api/session`, { credentials: 'same-origin' }).then((r) => (r.ok ? r.json() : null)).catch(() => null);
    if (!now || String(now.user) !== document.body.dataset.user || now.csrf === Cms.csrf) return false;
    Cms.csrf = now.csrf;
    document.querySelectorAll('input[name="_csrf"]').forEach((x) => { x.value = now.csrf; });
    return true;
  },

  dialog(title, content, small = false) {
    const close = h('button', { type: 'button', class: 'icon', 'aria-label': T('Schließen') }, '✕');
    const id = 'd' + Math.random().toString(36).slice(2);
    const d = h('dialog', { 'aria-labelledby': id, class: small ? 'is-small' : false }, h('div', { class: 'dialog-head' }, h('h2', { id }, title), close), content);
    close.addEventListener('click', () => d.close());
    d.addEventListener('click', (e) => { if (e.target === d) d.close(); });
    d.addEventListener('close', () => d.remove());
    document.body.append(d);
    d.showModal();
    return d;
  },

  confirm(text, label) {
    return new Promise((done) => {
      let yes = false;
      const cancel = h('button', { type: 'button', class: 'button is-plain', onclick: () => d.close() }, T('Abbrechen'));
      const ok = h('button', { type: 'button', class: 'button is-danger', onclick: () => { yes = true; d.close(); } }, label);
      const d = Cms.dialog(T('Bist du sicher?'), [h('p', {}, text), h('div', { class: 'row' }, cancel, ok)], true);
      d.addEventListener('close', () => done(yes));
      cancel.focus();
    });
  },

  toast(text, action) {
    document.querySelector('.toast')?.remove();
    const el = h('div', { class: 'toast', role: 'status' });
    document.body.append(el);
    el.append(h('span', {}, text), ...(action ? [action] : []));
    setTimeout(() => el.remove(), action ? 9000 : 4000);
    return el;
  },

  /** Handyfotos sind oft größer, als der Webspace annimmt. Der Browser verkleinert sie vor dem Hochladen. */
  async shrink(file, max) {
    if (file.size <= max || !/^image\/(jpeg|png|webp)$/.test(file.type)) return file;
    try {
      const img = await createImageBitmap(file);
      for (const side of [2400, 1600]) {
        const k = Math.min(1, side / Math.max(img.width, img.height));
        const c = h('canvas', { width: Math.round(img.width * k), height: Math.round(img.height * k) });
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        const type = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/webp'; // WebP behält Durchsichtigkeit
        const blob = await new Promise((ok) => c.toBlob(ok, type, 0.86));
        if (blob && blob.size <= max) return new File([blob], file.name, { type: blob.type });
      }
    } catch { /* dann entscheidet die Größenprüfung */ }
    return file;
  },

  async upload(file, conf) {
    file = await Cms.shrink(file, conf.maxUpload);
    if (file.size > conf.maxUpload) throw new Error(T('„%s“ ist zu groß (höchstens %s MB).', file.name, Math.floor(conf.maxUpload / 1048576)));
    const data = new FormData();
    data.append('file', file);
    return Cms.send(conf.upload, data);
  },

  /** Auswahl aus der Mediathek, mit Hochladen. Liefert Bildinfos oder null. */
  pick(kind, conf) {
    return new Promise((done) => {
      let chosen = null;
      const list = h('div', { class: 'pick' });
      const state = h('p', { role: 'status', class: 'help' });
      const more = h('button', { type: 'button', class: 'button is-plain', hidden: true, onclick: () => load(false) }, T('Mehr laden'));
      const file = h('input', { type: 'file', accept: kind === 'pdf' ? 'application/pdf' : 'image/jpeg,image/png,image/webp,image/gif' });
      const search = h('input', { type: 'search' });
      const choose = (m) => { chosen = m; d.close(); };
      let count = 0;
      async function load(fresh) {
        if (fresh) { count = 0; }
        const q = search.value;
        try {
          const { media } = await Cms.send(`${conf.mediaList}?kind=${kind}&offset=${count}&search=${encodeURIComponent(q)}`);
          if (q !== search.value) return;
          if (fresh) list.replaceChildren();
          count += media.length;
          more.hidden = media.length < 60;
          list.append(...media.map((m) => h('button', { type: 'button', onclick: () => choose(m) }, m.thumb ? h('img', { src: m.thumb, alt: m.alt[conf.lang] || m.alt[conf.defaultLang] || '', loading: 'lazy' }) : null, h('span', {}, m.name))));
          state.textContent = count ? '' : T('Noch nichts da. Lade eine Datei hoch.');
        } catch (e) { state.textContent = e.message; }
      }
      file.addEventListener('change', async () => {
        if (!file.files[0]) return;
        state.textContent = T('Wird hochgeladen …');
        try { choose(await Cms.upload(file.files[0], conf)); } catch (e) { state.textContent = e.message; file.value = ''; }
      });
      let timer;
      search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => load(true), 250); });
      const d = Cms.dialog(kind === 'pdf' ? T('PDF auswählen') : T('Bild auswählen'), [h('div', { class: 'pick-tools' }, h('label', {}, T('Neu hochladen'), file), h('label', {}, T('Suchen'), search)), state, list, more]);
      d.addEventListener('close', () => done(chosen));
      load(true);
    });
  },

  /** Bildfeld mit Vorschau. onChange bekommt die Nummer oder null. */
  imageField(id, media, conf, onChange) {
    const box = h('div', { class: 'image-field' });
    const draw = (focus) => {
      const m = id ? media[id] : null;
      const pick = h('button', { type: 'button', class: 'button is-plain', onclick: async () => {
        const got = await Cms.pick('image', conf);
        if (got) { media[got.id] = got; id = got.id; onChange(id); draw(true); }
      } }, id ? T('Anderes Bild') : T('Bild auswählen'));
      const alt = m && h('input', { value: m.alt[conf.lang] || '', maxlength: 300, placeholder: m.alt[conf.defaultLang] || T('Was ist zu sehen?'), onchange: async (e) => {
        const data = new FormData();
        data.append('id', id);
        data.append(`alt[${conf.lang}]`, e.target.value);
        try { await Cms.send(conf.altUrl, data); m.alt[conf.lang] = e.target.value; onChange(id); } catch (err) { Cms.toast(err.message); }
      } });
      box.replaceChildren(...[
        m ? h('img', { src: m.thumb, alt: '' }) : id ? h('p', { class: 'help' }, T('Dieses Bild wurde gelöscht.')) : null,
        h('div', { class: 'row' }, pick, id ? h('button', { type: 'button', class: 'danger', onclick: () => { id = null; onChange(null); draw(true); } }, T('Entfernen')) : null),
        alt ? h('label', {}, T('Bildbeschreibung für Menschen, die es nicht sehen'), alt) : null,
      ].filter(Boolean));
      if (focus) pick.focus();
    };
    draw(false);
    return box;
  },
};

// Rückfragen vor Aktionen, die sich nicht oder nur schwer zurücknehmen lassen
document.addEventListener('submit', async (e) => {
  const form = e.target;
  if (!form.dataset.confirm || form.dataset.sure) return;
  e.preventDefault();
  if (await Cms.confirm(form.dataset.confirm, form.querySelector('button').textContent)) {
    form.dataset.sure = '1';
    form.requestSubmit();
    delete form.dataset.sure;
  }
});
// Offene Menüs schließen
document.addEventListener('click', (e) => document.querySelectorAll('details.menu[open]').forEach((m) => { if (!m.contains(e.target)) m.open = false; }));
document.addEventListener('keydown', (e) => {
  const m = e.key === 'Escape' && document.querySelector('details.menu[open]');
  if (m) { m.open = false; m.querySelector('summary').focus(); }
});
const railToggle = document.querySelector('.rail-toggle');
railToggle?.addEventListener('click', () => {
  const on = railToggle.getAttribute('aria-expanded') !== 'true';
  railToggle.setAttribute('aria-expanded', on);
  document.getElementById('rail-nav').classList.toggle('is-open', on);
});

document.querySelectorAll('[data-copy]').forEach((b) => b.addEventListener('click', async () => {
  const field = document.getElementById(b.dataset.copy);
  field.select();
  try { await navigator.clipboard.writeText(field.value); } catch { document.execCommand('copy'); }
  Cms.toast(T('Kopiert.'));
}));

// Mehrere Dateien nacheinander hochladen
document.querySelectorAll('[data-upload]').forEach((form) => form.addEventListener('submit', async (e) => {
  e.preventDefault();
  const state = form.querySelector('.upload-state');
  const button = form.querySelector('button');
  const files = [...form.querySelector('[type=file]').files];
  const failed = [];
  button.disabled = true;
  for (const [i, f] of files.entries()) {
    state.textContent = T('Datei %s von %s wird hochgeladen …', i + 1, files.length);
    try { await Cms.upload(f, { upload: form.action, maxUpload: Number(form.dataset.max) }); } catch (err) { failed.push(`${f.name}: ${err.message}`); }
  }
  button.disabled = false;
  if (failed.length === 0) { location.href = location.pathname; return; }
  state.textContent = failed.join(' ');
}));

// Wer sich in einem anderen Tab neu angemeldet hat, kann hier ohne Neuladen weitermachen.
if (document.body.dataset.user) document.addEventListener('visibilitychange', () => { if (!document.hidden) Cms.renew(); });

// Selbsttest für die Verbindung mit Claude
document.querySelectorAll('[data-selftest]').forEach((b) => b.addEventListener('click', async () => {
  const base = b.dataset.selftest;
  const out = document.querySelector('.checks');
  const say = (ok, text) => out.append(h('li', { class: ok ? 'is-good' : 'is-bad' }, (ok ? '✓ ' : '✗ ') + text));
  out.replaceChildren();
  b.disabled = true;
  try {
    const url = new URL(base);
    const local = /^(localhost|127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|\[)|\.(local|test|localhost|internal)$/.test(url.hostname);
    say(url.protocol === 'https:', url.protocol === 'https:' ? T('Die Website ist verschlüsselt (https).') : T('Claude braucht https. Schalte im Kundenbereich deines Webhosters das SSL-Zertifikat ein.'));
    say(!local && !url.port, local || url.port ? T('Claude erreicht nur öffentliche Adressen ohne Portnummer. %s gehört nicht dazu.', url.host) : T('Die Adresse sieht öffentlich erreichbar aus.'));
    if (location.origin !== url.origin) { say(false, T('Öffne den Admin-Bereich unter %s und starte den Test dort noch einmal.', base)); return; }
    const meta = await fetch(`${base}/.well-known/oauth-protected-resource/mcp`).then((r) => r.json()).catch(() => null);
    const auth = await fetch(`${base}/.well-known/oauth-authorization-server`).then((r) => r.json()).catch(() => null);
    const found = meta?.resource === `${base}/mcp` && auth?.issuer === base;
    say(found, found ? T('Claude findet die Anmeldung.') : T('Dein Webspace gibt Adressen mit „/.well-known/“ nicht an Easy CMS weiter. Frag den Support deines Webhosters danach.'));
    const folder = url.pathname.replace(/\/$/, '');
    if (folder) {
      const atRoot = await fetch(`${url.origin}/.well-known/oauth-authorization-server${folder}`).then((r) => r.json()).catch(() => null);
      if (atRoot?.issuer !== base) say(false, T('Im Unterordner findet Claude die Anmeldung vielleicht nicht. Klappt das Verbinden nicht, richte für die Website eine eigene Subdomain ein.'));
    }
    const res = await fetch(`${base}/mcp`, { method: 'POST', headers: { 'Content-Type': 'application/json', Authorization: 'Bearer selbsttest' }, body: '{}', credentials: 'omit' });
    const head = res.headers.get('WWW-Authenticate') || '';
    say(res.status === 401 && head !== '', res.status === 401 && head !== '' ? T('Die Schnittstelle für Claude antwortet.') : T('Die Schnittstelle für Claude antwortet nicht wie erwartet (%s).', res.status));
    say(head.includes('invalid_token'), head.includes('invalid_token') ? T('Die Anmeldung von Claude kommt an.') : T('Dein Webspace verschluckt den Kopf „Authorization“. Frag den Support, ob er ihn an PHP durchreichen kann.'));
  } catch (e) {
    say(false, T('Der Test wurde unterbrochen: %s', e.message));
  } finally { b.disabled = false; }
}));

/** Vorschau ohne Neuladen umfärben. */
function dress(frame, className, vars, scheme) {
  const root = frame.contentDocument?.documentElement;
  if (!root) return;
  root.className = `is-preview js ${className}`;
  for (const [k, v] of Object.entries(vars)) root.style.setProperty(`--${k}`, v);
  if (scheme) root.style.colorScheme = scheme;
}
const quiet = (frame) => frame.contentDocument.addEventListener('click', (e) => { if (e.target.closest('a')) e.preventDefault(); }, true);

// Design mit Vorschau
const design = document.querySelector('[data-design]');
if (design) {
  const conf = readJson('data');
  const frame = document.getElementById('design-preview');
  const logo = design.elements.logo;
  design.querySelector('.image-field').replaceWith(Cms.imageField(Number(logo.value) || null, conf.media, conf, (id) => { logo.value = id || ''; }));
  const src = new URL(frame.src);
  // Zu jedem Stil gehört ein Vorschlag für Farbe und Schrift. Selbst gewählte Werte bleiben stehen.
  let before = conf.suggest[design.elements.style.value];
  design.addEventListener('change', (e) => {
    const next = e.target.name === 'style' && conf.suggest[e.target.value];
    if (!next) return;
    for (const k of ['accent', 'font']) if (!before || design.elements[k].value === before[k]) design.elements[k].value = next[k];
    before = next;
  });
  const paint = async () => {
    const head = design.elements.header.value;
    if (frame.contentDocument?.body) frame.contentDocument.body.className = head === 'normal' ? '' : `head-${head}`;
    const style = design.elements.style.value;
    const own = design.querySelector(`[name=style][value="${style}"]`).hasAttribute('data-own');
    design.querySelector('[data-builtin]').hidden = own;
    design.querySelector('[data-own-hint]').hidden = !own;
    // Eigene Themen bringen eigenes CSS mit; dafür lädt die Vorschau neu.
    if (src.searchParams.get('design') !== style) { src.searchParams.set('design', style); frame.src = src; return; }
    if (own) return;
    try {
      const { palette } = await Cms.send(`${conf.api}/palette`, { style, accent: design.elements.accent.value });
      dress(frame, `style-${style} font-${design.elements.font.value}`, palette);
    } catch (e) { Cms.toast(e.message); }
  };
  let timer;
  design.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(paint, 80); });
  frame.addEventListener('load', () => { quiet(frame); paint(); });
}

// Eigenes Thema
const themeForm = document.querySelector('[data-theme]');
if (themeForm) {
  const frame = document.getElementById('theme-preview');
  const error = themeForm.querySelector('[data-theme-error]');
  const paint = async () => {
    const theme = { colors: {} };
    new FormData(themeForm).forEach((v, k) => {
      const color = /^colors\[(\w+)\]$/.exec(k);
      if (color) theme.colors[color[1]] = v; else if (!['_csrf', 'theme', 'drop_css'].includes(k)) theme[k] = v;
    });
    try {
      const look = await Cms.send(`${readJson('data').api}/theme`, { theme });
      dress(frame, look.class, look.vars, look.scheme);
      error.hidden = true;
    } catch (e) { error.textContent = e.message; error.hidden = false; }
  };
  let timer;
  themeForm.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(paint, 120); });
  frame.addEventListener('load', () => { quiet(frame); if (!error.hidden) paint(); });
}

// Vorschau eigener Bausteine mit Skript erst auf Wunsch starten
document.querySelectorAll('[data-sample]').forEach((box) => box.querySelector('button').addEventListener('click', () => {
  box.replaceChildren(h('iframe', { src: box.dataset.sample, title: box.dataset.title }));
}));
