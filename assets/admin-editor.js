'use strict';
// Baustein-Editor: links Formulare, rechts die Vorschau. Gespeichert wird laufend als Entwurf.
(() => {
  const root = document.querySelector('[data-editor]');
  const D = readJson('data');
  const { doc, schema, media } = D;
  const panel = root.querySelector('.blocks');
  const panes = root.querySelector('.panes');
  const frame = root.querySelector('iframe');
  const stateEl = root.querySelector('.save-state');
  const publishBtn = root.querySelector('[data-publish]');
  const conflictEl = root.querySelector('.conflict');
  let openId = null;
  let autoSlug = D.autoSlug;

  // ---- Speichern -------------------------------------------------------------------------
  let dirty = false, running = null, timer = null, blocked = false;

  const say = (text, error = false) => { stateEl.textContent = text; stateEl.classList.toggle('is-error', error); };

  function showStatus() {
    const label = { live: T('Online'), changed: T('Online, Änderungen offen'), draft: T('Entwurf') }[D.status];
    root.querySelector('.status-slot').replaceChildren(h('span', { class: `tag is-${D.status}` }, label));
    root.querySelectorAll('[data-if-live]').forEach((x) => { x.hidden = D.status === 'draft'; });
    root.querySelectorAll('[data-if-changed]').forEach((x) => { x.hidden = D.status !== 'changed'; });
    publishBtn.disabled = D.status === 'live' && !dirty;
  }

  function changed(wait = 600) {
    dirty = true;
    publishBtn.disabled = false;
    if (blocked) return;
    say(T('Wird gespeichert …'));
    clearTimeout(timer);
    timer = setTimeout(save, wait);
  }

  /** Läuft nie doppelt; was währenddessen geändert wird, folgt im nächsten Durchgang. */
  function save() {
    clearTimeout(timer);
    if (running) return running.then(() => (dirty && !blocked ? save() : undefined));
    if (!dirty) return Promise.resolve(true);
    dirty = false;
    running = Cms.send(`${D.api}/save`, { id: D.id, lang: D.lang, version: D.version, doc: { ...doc, slug: autoSlug ? '' : doc.slug } })
      .then((r) => {
        D.version = r.version;
        D.status = r.status;
        if (doc.slug !== r.slug && (autoSlug || doc.slug === '')) { doc.slug = r.slug; const f = panel.querySelector('.slug-input'); if (f && f !== document.activeElement) f.value = r.slug; }
        draw(r.html);
        if (!dirty) { say(T('Entwurf gespeichert')); }
        showStatus();
        return true;
      }, (e) => {
        dirty = true;
        if (e.status === 409) conflict(e);
        else if (e.status === 401) say(T('Du bist abgemeldet. Melde dich in einem neuen Tab an, dann geht es hier weiter.'), true);
        else say(T('Noch nicht gespeichert: %s', e.message), true);
        if (e.status === 0 || e.status === 401 || e.status >= 500) timer = setTimeout(save, 5000);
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
    try {
      const r = await Cms.send(`${D.api}/publish`, { id: D.id, lang: D.lang, version: D.version });
      D.version = r.version;
      D.status = r.status;
      say(T('Alles gespeichert'));
      root.querySelector('a[data-if-live]').href = r.url;
      Cms.toast(T('Veröffentlicht.'), h('a', { href: r.url, target: '_blank', rel: 'noopener' }, T('Seite ansehen')));
    } catch (e) {
      if (e.status === 409) conflict(e); else say(e.message, true);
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
    main.innerHTML = html; // vom Server aus geprüften Bausteinen erzeugt; Skripte sperrt die Inhaltsrichtlinie
    mark(false);
  }

  function mark(scroll) {
    const page = frame.contentDocument;
    page?.querySelectorAll('.is-selected').forEach((x) => x.classList.remove('is-selected'));
    const el = openId && page?.querySelector(`[data-block="${openId}"]`);
    if (!el) return;
    el.classList.add('is-selected');
    if (scroll) el.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
  }

  function wire() {
    const page = frame.contentDocument;
    if (!page?.getElementById('main') || page.documentElement.dataset.wired) return;
    page.documentElement.dataset.wired = '1';
    page.addEventListener('click', (e) => {
      const block = e.target.closest('[data-block]');
      if (e.target.closest('a,button,summary') || block) e.preventDefault();
      if (block) { showPane('blocks'); open(block.dataset.block, true); } else if (e.target.closest('.page-head')) { showPane('blocks'); panel.querySelector('.title-input').focus(); }
    }, true);
    page.addEventListener('submit', (e) => e.preventDefault(), true);
    mark(false);
  }
  frame.addEventListener('load', wire);
  if (frame.contentDocument?.readyState === 'complete') wire();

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
    const free = h('input', { value: known || gone ? '' : value, placeholder: T('https://… oder name@beispiel.de'), 'aria-label': T('%s: Adresse', label), hidden: known || gone || value === '' });
    const groups = new Map();
    D.links.forEach((l) => { if (!groups.has(l.group)) groups.set(l.group, []); groups.get(l.group).push(h('option', { value: l.value, selected: l.value === value }, l.label)); });
    const select = h('select', {}, h('option', { value: '' }, T('Kein Link')), h('option', { value: '*', selected: value !== '' && !known && !gone }, T('Andere Adresse, E-Mail oder Telefon')), gone ? h('option', { value, selected: true }, T('Dieses Ziel gibt es nicht mehr')) : null,
      [...groups].map(([g, options]) => h('optgroup', { label: g }, options)));
    select.addEventListener('change', () => { free.hidden = select.value !== '*'; if (select.value === '*') { free.focus(); } else { onChange(select.value); } });
    free.addEventListener('change', () => {
      let v = free.value.trim();
      if (/^[^\s@/:]+@[^\s@/]+\.[a-z]{2,}$/i.test(v)) v = `mailto:${v}`;
      else if (/^\+?[\d\s/()-]{6,}$/.test(v)) v = `tel:${v.replace(/[^\d+]/g, '')}`;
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
      if (tag === 'A' && /^(https?:|mailto:|tel:)/i.test(n.getAttribute('href') || '')) el.setAttribute('href', n.getAttribute('href'));
      copy(n, el);
      to.append(el);
    });
    copy(new DOMParser().parseFromString(html, 'text/html').body, out);
    return out.innerHTML;
  }

  function richField(label, value, onChange) {
    const area = h('div', { class: 'rich', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-label': label });
    area.innerHTML = value; // vom Server bereinigt
    const update = () => onChange(area.innerHTML === '<br>' || (area.textContent.trim() === '' && !area.querySelector('table')) ? '' : area.innerHTML);
    const run = (cmd, arg) => { area.focus(); document.execCommand('styleWithCSS', false, false); document.execCommand(cmd, false, arg); update(); reflect(); };
    const inTag = (tag) => { let n = getSelection().anchorNode; while (n && n !== area) { if (n.tagName === tag) return n; n = n.parentNode; } return null; };
    const block = (tag) => () => run('formatBlock', inTag(tag.toUpperCase()) ? 'p' : tag);
    const tools = [
      [T('Fett'), h('b', {}, T('Fett')[0]), () => run('bold'), () => document.queryCommandState('bold')],
      [T('Kursiv'), h('i', {}, T('Kursiv')[0]), () => run('italic'), () => document.queryCommandState('italic')],
      [T('Überschrift'), T('Überschrift'), block('h2'), () => !!inTag('H2')],
      [T('Zwischenüberschrift'), T('Kleine Überschrift'), block('h3'), () => !!inTag('H3')],
      [T('Liste mit Punkten'), T('• Liste'), () => run('insertUnorderedList'), () => !!inTag('UL')],
      [T('Nummerierte Liste'), T('1. Liste'), () => run('insertOrderedList'), () => !!inTag('OL')],
      [T('Link setzen oder ändern'), T('Link'), askLink, () => !!inTag('A')],
      [T('Tabelle einfügen'), T('Tabelle'), () => run('insertHTML', `<table><tbody>${'<tr><td><br></td><td><br></td></tr>'.repeat(3)}</tbody></table><p><br></p>`), null],
    ];
    const buttons = tools.map(([name, face, fn, on]) => { const b = h('button', { type: 'button', 'aria-label': name, title: name, 'aria-pressed': on ? 'false' : false, onmousedown: (e) => e.preventDefault(), onclick: fn }, face); b.isOn = on; return b; });
    const reflect = () => { if (area.contains(getSelection().anchorNode)) buttons.forEach((b) => b.isOn && b.setAttribute('aria-pressed', b.isOn())); };

    function askLink() {
      const sel = getSelection();
      if (!sel.rangeCount || !area.contains(sel.anchorNode)) { area.focus(); return; }
      const old = inTag('A');
      const range = sel.getRangeAt(0).cloneRange();
      if (old) range.selectNodeContents(old);
      let target = old?.getAttribute('href') || '';
      const words = h('input', { value: range.toString() });
      const set = () => {
        document.activeElement?.blur(); // freie Adresse übernehmen
        d.close();
        area.focus();
        sel.removeAllRanges();
        sel.addRange(range);
        if (old && !target) { run('unlink'); return; }
        if (!target) return;
        const same = range.toString() !== '' && words.value === range.toString();
        if (same) { run('createLink', target); return; } // behält Fettschrift und Ähnliches
        const a = h('a', { href: target }, words.value.trim() || target);
        run('insertHTML', a.outerHTML);
      };
      const d = Cms.dialog(T('Link'), h('div', { class: 'stack' }, h('label', {}, T('Text des Links'), words), linkField(T('Wohin führt er?'), target, (v) => { target = v; }),
        h('div', { class: 'row' }, h('button', { type: 'button', class: 'button', onclick: set }, T('Übernehmen')))), true);
    }

    document.execCommand('defaultParagraphSeparator', false, 'p');
    area.addEventListener('input', update);
    area.addEventListener('keyup', reflect);
    area.addEventListener('mouseup', reflect);
    area.addEventListener('focus', () => { if (area.innerHTML === '') { area.innerHTML = '<p><br></p>'; getSelection().collapse(area.firstChild, 0); } });
    area.addEventListener('paste', (e) => {
      e.preventDefault();
      const html = e.clipboardData.getData('text/html');
      if (html) { document.execCommand('insertHTML', false, tidy(html)); return; }
      const parts = e.clipboardData.getData('text/plain').split(/\r?\n\s*\r?\n/);
      const esc = (s) => h('i', {}, s).innerHTML.replace(/\r?\n/g, '<br>');
      document.execCommand('insertHTML', false, parts.length > 1 ? parts.map((p) => `<p>${esc(p)}</p>`).join('') : esc(parts[0]));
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
    return h('div', { class: 'rich-box' }, h('span', { class: 'label' }, label), h('div', { class: 'rich-tools', role: 'group', 'aria-label': T('Formatierung') }, buttons), area);
  }

  function field(def, data, name) {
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
      case 'bool':
        return h('label', { class: 'check' }, h('input', { type: 'checkbox', checked: !!v, onchange: (e) => set(e.target.checked, 0) }), def.label);
      case 'link':
        return linkField(def.label, v ?? '', (x) => set(x, 0));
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
      case 'items': {
        const box = h('div', { class: 'items' });
        const show = (focus) => {
          const list = data[name] ||= [];
          box.replaceChildren(...list.map((item, i) => h('div', { class: 'item', role: 'group', 'aria-label': `${def.item_label} ${i + 1}` },
            h('div', { class: 'item-head' }, h('strong', {}, `${def.item_label} ${i + 1}`), h('span', {},
              h('button', { type: 'button', class: 'icon', disabled: i === 0, 'aria-label': T('%s nach oben', `${def.item_label} ${i + 1}`), onclick: () => { list.splice(i - 1, 0, ...list.splice(i, 1)); changed(0); show(); } }, '↑'),
              h('button', { type: 'button', class: 'icon', disabled: i === list.length - 1, 'aria-label': T('%s nach unten', `${def.item_label} ${i + 1}`), onclick: () => { list.splice(i + 1, 0, ...list.splice(i, 1)); changed(0); show(); } }, '↓'),
              h('button', { type: 'button', class: 'icon', 'aria-label': T('%s löschen', `${def.item_label} ${i + 1}`), onclick: () => { const [gone] = list.splice(i, 1); changed(0); show(); undoToast(def.item_label, () => { list.splice(i, 0, gone); show(); }); } }, '✕'))),
            Object.entries(def.fields).map(([k, f]) => field(f, item, k)))),
          h('button', { type: 'button', class: 'button is-plain', onclick: () => { list.push({}); changed(0); show(true); } }, T('%s hinzufügen', def.item_label)));
          if (focus) box.querySelector('.item:last-of-type input, .item:last-of-type button')?.focus();
        };
        show();
        return h('div', { role: 'group', 'aria-label': def.label }, h('span', { class: 'label' }, def.label), box);
      }
    }
    return null;
  }

  // ---- Bausteinliste ---------------------------------------------------------------------
  const newId = () => 'b' + [...crypto.getRandomValues(new Uint8Array(4))].map((x) => x.toString(16).padStart(2, '0')).join('');
  const plain = (html) => new DOMParser().parseFromString(String(html).replace(/</g, ' <'), 'text/html').body.textContent.trim().replace(/\s+/g, ' ');
  const summary = (b) => plain(b.heading || b.title || b.caption || b.text || b.items?.[0]?.title || b.items?.[0]?.question || b.items?.[0]?.label || b.url || '').slice(0, 90);

  function undoToast(what, back) {
    const t = Cms.toast(T('%s gelöscht.', what), h('button', { type: 'button', onclick: () => { back(); changed(0); t.remove(); } }, T('Rückgängig')));
  }

  function open(id, focus = false) {
    openId = openId === id && !focus ? null : id;
    list();
    mark(!focus);
    if (focus && id) {
      const card = panel.querySelector(`[data-card="${id}"]`);
      card?.scrollIntoView({ block: 'nearest' });
      card?.querySelector('.card-body input:not([type=checkbox]):not([hidden]), .card-body textarea, .card-body .rich, .card-toggle')?.focus({ preventScroll: true });
    }
  }

  function add(at) {
    const d = Cms.dialog(T('Baustein hinzufügen'), h('div', { class: 'kinds' }, Object.entries(schema).map(([type, s]) => h('button', { type: 'button', onclick: () => {
      const b = { id: newId(), type };
      Object.entries(s.fields).forEach(([k, f]) => { b[k] = f.type === 'items' ? [{}] : f.type === 'images' ? [] : ['image', 'file'].includes(f.type) ? null : f.default ?? ''; });
      doc.blocks.splice(at, 0, b);
      d.close();
      changed(0);
      open(b.id, true);
    } }, h('strong', {}, s.label), h('span', {}, s.help)))));
  }

  function move(i, by) {
    const [b] = doc.blocks.splice(i, 1);
    doc.blocks.splice(i + by, 0, b);
    changed(0);
    list();
    panel.querySelector(`[data-card="${b.id}"] [data-move="${by}"]:not(:disabled), [data-card="${b.id}"] .card-toggle`)?.focus();
  }

  const holder = h('div', { class: 'stack-blocks' });
  function list() {
    const kids = [];
    doc.blocks.forEach((b, i) => {
      const s = schema[b.type];
      const on = b.id === openId;
      const name = T('%s, Baustein %s', s.label, i + 1);
      kids.push(h('div', { class: 'insert' }, h('button', { type: 'button', 'aria-label': T('Baustein vor „%s“ einfügen', name), title: T('Hier einfügen'), onclick: () => add(i) }, '+')));
      kids.push(h('div', { class: `card${on ? ' is-open' : ''}`, 'data-card': b.id },
        h('div', { class: 'card-head' },
          h('button', { type: 'button', class: 'card-toggle', 'aria-expanded': String(on), onclick: () => { open(b.id); panel.querySelector(`[data-card="${b.id}"] .card-toggle`).focus(); } }, h('strong', {}, s.label), h('span', {}, summary(b))),
          h('button', { type: 'button', class: 'icon', 'data-move': '-1', disabled: i === 0, 'aria-label': T('%s nach oben', name), onclick: () => move(i, -1) }, '↑'),
          h('button', { type: 'button', class: 'icon', 'data-move': '1', disabled: i === doc.blocks.length - 1, 'aria-label': T('%s nach unten', name), onclick: () => move(i, 1) }, '↓')),
        on ? h('div', { class: 'card-body' }, Object.entries(s.fields).map(([k, f]) => field(f, b, k)), h('div', { class: 'card-foot' },
          h('button', { type: 'button', class: 'quiet', onclick: () => { const c = structuredClone(b); c.id = newId(); doc.blocks.splice(i + 1, 0, c); changed(0); open(c.id, true); } }, T('Verdoppeln')),
          h('button', { type: 'button', class: 'danger', onclick: () => { doc.blocks.splice(i, 1); openId = null; changed(0); list(); undoToast(s.label, () => { doc.blocks.splice(i, 0, b); list(); }); } }, T('Löschen')))) : null));
    });
    kids.push(h('button', { type: 'button', class: 'button is-plain add-last', onclick: () => add(doc.blocks.length) }, T('Baustein hinzufügen')));
    holder.replaceChildren(...kids);
  }
  holder.addEventListener('input', () => {
    const b = doc.blocks.find((x) => x.id === openId);
    const s = b && panel.querySelector(`[data-card="${b.id}"] .card-toggle span`);
    if (s) s.textContent = summary(b);
  });

  // ---- Angaben zur Seite -----------------------------------------------------------------
  const slug = h('input', { class: 'slug-input', value: doc.slug, maxlength: 100, onchange: (e) => { doc.slug = e.target.value.trim(); autoSlug = doc.slug === '' && D.status === 'draft'; changed(0); } });
  panel.append(h('div', { class: 'page-fields' },
    h('label', {}, T('Titel'), h('input', { class: 'title-input', value: doc.title, maxlength: 200, oninput: (e) => { doc.title = e.target.value; changed(); } })),
    D.type === 'post' ? h('label', {}, T('Datum'), h('input', { type: 'date', value: doc.date, onchange: (e) => { doc.date = e.target.value; changed(0); } })) : null,
    h('details', {}, h('summary', {}, T('Adresse, Beschreibung und Vorschaubild')), h('div', {},
      D.home ? null : h('div', {}, h('label', {}, T('Adresse'), h('span', { class: 'addr' }, h('span', { title: D.path }, D.path), slug)), h('p', { class: 'help' }, T('Alte Adressen leiten nach einer Änderung automatisch weiter.'))),
      labelled(T('Kurzbeschreibung'), h('textarea', { rows: 3, maxlength: 500, value: doc.description, oninput: (e) => { doc.description = e.target.value; changed(); } }), T('Erscheint in Suchmaschinen und beim Teilen. Ein bis zwei Sätze reichen.')),
      h('div', {}, h('span', { class: 'label' }, D.type === 'post' ? T('Titelbild') : T('Vorschaubild beim Teilen')), Cms.imageField(doc.image, media, D, (id) => { doc.image = id; changed(0); }))))), holder);
  if (doc.blocks.length === 1 && summary(doc.blocks[0]) === '') openId = doc.blocks[0].id; // neue Seite: gleich losschreiben
  list();
  showStatus();
  say(D.status === 'live' ? T('Alles gespeichert') : T('Entwurf gespeichert'));
})();
