'use strict';
// Editor, erster Teil: Inhalt, Speichern, Verlauf, Felder und die Ansicht „Formular“. Gespeichert wird laufend als
// Entwurf. Die Ansicht „Seite“ steht in admin-page.js und benutzt, was hier am Ende zurückgegeben wird.
const Editor = (() => {
  const root = document.querySelector('[data-editor]');
  const D = readJson('data');
  const { doc, schema, media } = D;
  const panel = root.querySelector('.blocks');
  const panes = root.querySelector('.panes');
  const frame = root.querySelector('iframe');
  const stateEl = root.querySelector('.save-state');
  const publishBtn = root.querySelector('[data-publish]');
  const conflictEl = root.querySelector('.conflict');
  const E = { root, D, doc, schema, media, frame, panel, openId: null, mode: 'form', page: null };
  const topOnly = new Set(D.topOnly);
  let autoSlug = D.autoSlug;

  // ---- Speichern -------------------------------------------------------------------------
  let lastHtml, dirty = false, running = null, timer = null, blocked = false;
  let unsure = null; // Stand, dessen Antwort verloren ging: Er wird zuerst wiederholt, damit der Server ihn wiedererkennt

  const say = (text, error = false) => { stateEl.textContent = text; stateEl.classList.toggle('is-error', error); };

  function showStatus() {
    const label = { live: T('Online'), changed: T('Online, Änderungen offen'), draft: T('Entwurf') }[D.status];
    root.querySelector('.status-slot').replaceChildren(h('span', { class: `tag is-${D.status}` }, label));
    root.querySelectorAll('[data-if-live]').forEach((x) => { x.hidden = D.status === 'draft'; });
    root.querySelectorAll('[data-if-changed]').forEach((x) => { x.hidden = D.status !== 'changed'; });
    publishBtn.disabled = D.status === 'live' && !dirty;
  }

  // ---- Verlauf ---------------------------------------------------------------------------
  const past = [], future = [];
  let now = JSON.stringify(doc), typing = null;
  const undoBtn = root.querySelector('[data-undo]'), redoBtn = root.querySelector('[data-redo]');
  const showHistory = () => { undoBtn.disabled = past.length === 0; redoBtn.disabled = future.length === 0; };

  /** Merkt sich den Stand vor der Änderung. Tippen im selben Feld zählt ohne Pause als ein Schritt. */
  function remember(isTyping) {
    const next = JSON.stringify(doc);
    if (next === now) return;
    const where = isTyping ? (document.activeElement === frame ? E.page?.active() : document.activeElement) : null;
    if (!(where && typing && typing.where === where && Date.now() - typing.at < 1200)) {
      past.push(now);
      if (past.length > 100) past.shift();
    }
    typing = where && { where, at: Date.now() };
    future.length = 0;
    now = next;
    goneToast?.remove();
    showHistory();
  }

  function travel(from, to) {
    if (from.length === 0) return;
    const back = E.page?.leave();
    goneToast?.remove();
    to.push(now);
    now = from.pop();
    typing = null;
    const { slug } = doc;
    Object.assign(doc, JSON.parse(now));
    if (autoSlug) doc.slug = slug;
    if (E.openId && !locate(E.openId)) E.openId = null;
    showHistory();
    fill();
    render();
    E.page?.arrange();
    E.page?.mirror();
    mark(false);
    if (back) E.page.resume(back);
    touch(0);
  }
  const undo = () => travel(past, future);
  const redo = () => travel(future, past);
  undoBtn.addEventListener('click', undo);
  redoBtn.addEventListener('click', redo);
  /** Strg+Z und Strg+Umschalt+Z. In Eingabefeldern bleibt es beim Verhalten des Browsers. */
  function shortcut(e) {
    const k = e.key.toLowerCase();
    if (!(e.ctrlKey || e.metaKey) || e.altKey || !['z', 'y'].includes(k) || document.querySelector('dialog[open]')) return;
    if (e.target.ownerDocument === document && e.target.closest('input:not([type=checkbox]),textarea,[contenteditable]')) return;
    e.preventDefault();
    if (k === 'y' || e.shiftKey) redo(); else undo();
  }
  document.addEventListener('keydown', shortcut);

  function changed(wait = 600) {
    remember(wait === 600);
    E.page?.mirror();
    panel.querySelectorAll('[data-check]').forEach((x) => x.check());
    touch(wait);
  }

  function touch(wait) {
    dirty = true;
    publishBtn.disabled = false;
    if (blocked) return;
    say(T('Wird gespeichert …'));
    clearTimeout(timer);
    timer = setTimeout(save, wait);
  }

  const state = () => JSON.stringify({ ...doc, slug: autoSlug ? '' : doc.slug });
  /** Läuft nie doppelt; was währenddessen geändert wird, folgt im nächsten Durchgang. */
  function save() {
    clearTimeout(timer);
    if (running) return running.then(() => (dirty && !blocked ? save() : undefined));
    if (!dirty) return Promise.resolve(true);
    dirty = false;
    const latest = state();
    const sent = unsure ?? latest;
    running = Cms.send(`${D.api}/save`, { id: D.id, lang: D.lang, version: D.version, doc: JSON.parse(sent) })
      .then((r) => {
        unsure = null;
        if (sent !== latest) dirty = true;
        D.version = r.version;
        D.status = r.status;
        if (doc.slug !== r.slug && (autoSlug || doc.slug === '')) { doc.slug = r.slug; if (!dirty) now = JSON.stringify(doc); const f = panel.querySelector('.slug-input'); if (f && f !== document.activeElement) f.value = r.slug; }
        lastHtml = r.html;
        if (!dirty) { draw(r.html); say(T('Entwurf gespeichert')); }
        showStatus();
        if (dirty && !blocked) timer = setTimeout(save, 0);
        return true;
      }, (e) => {
        dirty = true;
        const old = sent !== latest;
        // Ein abgelehnter alter Stand darf den neuen nicht aufhalten: Dann gleich den neuen schicken.
        const skip = old && ![0, 401, 409].includes(e.status);
        unsure = e.status === 0 || (old && e.status === 401) || (!old && e.status >= 500) ? sent : null;
        if (e.status === 409) conflict(e);
        else if (e.status === 401) say(T('Du bist abgemeldet. Melde dich in einem neuen Tab an, dann geht es hier weiter.'), true);
        else say(T('Noch nicht gespeichert: %s', e.message), true);
        if (skip) timer = setTimeout(save, 0);
        else if (e.status === 0 || e.status === 401 || e.status >= 500) timer = setTimeout(save, 5000);
        return false;
      })
      .finally(() => { running = null; });
    return running;
  }

  function conflict(e) {
    blocked = true;
    say(T('Nicht gespeichert'), true);
    conflictEl.hidden = false;
    conflictEl.replaceChildren(h('p', {}, e.message), h('div', { class: 'row' },
      h('button', { type: 'button', class: 'button', onclick: () => { dirty = false; location.reload(); } }, T('Neuen Stand laden')),
      h('button', { type: 'button', class: 'button is-plain', onclick: () => { D.version = e.data.version; blocked = false; conflictEl.hidden = true; dirty = true; save(); } }, T('Meine Fassung behalten'))));
  }

  publishBtn.addEventListener('click', async () => {
    document.activeElement?.blur();
    publishBtn.disabled = true;
    while (dirty || running) { if (await save() === false) { publishBtn.disabled = false; return; } }
    const sent = state();
    try {
      const sending = Cms.send(`${D.api}/publish`, { id: D.id, lang: D.lang, version: D.version });
      running = sending.catch(() => {}).finally(() => { running = null; }); // Speichern wartet, bis die neue Version bekannt ist
      const r = await sending;
      D.version = r.version;
      D.status = r.status;
      if (!dirty) say(T('Alles gespeichert'));
      root.querySelector('a[data-if-live]').href = r.url;
      Cms.toast(T('Veröffentlicht.'), h('a', { href: r.url, target: '_blank', rel: 'noopener' }, T('Seite ansehen')));
    } catch (e) {
      if (e.status === 409) conflict(e);
      else {
        say(e.message, true);
        if (e.status === 0 || e.status >= 500) { unsure = sent; dirty = true; clearTimeout(timer); timer = setTimeout(save, 5000); }
      }
    }
    showStatus();
  });
  window.addEventListener('beforeunload', (e) => { if (dirty || running) { save(); e.preventDefault(); } });
  // Vor Aktionen im Menü erst fertig speichern
  root.querySelector('.bar').addEventListener('submit', async (e) => {
    if (!(dirty || running) || blocked) return;
    e.preventDefault();
    e.stopPropagation();
    if (await save() !== false) e.target.requestSubmit(); else Cms.toast(stateEl.textContent);
  }, true);

  // ---- Vorschau --------------------------------------------------------------------------
  function draw(html) {
    const main = frame.contentDocument?.getElementById('main');
    if (!main || html === undefined) return;
    const fresh = frame.contentDocument.createElement('template');
    fresh.innerHTML = html; // vom Server aus geprüften Bausteinen erzeugt; Skripte sperrt die Inhaltsrichtlinie
    const focused = frame.contentDocument.activeElement?.dataset?.block;
    sync(main, fresh.content);
    mark(false);
    const again = focused && find(focused);
    if (again && frame.contentDocument.activeElement !== again && document.activeElement === frame) again.focus({ preventScroll: true });
    E.page?.drawn();
  }
  const find = (id) => frame.contentDocument?.querySelector(`[data-block="${id}"]`);

  /** HTML, aus dem ein Element entstand. Was gleich blieb, bleibt stehen: Nichts flackert, und eigene Skripte laufen weiter. */
  const source = new WeakMap();
  const keyOf = (el) => el.dataset.block || el.className.split(' ')[0];
  function adopt(el) {
    [el, ...el.querySelectorAll('[data-block]')].forEach((x) => source.set(x, x.outerHTML));
    E.page?.decorate(el);
  }
  /** Die Spalten eines Bausteins, ohne ein Hintergrundbild. */
  const colsOf = (el) => [...el.children].filter((c) => c.classList.contains('col'));

  function sync(old, fresh) {
    const have = new Map([...old.children].map((c) => [keyOf(c), c]));
    let at = old.firstElementChild;
    for (const n of [...fresh.children]) {
      const o = have.get(keyOf(n));
      have.delete(keyOf(n));
      let use = o;
      const [was, now] = [o, n].map((x) => (x ? colsOf(x) : []));
      if (o?.dataset.type === 'columns' && was.length === now.length && o.querySelector(':scope > .e-tone-img')?.src === n.querySelector(':scope > .e-tone-img')?.src) {
        ['is-selected', 'is-moving'].forEach((c) => o.classList.contains(c) && n.classList.add(c));
        o.className = n.className;
        now.forEach((c, i) => sync(was[i], c));
      } else if (!o || (source.get(o) !== n.outerHTML && !E.page?.busy(o))) {
        use = n;
        const slid = o?.querySelector('.e-slides')?.scrollLeft;
        if (o === at && o) at = o.nextElementSibling;
        o?.remove();
        old.insertBefore(use, at);
        adopt(use);
        if (slid) use.querySelector('.e-slides')?.scrollTo({ left: slid, behavior: 'instant' }); // beim selben Bild bleiben
        continue;
      }
      if (use === at) at = at.nextElementSibling; else old.insertBefore(use, at);
    }
    have.forEach((x) => x.remove());
  }

  function mark(scroll) {
    const page = frame.contentDocument;
    page?.querySelectorAll('.is-selected').forEach((x) => x.classList.remove('is-selected'));
    const el = E.openId && find(E.openId);
    if (el) el.classList.add('is-selected');
    E.page?.place();
    if (!el) return;
    if (scroll) el.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  }

  function wire() {
    const page = frame.contentDocument;
    if (!page?.getElementById('main') || page.documentElement.dataset.wired) return;
    page.documentElement.dataset.wired = '1';
    [...page.getElementById('main').children].forEach(adopt);
    page.addEventListener('keydown', shortcut);
    E.page?.wire(page);
    page.addEventListener('click', (e) => {
      if (E.mode === 'page') return;
      const block = e.target.closest('[data-block]');
      if (e.target.closest('a,button,summary') || block) e.preventDefault();
      if (block) { showPane('blocks'); open(block.dataset.block, true); } else if (e.target.closest('.page-head')) { showPane('blocks'); panel.querySelector('.title-input').focus(); }
    }, true);
    page.addEventListener('submit', (e) => e.preventDefault(), true);
    mark(false);
  }

  root.querySelectorAll('[data-device]').forEach((b) => b.addEventListener('click', () => {
    root.querySelector('.stage').classList.toggle('is-phone', b.dataset.device === 'phone');
    root.querySelectorAll('[data-device]').forEach((x) => x.setAttribute('aria-pressed', x === b));
  }));
  function showPane(name) {
    panes.classList.toggle('show-stage', name === 'stage');
    root.querySelectorAll('[data-pane]').forEach((x) => x.setAttribute('aria-pressed', x.dataset.pane === name));
  }
  root.querySelectorAll('[data-pane]').forEach((b) => b.addEventListener('click', () => showPane(b.dataset.pane)));

  // ---- Felder ----------------------------------------------------------------------------
  let uid = 0;
  const labelled = (text, input, help) => {
    const id = help ? `help-${++uid}` : null;
    if (id) input.setAttribute('aria-describedby', id);
    return h('div', {}, h('label', {}, text, input), help ? h('p', { class: 'help', id }, help) : null);
  };

  /** Ziel eines Links: eigene Seite, PDF oder freie Adresse. */
  function linkField(label, value, onChange) {
    const known = D.links.some((l) => l.value === value);
    const gone = !known && /^(page|file):\d+$/.test(value);
    const free = h('input', { value: known || gone ? '' : value, placeholder: T('https://… oder name@beispiel.de'), oninput: () => free.setCustomValidity(''), 'aria-label': T('%s: Adresse', label), hidden: known || gone || value === '' });
    const groups = new Map();
    D.links.forEach((l) => { if (!groups.has(l.group)) groups.set(l.group, []); groups.get(l.group).push(h('option', { value: l.value, selected: l.value === value }, l.label)); });
    const select = h('select', {}, h('option', { value: '' }, T('Kein Link')), h('option', { value: '*', selected: value !== '' && !known && !gone }, T('Andere Adresse, E-Mail oder Telefon')), gone ? h('option', { value, selected: true }, T('Dieses Ziel gibt es nicht mehr')) : null,
      [...groups].map(([g, options]) => h('optgroup', { label: g }, options)));
    select.addEventListener('change', () => { free.hidden = select.value !== '*'; if (select.value === '*') { free.focus(); } else { onChange(select.value); } });
    free.addEventListener('change', () => {
      let v = free.value.trim();
      if (/^[^\s@/:]+@[^\s@/]+\.[a-z]{2,}$/i.test(v)) v = `mailto:${v}`;
      else if (/^\+?[\d\s/()-]{6,}$/.test(v)) v = `tel:${v.replace(/[^\d+]/g, '')}`;
      else if (/^(www\.|[\w-]+(\.[\w-]+)*\.[a-z]{2,}([/?#]|$))/i.test(v)) v = `https://${v}`;
      if (v !== '' && !/^(https?:\/\/[^\s/]+\.?[^\s]*|mailto:\S+|tel:\S+|\/\S*|#\S+)$/i.test(v)) {
        free.setCustomValidity(T('Das ist keine gültige Adresse. Beispiel: https://beispiel.de'));
        free.reportValidity();
        return;
      }
      onChange(v);
    });
    return h('div', { class: 'stack' }, h('label', {}, label, select), free);
  }

  const ALLOWED = new Set(['P', 'H2', 'H3', 'H4', 'STRONG', 'B', 'EM', 'I', 'U', 'S', 'A', 'UL', 'OL', 'LI', 'BLOCKQUOTE', 'TABLE', 'THEAD', 'TBODY', 'TR', 'TH', 'TD', 'BR']);
  /** Eingefügtes aus Word oder dem Web auf das Nötige kürzen. Die verbindliche Prüfung macht der Server. */
  function tidy(html) {
    const out = document.createElement('div');
    const copy = (from, to) => from.childNodes.forEach((n) => {
      if (n.nodeType === 3) { to.append(n.textContent.replace(/\s+/g, ' ')); return; }
      if (n.nodeType !== 1 || ['STYLE', 'SCRIPT', 'TITLE', 'META'].includes(n.tagName)) return;
      const tag = { H1: 'H2', H5: 'H4', H6: 'H4', DIV: 'P' }[n.tagName] || n.tagName;
      if (!ALLOWED.has(tag) || (tag === 'P' && n.querySelector('p,div,ul,ol,table,h1,h2,h3'))) { copy(n, to); return; }
      const el = document.createElement(tag);
      // data-href trägt in der Vorschau das eigentliche Ziel, zum Beispiel page:3
      const href = tag === 'A' && [n.dataset.href, n.getAttribute('href')].find((x) => /^(https?:|mailto:|tel:|(page|file):\d+$|\/(?!\/))/i.test(x || ''));
      if (href) el.setAttribute('href', href);
      copy(n, el);
      to.append(el);
    });
    copy(new DOMParser().parseFromString(html, 'text/html').body, out);
    return out.innerHTML;
  }

  function richField(label, value, onChange) {
    const area = h('div', { class: 'rich', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-label': label });
    area.innerHTML = value; // vom Server bereinigt
    const { buttons } = richTools(area, onChange);
    return h('div', { class: 'rich-box' }, h('span', { class: 'label' }, label), h('div', { class: 'rich-tools', role: 'group', 'aria-label': T('Formatierung') }, buttons), area);
  }

  /** Macht aus einem beschreibbaren Element ein Textfeld mit Formatierung, im Formular wie auf der Seite. */
  function richTools(area, onChange) {
    const page = area.ownerDocument;
    const getSelection = () => page.getSelection();
    const update = () => onChange(area.innerHTML === '<br>' || (area.textContent.trim() === '' && !area.querySelector('table')) ? '' : area.innerHTML);
    const run = (cmd, arg) => { area.focus(); page.execCommand('styleWithCSS', false, false); lift(); page.execCommand(cmd, false, arg); lift(); update(); reflect(); };
    /** Browser legen Listen in den Absatz, aus dem sie entstehen. Das ist kein gültiges HTML und zerlegt später Tabellen. */
    const lift = () => {
      const bad = [...area.querySelectorAll('p,h2,h3,h4')].filter((p) => p.querySelector('ul,ol,table,p,h2,h3'));
      if (!bad.length) return;
      const { anchorNode, anchorOffset, focusNode, focusOffset } = getSelection();
      bad.forEach((p) => {
        let line = null;
        [...p.childNodes].forEach((n) => {
          if (/^(UL|OL|TABLE|P|H2|H3)$/.test(n.nodeName)) { line = null; p.before(n); } else { if (!line) { line = page.createElement(p.tagName); p.before(line); } line.append(n); }
        });
        p.remove();
      });
      if (area.contains(anchorNode) && area.contains(focusNode)) getSelection().setBaseAndExtent(anchorNode, anchorOffset, focusNode, focusOffset);
    };
    const inTag = (tag) => { let n = getSelection().anchorNode; while (n && n !== area) { if (n.tagName === tag) return n; n = n.parentNode; } return null; };
    const block = (tag) => () => {
      const list = inTag('LI')?.parentNode.tagName; // Überschriften in Listen gibt es nicht: erst den Punkt herauslösen
      if (list) run(list === 'OL' ? 'insertOrderedList' : 'insertUnorderedList');
      run('formatBlock', inTag(tag.toUpperCase()) ? 'p' : tag);
    };
    const table = () => {
      const around = inTag('TABLE');
      if (around) { const p = h('p', {}, h('br')); around.after(p); getSelection().collapse(p, 0); } // keine Tabelle in der Tabelle, sondern darunter
      run('insertHTML', `<table><tbody>${'<tr><td><br></td><td><br></td></tr>'.repeat(3)}</tbody></table><p><br></p>`);
    };
    const tools = [
      [T('Fett'), h('b', {}, T('Fett')[0]), () => run('bold'), () => page.queryCommandState('bold')],
      [T('Kursiv'), h('i', {}, T('Kursiv')[0]), () => run('italic'), () => page.queryCommandState('italic')],
      [T('Überschrift'), T('Überschrift'), block('h2'), () => !!inTag('H2')],
      [T('Zwischenüberschrift'), T('Kleine Überschrift'), block('h3'), () => !!inTag('H3')],
      [T('Liste mit Punkten'), T('• Liste'), () => run('insertUnorderedList'), () => !!inTag('UL')],
      [T('Nummerierte Liste'), T('1. Liste'), () => run('insertOrderedList'), () => !!inTag('OL')],
      [T('Link setzen oder ändern'), T('Link'), askLink, () => !!inTag('A')],
      [T('Tabelle einfügen'), T('Tabelle'), table, null],
    ];
    const buttons = tools.map(([name, face, fn, on]) => { const b = h('button', { type: 'button', 'aria-label': name, title: name, 'aria-pressed': on ? 'false' : false, onmousedown: (e) => e.preventDefault(), onclick: fn }, face); b.isOn = on; return b; });
    const reflect = () => { if (area.contains(getSelection().anchorNode)) buttons.forEach((b) => b.isOn && b.setAttribute('aria-pressed', b.isOn())); };

    function askLink() {
      const sel = getSelection();
      if (!sel.rangeCount || !area.contains(sel.anchorNode)) { area.focus(); return; }
      const old = inTag('A');
      const range = sel.getRangeAt(0).cloneRange();
      if (old) range.selectNodeContents(old);
      let target = old?.dataset.href || old?.getAttribute('href') || '';
      const words = h('input', { value: range.toString() });
      const set = () => {
        document.activeElement?.blur(); // freie Adresse übernehmen
        if (d.querySelector('input:not([hidden]):invalid')) return;
        d.close();
        page.defaultView.focus();
        area.focus();
        sel.removeAllRanges();
        sel.addRange(range);
        if (old && !target) { run('unlink'); return; }
        if (!target) return;
        old?.removeAttribute('data-href');
        const same = range.toString() !== '' && words.value === range.toString();
        if (same) { run('createLink', target); return; } // behält Fettschrift und Ähnliches
        const a = h('a', { href: target }, words.value.trim() || target);
        run('insertHTML', a.outerHTML);
      };
      const d = Cms.dialog(T('Link'), h('div', { class: 'stack' }, h('label', {}, T('Text des Links'), words), linkField(T('Wohin führt er?'), target, (v) => { target = v; }),
        h('div', { class: 'row' }, h('button', { type: 'button', class: 'button', onclick: set }, T('Übernehmen')))), true);
      d.addEventListener('close', () => { page.defaultView.focus(); area.focus(); });
    }

    page.execCommand('defaultParagraphSeparator', false, 'p');
    area.addEventListener('input', update);
    area.addEventListener('keyup', reflect);
    area.addEventListener('mouseup', reflect);
    area.addEventListener('focus', () => { if (area.innerHTML === '') { area.innerHTML = '<p><br></p>'; getSelection().collapse(area.firstChild, 0); } });
    area.addEventListener('paste', (e) => {
      e.preventDefault();
      const html = e.clipboardData.getData('text/html');
      if (html) { page.execCommand('insertHTML', false, tidy(html)); return; }
      const parts = e.clipboardData.getData('text/plain').split(/\r?\n\s*\r?\n/);
      const esc = (s) => h('i', {}, s).innerHTML.replace(/\r?\n/g, '<br>');
      page.execCommand('insertHTML', false, parts.length > 1 ? parts.map((p) => `<p>${esc(p)}</p>`).join('') : esc(parts[0]));
    });
    area.addEventListener('drop', (e) => e.preventDefault());
    area.addEventListener('keydown', (e) => {
      // In der letzten Zelle legt Tab eine neue Zeile an, sonst verlässt Tab das Feld wie gewohnt.
      const cell = e.key === 'Tab' && !e.shiftKey && (inTag('TD') || inTag('TH'));
      if (!cell) return;
      const cells = [...cell.closest('table').querySelectorAll('td,th')];
      let next = cells[cells.indexOf(cell) + 1];
      if (!next) {
        if (cell.closest('tr').textContent.trim() === '') return;
        const row = h('tr', {}, [...cell.closest('tr').children].map(() => h('td', {}, h('br'))));
        cell.closest('tr').after(row);
        next = row.firstChild;
      }
      e.preventDefault();
      getSelection().collapse(next, 0);
      update();
    });
    return { buttons, reflect, askLink };
  }

  const labelOf = (name, defs) => (name === 'link' ? ['link_label', 'label'] : [name.replace(/_link$/, '_label')]).find((k) => k !== name && defs[k]);
  /** Ohne Ziel oder Beschriftung gibt es online keinen Button. Das soll niemanden überraschen. */
  function buttonHint(data, label, link) {
    const p = h('p', { class: 'help', role: 'status', 'data-check': '' });
    p.check = () => { p.textContent = data[label] && !data[link] ? T('Der Button erscheint erst, wenn auch ein Ziel gewählt ist.') : data[link] && !data[label] ? T('Der Button erscheint erst, wenn er auch eine Beschriftung hat.') : ''; };
    p.check();
    return p;
  }

  /** Alle Felder eines Bausteins. „when“ blendet Felder aus, die gerade nichts bewirken; die Gestaltung des Abschnitts steht beisammen. */
  function fields(defs, data) {
    const make = (list) => list.map(([k, f]) => {
      const el = field(f, data, k, defs);
      if (!f.when || !el) return el;
      const wrap = h('div', { 'data-check': '' }, el);
      wrap.check = () => { wrap.hidden = !Object.entries(f.when).every(([on, values]) => values.includes(String(data[on] ?? defs[on].default ?? ''))); };
      wrap.check();
      return wrap;
    });
    const all = Object.entries(defs);
    const own = make(all.filter(([, f]) => !f.section && !(E.mode === 'page' && f.inline)));
    const section = make(all.filter(([, f]) => f.section));
    if (!section.length) return own;
    const group = h('fieldset', { class: 'section-fields', 'data-check': '' }, h('legend', {}, T('Gestaltung des Abschnitts')), section);
    group.check = () => { section.forEach((x) => x.check?.()); group.hidden = section.every((x) => x.hidden); };
    group.check();
    return [...own, group];
  }

  /** Auswahl eines Symbols: zeigt das gewählte, aufgeklappt alle. */
  function iconField(def, data, name, set) {
    const now = h('summary', {});
    const art = (k) => { const s = h('span', { class: 'icon-pic' }); s.innerHTML = D.icons[k] || ''; return s; }; // feste SVGs aus Icons.php
    const box = h('details', { class: 'icon-field' }, now, h('div', { class: 'icon-grid' }, [['', T('Kein Symbol')], ...Object.entries(def.options)].map(([k, l]) => h('button', { type: 'button', title: l, 'aria-label': l, 'data-icon': k, onclick: () => { set(k, 0); show(); box.open = false; now.focus(); } }, k ? art(k) : '–'))));
    const show = () => {
      const k = data[name] || '';
      now.replaceChildren(`${def.label}: `, k ? art(k) : '', k ? def.options[k] : T('Kein Symbol'));
      box.querySelectorAll('button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.icon === k)));
    };
    show();
    return box;
  }

  function field(def, data, name, defs = {}) {
    const set = (v, wait) => { data[name] = v; changed(wait); };
    const v = data[name];
    switch (def.type) {
      case 'text': case 'video':
        return labelled(def.label, h('input', { value: v ?? '', maxlength: def.max, [def.type === 'video' ? 'onchange' : 'oninput']: (e) => set(e.target.value) }), def.help);
      case 'textarea':
        return labelled(def.label, h('textarea', { rows: 3, maxlength: def.max, value: v ?? '', oninput: (e) => set(e.target.value) }), def.help);
      case 'richtext':
        return richField(def.label, v ?? '', (x) => set(x));
      case 'select':
        return labelled(def.label, h('select', { onchange: (e) => set(e.target.value, 0) }, Object.entries(def.options).map(([k, l]) => h('option', { value: k, selected: String(v ?? def.default) === k }, l))), def.help);
      case 'icon':
        return iconField(def, data, name, set);
      case 'bool':
        return h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: !!v, onchange: (e) => set(e.target.checked, 0) }), def.label);
      case 'link':
        return h('div', { class: 'stack' }, linkField(def.label, v ?? '', (x) => set(x, 0)), labelOf(name, defs) ? buttonHint(data, labelOf(name, defs), name) : null);
      case 'image':
        return h('div', {}, h('span', { class: 'label' }, def.label), Cms.imageField(v, media, D, (id) => set(id, 0)));
      case 'file': {
        const box = h('div', { class: 'image-field' });
        const show = () => box.replaceChildren(...[data[name] ? h('p', {}, media[data[name]]?.name || T('Diese Datei wurde gelöscht.')) : null, h('button', { type: 'button', class: 'button is-plain', onclick: async () => {
          const m = await Cms.pick('pdf', D);
          if (m) { media[m.id] = m; set(m.id, 0); show(); }
        } }, data[name] ? T('Andere PDF-Datei') : T('PDF auswählen'))].filter(Boolean));
        show();
        return h('div', {}, h('span', { class: 'label' }, def.label), box);
      }
      case 'images': {
        const box = h('div', { class: 'image-field' });
        const show = () => box.replaceChildren(h('div', { class: 'thumbs' }, (data[name] || []).map((id, i) => h('figure', {}, h('img', { src: media[id]?.thumb || '', alt: media[id]?.alt[D.lang] || media[id]?.name || '' }),
          h('div', {}, h('button', { type: 'button', class: 'icon', disabled: i === 0, 'aria-label': T('Bild %s nach vorn', i + 1), onclick: () => { const l = [...data[name]]; [l[i - 1], l[i]] = [l[i], l[i - 1]]; set(l, 0); show(); } }, '←'),
            h('button', { type: 'button', class: 'icon', 'aria-label': T('Bild %s entfernen', i + 1), onclick: () => { set(data[name].filter((_, j) => j !== i), 0); show(); } }, '✕'))))),
        h('button', { type: 'button', class: 'button is-plain', onclick: async () => { const m = await Cms.pick('image', D); if (m) { media[m.id] = m; set([...(data[name] || []), m.id], 0); show(); } } }, T('Bild hinzufügen')));
        show();
        return h('div', {}, h('span', { class: 'label' }, def.label), box);
      }
      case 'columns':
        return h('div', { class: 'stack' }, labelled(T('Zahl der Spalten'), h('select', { onchange: (e) => setColumns(data, Number(e.target.value)) }, [2, 3, 4].map((n) => h('option', { value: n, selected: v.length === n }, String(n))))),
          E.mode === 'page' ? null : v.map((list, n) => h('div', { class: 'col-cards', role: 'group', 'aria-label': T('Spalte %s', n + 1) }, h('span', { class: 'label' }, T('Spalte %s', n + 1)), cards(list, { parent: data.id, col: n }))));
      case 'items': {
        const box = h('div', { class: 'items' });
        const show = (focus) => {
          const list = data[name] ||= [];
          box.replaceChildren(...list.map((item, i) => h('div', { class: 'item', role: 'group', 'aria-label': `${def.item_label} ${i + 1}` },
            h('div', { class: 'item-head' }, h('strong', {}, `${def.item_label} ${i + 1}`), h('span', {},
              h('button', { type: 'button', class: 'icon', disabled: i === 0, 'aria-label': T('%s nach oben', `${def.item_label} ${i + 1}`), onclick: () => { list.splice(i - 1, 0, ...list.splice(i, 1)); changed(0); show(); } }, '↑'),
              h('button', { type: 'button', class: 'icon', disabled: i === list.length - 1, 'aria-label': T('%s nach unten', `${def.item_label} ${i + 1}`), onclick: () => { list.splice(i + 1, 0, ...list.splice(i, 1)); changed(0); show(); } }, '↓'),
              h('button', { type: 'button', class: 'icon', 'aria-label': T('%s löschen', `${def.item_label} ${i + 1}`), onclick: () => { list.splice(i, 1); changed(0); show(); gone(def.item_label); } }, '✕'))),
            Object.entries(def.fields).map(([k, f]) => field(f, item, k, def.fields)))),
          h('button', { type: 'button', class: 'button is-plain', onclick: () => { list.push({}); changed(0); show(true); } }, T('%s hinzufügen', def.item_label)));
          if (focus) box.querySelector('.item:last-of-type input, .item:last-of-type button')?.focus();
        };
        show();
        return h('div', { role: 'group', 'aria-label': def.label }, h('span', { class: 'label' }, def.label), box);
      }
    }
    return null;
  }

  // ---- Bausteine -------------------------------------------------------------------------
  const listsOf = (b) => (b.type === 'columns' ? b.columns : []);
  /** Wo ein Baustein liegt: Liste, Stelle und bei Spalten der umgebende Baustein. */
  function locate(id) {
    const index = doc.blocks.findIndex((b) => b.id === id);
    if (index >= 0) return { block: doc.blocks[index], list: doc.blocks, index, parent: null, col: null };
    for (const parent of doc.blocks) {
      for (const [col, list] of listsOf(parent).entries()) {
        const at = list.findIndex((b) => b.id === id);
        if (at >= 0) return { block: list[at], list, index: at, parent, col };
      }
    }
    return null;
  }
  const listAt = (to) => (to.col === null ? doc.blocks : locate(to.parent).block.columns[to.col]);

  function fresh(type) {
    const b = { id: newId(), type };
    Object.entries(schema[type].fields).forEach(([k, f]) => { b[k] = f.type === 'columns' ? [[], []] : f.type === 'items' ? [{}] : f.type === 'images' ? [] : ['image', 'file'].includes(f.type) ? null : f.default ?? ''; });
    return b;
  }

  function copy(b) {
    const c = structuredClone(b);
    c.id = newId();
    listsOf(c).flat().forEach((x) => { x.id = newId(); });
    return c;
  }

  /** Nach jeder Änderung der Reihenfolge: speichern, Liste und Seite nachziehen. */
  function reordered() {
    render();
    E.page?.arrange();
    mark(false);
    changed(0);
  }

  /** Verschiebt an eine Stelle { parent, col, index }, gezählt mit dem Baustein an seinem alten Platz. */
  function moveTo(id, to) {
    const from = locate(id);
    const list = listAt(to);
    const index = list === from.list && from.index < to.index ? to.index - 1 : to.index;
    if (list === from.list && index === from.index) return;
    from.list.splice(from.index, 1);
    list.splice(index, 0, from.block);
    reordered();
  }

  function insert(b, to) {
    listAt(to).splice(to.index, 0, b);
    E.openId = b.id;
    reordered();
  }

  function remove(id) {
    const { list, index, block } = locate(id);
    list.splice(index, 1);
    E.openId = null;
    reordered();
    gone(schema[block.type].label, () => { if (E.mode === 'page') { E.openId = id; render(); E.page.focusBlock(id); } else open(id, true); });
  }

  /** „Zurückholen“ gilt nur bis zur nächsten Änderung, danach nähme es das Falsche zurück. */
  let goneToast = null;
  function gone(what, then) {
    goneToast = Cms.toast(T('%s gelöscht.', what), h('button', { type: 'button', onclick: () => { undo(); then?.(); } }, T('Zurückholen')));
  }

  /** Zahl der Spalten. Bausteine aus wegfallenden Spalten rücken in die letzte. */
  function setColumns(b, count) {
    while (b.columns.length < count) b.columns.push([]);
    const rest = b.columns.splice(count).flat();
    b.columns[count - 1].push(...rest);
    reordered();
  }

  const kinds = (nested) => Object.entries(schema).filter(([type, s]) => !s.deleted && !(nested && topOnly.has(type)));

  // ---- Bausteinliste ---------------------------------------------------------------------
  const newId = () => 'b' + [...crypto.getRandomValues(new Uint8Array(4))].map((x) => x.toString(16).padStart(2, '0')).join('');
  const plain = (html) => new DOMParser().parseFromString(String(html).replace(/</g, ' <'), 'text/html').body.textContent.trim().replace(/\s+/g, ' ');
  const summary = (b) => plain(b.heading || b.title || b.caption || b.text || b.items?.[0]?.title || b.items?.[0]?.question || b.items?.[0]?.label || b.items?.[0]?.text || b.items?.[0]?.name || b.url || '').slice(0, 90);

  function open(id, focus = false) {
    E.openId = E.openId === id && !focus ? null : id;
    render();
    mark(!focus);
    if (focus && id) {
      const card = panel.querySelector(`[data-card="${id}"]`);
      card?.scrollIntoView({ block: 'nearest' });
      card?.querySelector('.card-body input:not([type=checkbox]):not([hidden]), .card-body textarea, .card-body .rich, .card-toggle')?.focus({ preventScroll: true });
    }
  }

  /** Auswahl aller Arten; für Spalten ohne die, die dort nicht hineinpassen. */
  function add(to, then) {
    const d = Cms.dialog(T('Baustein hinzufügen'), groups(kinds(to.col !== null)).flatMap(([title, list]) => [h('h3', {}, title), h('div', { class: 'kinds' }, list.map(([type, s]) => h('button', { type: 'button', onclick: () => {
      const b = fresh(type);
      d.close();
      insert(b, to);
      then(b.id);
    } }, h('strong', {}, s.label), h('span', {}, s.help))))]));
  }

  /** Arten nach Gruppen: [Name, Liste], eigene zuletzt. */
  function groups(list) {
    const out = new Map();
    list.forEach((x) => { const g = x[1].own ? T('Eigene Bausteine') : x[1].group; if (!out.has(g)) out.set(g, []); out.get(g).push(x); });
    return [...out];
  }

  function move(id, by) {
    const { list, index, parent, col } = locate(id);
    if (!list[index + by]) return false;
    moveTo(id, { parent: parent?.id, col, index: by > 0 ? index + 2 : index - 1 });
    return true;
  }

  const holder = h('div', { class: 'stack-blocks' });
  const contains = (b, id) => b.id === id || listsOf(b).flat().some((x) => x.id === id);
  function cards(blocks, where) {
    const kids = [];
    const start = (index) => add({ ...where, index }, (id) => open(id, true));
    blocks.forEach((b, i) => {
      const s = schema[b.type];
      const on = contains(b, E.openId);
      const name = T('%s, Baustein %s', s.label, i + 1);
      const step = (by) => () => { move(b.id, by); panel.querySelector(`[data-card="${b.id}"] > .card-head [data-move="${by}"]:not(:disabled), [data-card="${b.id}"] .card-toggle`)?.focus(); };
      kids.push(h('div', { class: 'insert' }, h('button', { type: 'button', 'aria-label': T('Baustein vor „%s“ einfügen', name), title: T('Hier einfügen'), onclick: () => start(i) }, '+')));
      kids.push(h('div', { class: `card${on ? ' is-open' : ''}`, 'data-card': b.id },
        h('div', { class: 'card-head' },
          h('button', { type: 'button', class: 'card-toggle', 'aria-expanded': String(on), onclick: () => { if (on) { E.openId = null; render(); mark(false); } else open(b.id); panel.querySelector(`[data-card="${b.id}"] .card-toggle`).focus(); } }, h('strong', {}, s.label), h('span', {}, summary(b))),
          h('button', { type: 'button', class: 'icon', 'data-move': '-1', disabled: i === 0, 'aria-label': T('%s nach oben', name), onclick: step(-1) }, '↑'),
          h('button', { type: 'button', class: 'icon', 'data-move': '1', disabled: i === blocks.length - 1, 'aria-label': T('%s nach unten', name), onclick: step(1) }, '↓'),
          h('button', { type: 'button', class: 'icon', 'aria-label': T('%s löschen', name), title: T('Löschen'), onclick: () => { remove(b.id); panel.querySelectorAll('.card-toggle')[0]?.focus(); } }, '✕')),
        on ? h('div', { class: 'card-body' }, retired(s), fields(s.fields, b), h('div', { class: 'card-foot' },
          h('button', { type: 'button', class: 'quiet', onclick: () => { const c = copy(b); insert(c, { ...where, index: i + 1 }); open(c.id, true); } }, T('Verdoppeln')),
          h('button', { type: 'button', class: 'danger', onclick: () => remove(b.id) }, T('Löschen')))) : null));
    });
    kids.push(h('button', { type: 'button', class: `button is-plain${where.col === null ? ' add-last' : ' add-inner'}`, 'aria-label': where.col === null ? false : T('Baustein in Spalte %s hinzufügen', where.col + 1), onclick: () => start(blocks.length) }, T('Baustein hinzufügen')));
    return kids;
  }
  /** Hinweis, wenn es die Art nicht mehr gibt. */
  const retired = (s) => (s.deleted ? h('p', { class: 'help' }, T('Diese Baustein-Art wurde gelöscht. Vorhandene Bausteine funktionieren weiter.')) : null);

  function render() {
    if (E.mode === 'page') E.page.side(); else holder.replaceChildren(...cards(doc.blocks, { col: null }));
  }
  holder.addEventListener('input', () => {
    const b = locate(E.openId)?.block;
    const s = b && panel.querySelector(`[data-card="${b.id}"] .card-toggle span`);
    if (s) s.textContent = summary(b);
  });

  // ---- Angaben zur Seite -----------------------------------------------------------------
  const slug = h('input', { class: 'slug-input', value: doc.slug, maxlength: 100, onchange: (e) => { doc.slug = e.target.value.trim(); autoSlug = doc.slug === '' && D.status === 'draft'; changed(0); } });
  const title = h('input', { class: 'title-input', value: doc.title, maxlength: 200, oninput: (e) => { doc.title = e.target.value; changed(); } });
  const about = h('div', { class: 'page-fields' });
  /** Zeichnet die Angaben neu, zum Beispiel nach „Rückgängig“. */
  function fill() {
    title.value = doc.title;
    slug.value = doc.slug;
    about.replaceChildren(...[h('label', {}, T('Titel'), title),
    D.type === 'post' ? h('label', {}, T('Datum'), h('input', { type: 'date', value: doc.date, onchange: (e) => { doc.date = e.target.value; changed(0); } })) : null,
    h('details', { open: about.querySelector('details')?.open }, h('summary', {}, T('Adresse, Beschreibung und Vorschaubild')), h('div', {},
      D.home ? null : h('div', {}, h('label', {}, T('Adresse'), h('span', { class: 'addr' }, h('span', { title: D.path }, D.path), slug)), h('p', { class: 'help' }, T('Alte Adressen leiten nach einer Änderung automatisch weiter.'))),
      labelled(T('Kurzbeschreibung'), h('textarea', { rows: 3, maxlength: 500, value: doc.description, oninput: (e) => { doc.description = e.target.value; changed(); } }), T('Erscheint in Suchmaschinen und beim Teilen. Ein bis zwei Sätze reichen.')),
      h('div', {}, h('span', { class: 'label' }, D.type === 'post' ? T('Titelbild') : T('Vorschaubild beim Teilen')), Cms.imageField(doc.image, media, D, (id) => { doc.image = id; changed(0); }))))].filter(Boolean));
  }
  fill();
  if (doc.blocks.length === 1 && summary(doc.blocks[0]) === '') E.openId = doc.blocks[0].id; // neue Seite: gleich losschreiben

  // ---- Ansichten „Seite“ und „Formular“ --------------------------------------------------
  function setMode(mode) {
    E.page?.leave();
    E.mode = mode;
    root.classList.toggle('is-page-mode', mode === 'page');
    root.querySelectorAll('[data-mode]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.mode === mode));
    root.querySelectorAll('[data-only]').forEach((x) => { x.hidden = x.dataset.only !== mode; });
    if (mode === 'page') E.page.enter(); else { panel.replaceChildren(about, holder); E.page?.exit(); }
    render();
    mark(true);
  }

  /** Startet den Editor, sobald auch admin-page.js geladen ist. */
  function start(page) {
    E.page = page;
    frame.addEventListener('load', wire);
    let mode = 'page';
    try { mode = localStorage.getItem('easycms-editor') === 'form' ? 'form' : 'page'; } catch { /* Speicher gesperrt */ }
    root.querySelectorAll('[data-mode]').forEach((b) => b.addEventListener('click', () => {
      try { localStorage.setItem('easycms-editor', b.dataset.mode); } catch { /* dann eben nicht */ }
      setMode(b.dataset.mode);
    }));
    setMode(mode);
    showPane(mode === 'page' ? 'stage' : 'blocks');
    // Nicht auf das letzte Bild warten: Sobald die Seite steht, kann man schreiben.
    const early = setInterval(() => {
      const page = frame.contentDocument;
      if (page?.getElementById('main') && page.readyState !== 'loading') { clearInterval(early); wire(); }
    }, 30);
    showHistory();
    showStatus();
    say(D.status === 'live' ? T('Alles gespeichert') : T('Entwurf gespeichert'));
  }

  return Object.assign(E, { start, about, title, changed, render, mark, locate, find, fresh, copy, insert, moveTo, move, remove, add, kinds, groups, topOnly, colsOf, fields, retired, richTools, labelled, showPane,
    redraw: () => { if (!dirty && !running) draw(lastHtml); } });
})();
