'use strict';
// Editor, zweiter Teil: die Ansicht „Seite“. Geschrieben wird direkt in der Vorschau, Bausteine lassen sich ziehen.
// Griff, Leiste und Einfügelinie liegen in einem Schattenbaum über der Seite, damit Design und Editor sich nicht stören.
Editor.start((() => {
  const E = Editor;
  const { root, D, doc, schema, media, frame, panel } = E;
  const announceEl = root.querySelector('[data-announce]');
  const say = (text) => { announceEl.textContent = text; };
  let page = null, ui = null, editing = null, pressing = false, dragging = false, pending, wanted = null;

  // ---- Werte lesen und schreiben ----------------------------------------------------------
  const steps = (path) => path.split('.').map((p) => (/^\d+$/.test(p) ? Number(p) : p));
  function put(data, path, value) {
    const keys = steps(path);
    const last = keys.pop();
    const at = keys.reduce((d, k) => (d[k] ??= {}), data);
    if (Array.isArray(at) && last >= at.length) at.push(value); else at[last] = value;
  }
  function definition(id, path) {
    if (!id) return { type: 'text', max: 200, inline: true };
    return steps(path).reduce((d, k) => (typeof k === 'number' ? d : d.fields[k]), schema[E.locate(id).block.type]);
  }
  const read = (id, path) => (id ? steps(path).reduce((d, k) => d?.[k], E.locate(id)?.block) : doc.title) ?? '';
  const idOf = (el) => el.closest('[data-block]')?.dataset.block ?? null;
  /** Reiner Text eines Elements. innerText wäre falsch, sobald ein Design Großbuchstaben erzwingt. */
  function plain(el) {
    if (el.lines) return [...el.childNodes].map((c, i) => (c.nodeName === 'BR' ? '\n' : (i && c.nodeName === 'DIV' ? '\n' : '') + c.textContent)).join('').replace(/\u00a0/g, ' ').replace(/\n$/, '');
    let out = '';
    const walk = (n) => n.childNodes.forEach((c) => {
      if (c.nodeType === 3) out += c.data.replace(/[\t\r\n ]+/g, ' ');
      else if (c.nodeName === 'BR') out += '\n';
      else { if (/^(DIV|P)$/.test(c.nodeName) && out !== '') out += '\n'; walk(c); }
    });
    walk(el);
    return out.replace(/\u00a0/g, ' ').replace(/ *\n */g, '\n').replace(/\n$/, '');
  }
  function richValue(html) {
    const box = document.implementation.createHTMLDocument('').createElement('div');
    box.innerHTML = html;
    box.querySelectorAll('a[data-href]').forEach((a) => { a.setAttribute('href', a.dataset.href); a.removeAttribute('data-href'); });
    return box.innerHTML;
  }

  // ---- Schreiben auf der Seite ------------------------------------------------------------
  /** Ein Umbruch ganz am Ende wird erst sichtbar, wenn noch einer folgt. plain() lässt ihn wieder weg. */
  const show = (el, value) => { el.textContent = value + (el.lines && value.endsWith('\n') ? '\n' : ''); };
  /** Macht Bausteine auswählbar und ihre Texte beschreibbar. */
  function decorate(el) {
    el.querySelectorAll('[data-edit]').forEach((x) => { x.known ??= read(idOf(x), x.dataset.edit); });
    if (E.mode !== 'page') return;
    [el, ...el.querySelectorAll('[data-block]')].forEach((x) => { if (x.dataset.block) x.tabIndex = 0; });
    el.querySelectorAll('[data-edit]').forEach((x) => {
      if (x.dataset.kind === 'rich') x.contentEditable = 'true';
      else { try { x.contentEditable = 'plaintext-only'; } catch { x.contentEditable = 'true'; } }
      x.tabIndex = -1;
      x.draggable = false;
      x.setAttribute('role', 'textbox');
      x.setAttribute('aria-label', x.dataset.label);
      if (x.dataset.kind !== 'text') x.setAttribute('aria-multiline', 'true');
      if (x.dataset.kind === 'area' && !x.lines) { x.lines = true; show(x, String(x.known).replace(/\r\n?/g, '\n')); x.style.whiteSpace = 'pre-wrap'; } // Umbrüche als Zeichen: So setzt sie auch der Browser
    });
    el.querySelectorAll('a,button,summary,input,textarea,img').forEach((x) => { if (!x.dataset.edit) x.tabIndex = -1; x.draggable = false; });
  }
  function undecorate(el) {
    el.querySelectorAll('[data-block]').forEach((x) => x.removeAttribute('tabindex'));
    el.querySelectorAll('[data-edit]').forEach((x) => ['contenteditable', 'tabindex', 'role', 'aria-label', 'aria-multiline'].forEach((a) => x.removeAttribute(a)));
  }

  /** Schreibt auf die Seite, was woanders geändert wurde: in der Seitenleiste, im Formular oder durch „Rückgängig“. */
  function mirror() {
    page?.querySelectorAll('[data-edit]').forEach((x) => {
      if (x === editing?.el) return;
      const value = read(idOf(x), x.dataset.edit);
      if (value === x.known) return;
      x.known = value;
      x.classList.toggle('ghost', value === '');
      if (x.dataset.kind === 'rich') x.innerHTML = value; else show(x, value); // HTML nur aus dem Textfeld des Editors, Skripte sperrt die Inhaltsrichtlinie
    });
  }

  function begin(el) {
    if (editing?.el === el) return;
    if (editing) end();
    const id = el.closest('[data-block]')?.dataset.block ?? null;
    const path = el.dataset.edit;
    const def = definition(id, path);
    const store = (value) => {
      el.known = value;
      el.classList.toggle('ghost', value === '');
      if (id) put(E.locate(id).block, path, value); else { doc.title = value; E.title.value = value; }
      E.changed();
      if (!def.inline) side(); // das Feld steht auch in der Seitenleiste
      place();
    };
    editing = { el, id, def, store };
    if (el.dataset.kind === 'rich') {
      el.rich ??= E.richTools(el, (html) => editing?.store(richValue(html)));
      editing.rich = el.rich;
      if (el.textContent.trim() === '' && !el.querySelector('table')) { el.innerHTML = '<p><br></p>'; page.getSelection().collapse(el.firstChild, 0); }
    }
    tools();
  }

  function end() {
    if (!editing) return;
    editing = null;
    tools();
    setTimeout(() => E.redraw(), 0);
  }

  function typed(e) {
    if (editing && !editing.rich && editing.el.contains(e.target)) editing.store(plain(editing.el));
  }

  /** Nur Text: keine Formatierung, keine Überlänge. */
  function guard(e) {
    if (!editing || editing.rich || !editing.el.contains(e.target)) return;
    if (e.inputType.startsWith('format') || (e.inputType.startsWith('insert') && !page.getSelection().toString() && plain(editing.el).length >= editing.def.max)) e.preventDefault();
  }
  function paste(e) {
    if (!editing || editing.rich || !editing.el.contains(e.target)) return;
    e.preventDefault();
    let text = e.clipboardData.getData('text/plain').replace(/\r\n?/g, '\n');
    if (editing.el.dataset.kind === 'text') text = text.replace(/\s*\n\s*/g, ' ');
    const room = editing.def.max - plain(editing.el).length + page.getSelection().toString().length;
    text = text.slice(0, Math.max(0, room)).replace(/[\ud800-\udbff]$/, ''); // kein halbes Emoji
    if (!editing.el.lines) { page.execCommand('insertText', false, text); return; }
    // Von Hand: Der Browser machte aus Zeilen eigene Elemente.
    const range = page.getSelection().getRangeAt(0);
    range.deleteContents();
    const node = page.createTextNode(text);
    range.insertNode(node);
    if (text.endsWith('\n') && editing.el.textContent.endsWith(text) && !node.nextSibling?.textContent) node.after('\n');
    page.getSelection().collapse(node, text.length);
    editing.store(plain(editing.el));
  }

  async function pickImage(id, path) {
    const got = await Cms.pick('image', D);
    if (!got || !E.locate(id)) return;
    media[got.id] = got;
    put(E.locate(id).block, path, got.id);
    E.changed(0);
    side();
  }

  // ---- Auswahl ----------------------------------------------------------------------------
  function select(id) {
    if (pressing) { pending = id; return; } // erst beim Loslassen: Platzhalter dürfen den Text nicht unter dem Zeiger verschieben
    if (E.openId === id) { place(); return; }
    E.openId = id;
    const hold = editing?.el || (id && E.find(id));
    const before = hold?.getBoundingClientRect().top;
    page.querySelectorAll('details[data-shown]').forEach((d) => { d.open = false; delete d.dataset.shown; });
    E.mark(false);
    shown();
    if (hold) page.defaultView.scrollBy(0, hold.getBoundingClientRect().top - before);
    side();
    place();
  }
  /** Zugeklappte Antworten aufklappen, solange der Baustein ausgewählt ist. */
  function shown() {
    if (E.openId) E.find(E.openId)?.querySelectorAll('details:not([open])').forEach((d) => { d.open = true; d.dataset.shown = '1'; });
  }
  function focusBlock(id) {
    const el = E.find(id);
    if (!el) { wanted = id; return; } // kommt mit der nächsten Antwort des Servers
    page.defaultView.focus();
    el.focus({ preventScroll: true });
    el.scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    select(id);
  }

  function step(id, by) {
    if (!E.move(id, by)) return;
    focusBlock(id);
    const { list, index } = E.locate(id);
    say(T('Baustein ist jetzt an Stelle %s von %s.', index + 1, list.length));
  }
  function drop(id) {
    const { list, index, parent } = E.locate(id);
    const next = list[index + 1] || list[index - 1] || parent;
    E.remove(id);
    if (next) focusBlock(next.id);
  }
  function double(id) {
    const { block, index, parent, col } = E.locate(id);
    const c = E.copy(block);
    E.insert(c, { parent: parent?.id, col, index: index + 1 });
    focusBlock(c.id);
  }

  /** Wohin ein Klick auf eine Baustein-Art einfügt: nach dem ausgewählten Baustein, in eine leere Spalte oder ans Ende. */
  function spot(type) {
    const at = E.openId && E.locate(E.openId);
    if (!at) return { col: null, index: doc.blocks.length };
    if (at.block.type === 'columns' && !E.topOnly.has(type)) {
      const free = at.block.columns.findIndex((c) => c.length === 0);
      if (free >= 0) return { parent: at.block.id, col: free, index: 0 };
    }
    if (at.parent && E.topOnly.has(type)) return { col: null, index: doc.blocks.indexOf(at.parent) + 1 };
    return { parent: at.parent?.id, col: at.col, index: at.index + 1 };
  }
  function insert(type, to) {
    const b = E.fresh(type);
    E.insert(b, to);
    E.showPane('stage');
    focusBlock(b.id);
    say(T('%s eingefügt.', schema[type].label));
  }
  root.querySelector('[data-add]').addEventListener('click', () => {
    const to = spot('text');
    E.add(to, (id) => focusBlock(id));
  });

  // ---- Leiste über der Seite --------------------------------------------------------------
  function build() {
    const host = page.createElement('div');
    host.id = 'cms-ui';
    const shadow = host.attachShadow({ mode: 'open' });
    ui = { host, bar: h('div', { class: 'bar', hidden: true }), line: h('div', { class: 'line', hidden: true }) };
    shadow.append(h('link', { rel: 'stylesheet', href: D.ui, onload: place }), ui.bar, ui.line);
    page.body.append(host);
  }

  let drawnFor;
  function tools() {
    if (!ui || dragging) return; // sonst verschwände der Griff unter dem Zeiger
    const at = E.mode === 'page' && E.openId ? E.locate(E.openId) : null;
    ui.bar.hidden = !at && !editing?.rich;
    if (ui.bar.hidden) { drawnFor = null; return; }
    const label = at && schema[at.block.type].label;
    const state = JSON.stringify([E.openId, at?.index, at?.list.length, at?.col, !!editing?.rich]);
    if (drawnFor === state && !editing?.rich) return;
    drawnFor = state;
    const grip = at && h('button', { type: 'button', class: 'grip', 'aria-label': T('%s verschieben: ziehen oder Alt mit Pfeiltasten', label), title: T('Ziehen zum Verschieben') }, h('span', { 'aria-hidden': 'true' }, '⠿'), label);
    grip?.addEventListener('pointerdown', (e) => drag(e, grip, { id: at.block.id, type: at.block.type, label }, true));
    grip?.addEventListener('keydown', (e) => { if (e.key.startsWith('Arrow')) keys(e, at.block.id, true); });
    const button = (name, face, fn, off) => h('button', { type: 'button', 'aria-label': name, title: name, disabled: off, onmousedown: (e) => e.preventDefault(), onclick: fn }, face);
    ui.bar.replaceChildren(...[
      at && h('div', { class: 'group' }, grip,
        button(T('%s nach oben', label), '↑', () => step(at.block.id, -1), at.index === 0),
        button(T('%s nach unten', label), '↓', () => step(at.block.id, 1), at.index === at.list.length - 1),
        at.parent && button(T('Spalten auswählen'), T('Spalten'), () => focusBlock(at.parent.id))),
      editing?.rich && h('div', { class: 'group', role: 'group', 'aria-label': T('Formatierung') }, editing.rich.buttons),
    ].filter(Boolean));
    place();
  }

  /** Setzt die Leiste an die Oberkante des Bausteins, beim Scrollen bleibt sie im Bild. */
  function place() {
    if (!ui || ui.bar.hidden) return;
    const el = (E.openId && E.find(E.openId)) || editing?.el;
    if (!el) { ui.bar.style.visibility = 'hidden'; return; }
    const r = el.getBoundingClientRect();
    ui.bar.style.left = '0px'; // sonst bricht die Leiste am alten Platz um und misst sich falsch
    const [w, height] = [ui.bar.offsetWidth, ui.bar.offsetHeight];
    const view = page.documentElement;
    ui.bar.style.visibility = r.bottom < 0 || r.top > view.clientHeight ? 'hidden' : 'visible';
    const title = el.previousElementSibling?.classList.contains('page-head'); // über der Seite stünde die Leiste sonst auf dem Titel
    ui.bar.style.left = `${Math.max(4, Math.min(title ? r.right - w : r.left, view.clientWidth - w - 4))}px`;
    ui.bar.style.top = `${Math.max(4, r.top - height - 6)}px`;
  }

  // ---- Ziehen -----------------------------------------------------------------------------
  /** Einfügestelle unter einem Punkt der Seite. */
  function aim(x, y, type) {
    const main = page.getElementById('main');
    const blocks = (box) => [...box.children].filter((c) => c.dataset.block);
    const inside = (r) => x >= r.left && x <= r.right && y >= r.top && y <= r.bottom;
    let box = main, parent = null, col = null;
    if (!E.topOnly.has(type)) {
      const section = blocks(main).find((s) => {
        const r = s.getBoundingClientRect();
        return s.dataset.type === 'columns' && inside({ left: r.left, right: r.right, top: r.top + 6, bottom: r.bottom - 6 });
      });
      if (section) {
        const far = (c) => { const r = c.getBoundingClientRect(); return Math.hypot(Math.max(r.left - x, 0, x - r.right), Math.max(r.top - y, 0, y - r.bottom)); };
        box = [...section.children].sort((a, b) => far(a) - far(b))[0];
        [parent, col] = [section.dataset.block, Number(box.dataset.col)];
      }
    }
    const list = blocks(box);
    const index = list.filter((b) => { const r = b.getBoundingClientRect(); return (r.top + r.bottom) / 2 < y; }).length;
    const [above, below] = [list[index - 1]?.getBoundingClientRect(), list[index]?.getBoundingClientRect()];
    const r = box.getBoundingClientRect();
    const top = above && below ? (above.bottom + below.top) / 2 : above ? above.bottom + 8 : below ? below.top - 8 : box === main ? r.bottom - 8 : r.top + 4;
    const wide = box === main ? below || above || r : r;
    return { to: { parent, col, index }, line: { top, left: wide.left, width: wide.width } };
  }

  /**
   * Ein Griff oder eine Baustein-Art folgt Maus, Finger oder Stift. inPage: Der Griff liegt in der Vorschau,
   * seine Koordinaten zählen also ab deren linker oberer Ecke.
   */
  function drag(e, handle, what, inPage) {
    if (e.button !== 0 || frame.offsetParent === null) return;
    const first = [e.clientX, e.clientY];
    let on = false, x = 0, y = 0, target = null, tick = 0, chip = null;
    const show = () => {
      target = x >= 0 && y >= -40 && x <= frame.clientWidth && y <= frame.clientHeight + 40 ? aim(x, y, what.type) : null;
      ui.line.hidden = !target;
      if (target) Object.assign(ui.line.style, { top: `${target.line.top}px`, left: `${target.line.left}px`, width: `${target.line.width}px` });
    };
    const roll = () => {
      const edge = Math.min(70, frame.clientHeight / 5);
      const by = y < edge ? y - edge : y > frame.clientHeight - edge ? y - frame.clientHeight + edge : 0;
      if (by && target) { page.defaultView.scrollBy({ top: Math.max(-22, Math.min(22, by / 3)), behavior: 'instant' }); show(); }
      tick = requestAnimationFrame(roll);
    };
    const move = (ev) => {
      if (!on) {
        if (Math.hypot(ev.clientX - first[0], ev.clientY - first[1]) < 6) return;
        on = dragging = true;
        leave();
        chip = h('div', { class: 'drag-chip' }, what.label);
        document.body.append(chip);
        page.documentElement.classList.add('is-dragging');
        if (what.id) E.find(what.id)?.classList.add('is-moving');
        tick = requestAnimationFrame(roll);
      }
      const r = frame.getBoundingClientRect();
      [x, y] = inPage ? [ev.clientX, ev.clientY] : [ev.clientX - r.left, ev.clientY - r.top];
      chip.style.transform = `translate(${x + r.left + 14}px, ${y + r.top + 14}px)`;
      show();
    };
    const stop = (done) => {
      cancelAnimationFrame(tick);
      ['pointermove', 'pointerup', 'pointercancel', 'lostpointercapture'].forEach((n) => handle.removeEventListener(n, listen));
      [document, page].forEach((d) => d.removeEventListener('keydown', escape, true));
      chip?.remove();
      ui.line.hidden = true;
      page.documentElement.classList.remove('is-dragging');
      page.querySelectorAll('.is-moving').forEach((m) => m.classList.remove('is-moving'));
      dragging = false;
      tools();
      if (on) { what.moved = true; setTimeout(() => { what.moved = false; }, 0); }
      if (!on || !done || !target) return;
      if (what.id) { E.moveTo(what.id, target.to); focusBlock(what.id); } else insert(what.type, target.to);
    };
    const listen = (ev) => { if (ev.type === 'pointermove') move(ev); else stop(ev.type === 'pointerup'); };
    const escape = (ev) => { if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); stop(false); } };
    handle.setPointerCapture(e.pointerId);
    ['pointermove', 'pointerup', 'pointercancel', 'lostpointercapture'].forEach((n) => handle.addEventListener(n, listen));
    [document, page].forEach((d) => d.addEventListener('keydown', escape, true));
  }

  // ---- Seitenleiste -----------------------------------------------------------------------
  function palette() {
    const group = (title, list) => (list.length ? [h('h2', {}, title), h('div', { class: 'palette' }, list.map(([type, s]) => {
      const what = { type, label: s.label };
      const b = h('button', { type: 'button', title: s.help || false, onclick: () => { if (!what.moved) insert(type, spot(type)); } }, s.label);
      b.addEventListener('pointerdown', (e) => drag(e, b, what, false));
      return b;
    }))] : []);
    const all = E.kinds(false);
    return [...group(T('Bausteine'), all.filter(([, s]) => !s.own)), h('p', { class: 'help' }, T('Zieh einen Baustein auf die Seite oder klick ihn an.')), ...group(T('Eigene Bausteine'), all.filter(([, s]) => s.own))];
  }

  /** Verschieben ohne Ziehen: Ziel aus einer Liste wählen. */
  function destination({ block, parent, col }) {
    const boxes = doc.blocks.filter((b) => b.type === 'columns');
    if (E.topOnly.has(block.type) || !boxes.length) return null;
    const options = [h('option', { value: '', selected: !parent }, T('Seite')), ...boxes.flatMap((b, i) => b.columns.map((c, n) => h('option', { value: `${b.id}:${n}`, selected: parent === b && col === n }, T('Spalten %s, Spalte %s', i + 1, n + 1))))];
    return h('label', {}, T('Verschieben nach'), h('select', { onchange: (e) => {
      const [box, n] = e.target.value.split(':');
      if (box) E.moveTo(block.id, { parent: box, col: Number(n), index: E.locate(box).block.columns[n].length });
      else E.moveTo(block.id, { col: null, index: doc.blocks.indexOf(parent) + 1 });
      E.find(block.id)?.scrollIntoView({ block: 'nearest' });
    } }, options));
  }

  const box = h('div', { class: 'side' });
  function side() {
    const at = E.openId && E.locate(E.openId);
    if (!at) { box.replaceChildren(...palette(), h('h2', {}, T('Angaben zur Seite')), E.about); tools(); return; }
    const { block } = at;
    const s = schema[block.type];
    const fields = Object.entries(s.fields).filter(([, f]) => !f.inline);
    box.replaceChildren(...[
      h('button', { type: 'button', class: 'quiet side-back', onclick: () => { select(null); box.querySelector('.palette button')?.focus(); } }, h('span', { 'aria-hidden': 'true' }, '← '), T('Alle Bausteine')),
      h('h2', {}, s.label),
      E.retired(s),
      ...fields.map(([k, f]) => E.field(f, block, k)),
      fields.length ? null : h('p', { class: 'help' }, block.type === 'divider' ? T('Hier gibt es nichts einzustellen.') : T('Den Inhalt schreibst du direkt auf der Seite.')),
      destination(at),
      h('div', { class: 'card-foot' }, h('button', { type: 'button', class: 'quiet', onclick: () => double(block.id) }, T('Verdoppeln')), h('button', { type: 'button', class: 'danger', onclick: () => drop(block.id) }, T('Löschen'))),
    ].filter(Boolean));
    tools();
  }

  // ---- Tasten und Zeiger auf der Seite ----------------------------------------------------
  function keys(e, id, onGrip = false) {
    const by = { ArrowUp: -1, ArrowDown: 1 }[e.key];
    if (by && (e.altKey || onGrip)) { e.preventDefault(); step(id, by); return; }
    if (onGrip || e.ctrlKey || e.metaKey || e.altKey) return;
    if (e.key === 'Enter') {
      e.preventDefault();
      const el = [...E.find(id).querySelectorAll('[data-edit]')].find((x) => x.closest('[data-block]').dataset.block === id);
      if (!el) { E.showPane('blocks'); box.querySelector('input,select,textarea,.rich,.image-field button')?.focus(); return; }
      caret(el);
    } else if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); drop(id); } else if (e.key === 'Escape') { select(null); page.activeElement.blur(); }
  }

  // Wer in die Seitenleiste wechselt, schreibt nicht mehr auf der Seite. Dialoge gehören noch zum Schreiben.
  ['pointerdown', 'focusin'].forEach((n) => document.addEventListener(n, (e) => { if (editing && e.target !== frame && !e.target.closest?.('dialog')) end(); }, true));

  /** Tab führt durch die Texte eines Bausteins. */
  function next(e) {
    const { el, id } = editing;
    const all = [...(id ? E.find(id) : el.parentElement).querySelectorAll('[data-edit]')].filter((x) => idOf(x) === id && x.offsetParent);
    const to = all[all.indexOf(el) + (e.shiftKey ? -1 : 1)];
    if (!to && !(e.shiftKey && id)) return;
    e.preventDefault();
    if (to) caret(to); else { el.blur(); end(); focusBlock(id); }
  }
  /** Schreibmarke in ein Textfeld, ohne Angabe ans Ende. */
  function caret(el, at = Infinity) {
    el.closest('[data-edit]').focus();
    if (el.textContent === '') { page.getSelection().collapse(el, 0); return; }
    const walk = page.createTreeWalker(el, 4);
    let last = null, left = at;
    for (let n = walk.nextNode(); n; n = walk.nextNode()) {
      if (left <= n.length) { page.getSelection().collapse(n, left); return; }
      left -= n.length;
      last = n;
    }
    if (last) page.getSelection().collapse(last, last.length);
  }

  function wire(doc_) {
    page = doc_;
    build();
    const on = (name, fn, capture = false) => page.addEventListener(name, (e) => { if (E.mode === 'page') fn(e); }, capture);
    const blockOf = (x) => x.closest?.('[data-block]')?.dataset.block ?? null;
    on('pointerdown', (e) => { if (e.target !== ui.host) { pressing = true; pending = undefined; } }, true);
    ['pointerup', 'pointercancel'].forEach((n) => on(n, () => { pressing = false; if (pending !== undefined) { const id = pending; pending = undefined; select(id); } }, true));
    on('click', (e) => {
      if (e.target === ui.host) return;
      if (e.target.closest('a,button,summary,[data-block]')) e.preventDefault();
      const pick = e.target.closest('[data-pick]');
      select(blockOf(e.target));
      if (pick) pickImage(blockOf(pick), pick.dataset.pick);
    }, true);
    on('focusin', (e) => {
      if (e.target === ui.host) return;
      const el = e.target.closest('[data-edit]');
      if (el) begin(el);
      select(blockOf(e.target));
    });
    on('focusout', (e) => {
      if (!editing || e.relatedTarget === ui.host || editing.el.contains(e.relatedTarget)) return;
      const { el } = editing;
      setTimeout(() => { if (editing?.el === el && page.activeElement !== el && page.activeElement !== ui.host && !document.querySelector('dialog[open]')) end(); }, 0);
    });
    on('beforeinput', guard);
    on('input', typed);
    on('paste', paste, true);
    on('drop', (e) => e.preventDefault(), true);
    on('dragstart', (e) => e.preventDefault(), true);
    on('keyup', (e) => { if (e.key === ' ' && e.target.closest('summary')) e.preventDefault(); });
    on('keydown', (e) => {
      if (editing && editing.el.contains(e.target)) {
        const { el, id, rich } = editing;
        if (e.key === 'Escape' || (e.key === 'Enter' && el.dataset.kind === 'text' && !e.isComposing)) {
          e.preventDefault();
          el.blur();
          end();
          if (id) focusBlock(id);
        } else if (rich && (e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); rich.askLink(); } else if (e.altKey && e.key === 'F10') { e.preventDefault(); ui.bar.querySelector('button:not(:disabled)')?.focus(); } else if (e.key === 'Tab' && !e.defaultPrevented) next(e);
        return;
      }
      if (e.target.dataset?.block) keys(e, e.target.dataset.block);
    });
    page.addEventListener('scroll', place, { passive: true, capture: true });
    page.defaultView.addEventListener('resize', place);
    new page.defaultView.ResizeObserver(place).observe(page.getElementById('main'));
    if (E.mode === 'page') { page.documentElement.classList.add('is-editing'); [...page.getElementById('main').children].forEach(decorate); E.mark(false); shown(); tools(); }
  }

  function leave() {
    if (!editing) return null;
    const { el, id } = editing;
    const sel = page.getSelection();
    const range = page.createRange();
    const at = el.contains(sel.focusNode) ? sel.focusNode : el;
    const line = (at.nodeType === 1 ? at : at.parentElement).closest('p,li,td,th,h2,h3,h4,[data-edit]');
    range.selectNodeContents(line);
    if (at !== el) range.setEnd(sel.focusNode, sel.focusOffset);
    const back = { id, path: el.dataset.edit, line: [], text: line.textContent, at: range.toString().length };
    for (let n = line; n !== el; n = n.parentElement) back.line.unshift([...n.parentElement.children].indexOf(n)); // welcher Absatz, Punkt oder welche Zelle
    el.blur();
    end();
    return back;
  }
  /** Weiterschreiben nach „Rückgängig“: Die Schreibmarke steht dort, wo sich der Text geändert hat. */
  function resume({ id, path, line, text, at }) {
    const whole = (id ? E.find(id) : page.getElementById('main'))?.querySelector(`[data-edit="${path}"]`);
    if (!whole) return;
    const find = (way) => way.reduce((n, i) => n?.children[i], whole);
    const el = find(line);
    if (!el) { caret(find([...line.slice(0, -1), line.at(-1) - 1]) || whole); return; } // den Absatz gibt es nicht mehr: ans Ende des vorigen
    const now = el.textContent;
    if (now === text) { caret(el, at); return; }
    const short = Math.min(now.length, text.length);
    let front = 0, back = 0;
    while (front < short && now[front] === text[front]) front++;
    while (back < short - front && now.at(-1 - back) === text.at(-1 - back)) back++;
    caret(el, el.lines ? Math.min(now.length - back, plain(el).length) : now.length - back);
  }

  return {
    wire, decorate, place, leave, side, mirror, resume,
    active: () => editing?.el ?? null,
    busy: (el) => !!editing && el.contains(editing.el),
    enter() {
      panel.replaceChildren(box);
      if (page) { page.documentElement.classList.add('is-editing'); [...page.getElementById('main').children].forEach(decorate); }
    },
    exit() {
      if (!page) return;
      page.documentElement.classList.remove('is-editing');
      undecorate(page.getElementById('main'));
      ui.bar.hidden = true;
      drawnFor = null;
    },
    /** Neuer Stand vom Server ist gezeichnet. */
    drawn() {
      if (E.mode !== 'page') return;
      shown();
      if (wanted && E.find(wanted)) { const id = wanted; wanted = null; if (E.openId === id) focusBlock(id); }
      tools();
      place();
    },
    /** Bringt die Seite sofort in die Reihenfolge des Inhalts, ohne auf den Server zu warten. */
    arrange() {
      const main = page?.getElementById('main');
      if (!main) return;
      page.querySelectorAll('[data-block]').forEach((x) => { if (!E.locate(x.dataset.block)) x.remove(); });
      const line = (parent, blocks, last) => blocks.forEach((b) => {
        const el = E.find(b.id);
        if (!el) return;
        parent.querySelector(':scope > .empty-hint')?.remove();
        if (el.previousElementSibling !== last || el.parentElement !== parent) { if (last) last.after(el); else parent.prepend(el); }
        last = el;
        if (b.type === 'columns') b.columns.forEach((c, n) => { if (el.children[n]) line(el.children[n], c, null); });
      });
      line(main, doc.blocks, main.querySelector(':scope > .page-head'));
    },
  };
})());
