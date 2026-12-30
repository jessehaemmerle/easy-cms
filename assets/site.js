// Menü auf kleinen Bildschirmen und Videos erst nach einem Klick. Ohne Skript bleibt alles benutzbar.
document.documentElement.classList.add('js');
const button = document.querySelector('.menu-button');
const menu = document.getElementById('menu');
if (button && menu) {
  const open = (on) => { button.setAttribute('aria-expanded', on); menu.classList.toggle('is-open', on); };
  button.addEventListener('click', () => open(button.getAttribute('aria-expanded') !== 'true'));
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && button.getAttribute('aria-expanded') === 'true') { open(false); button.focus(); }
  });
}
document.addEventListener('click', (e) => {
  const play = e.target.closest('.video .button');
  if (!play || document.documentElement.classList.contains('is-preview')) return;
  e.preventDefault();
  const box = play.closest('.video');
  const frame = document.createElement('iframe');
  Object.assign(frame, { src: box.dataset.src, title: box.dataset.title, allow: 'autoplay; fullscreen; picture-in-picture', allowFullscreen: true });
  frame.referrerPolicy = 'strict-origin-when-cross-origin';
  box.replaceChildren(frame);
  frame.focus();
});

// Karussell: Knöpfe und Pfeiltasten blättern, die Zahl zeigt, wo man ist. Ohne Skript bleibt die Reihe wischbar.
const places = (box) => {
  const list = [...box.querySelectorAll('.slide')];
  const left = box.getBoundingClientRect().left;
  const at = list.reduce((a, x, i) => (Math.abs(x.getBoundingClientRect().left - left) < Math.abs(list[a].getBoundingClientRect().left - left) ? i : a), 0);
  return { list, at, end: box.scrollLeft + box.clientWidth >= box.scrollWidth - 4 };
};
const turn = (box, by) => {
  const { list, at, end } = places(box);
  if (!list.length) return;
  const to = by > 0 && end ? 0 : by < 0 && box.scrollLeft < 4 ? list.length - 1 : Math.min(Math.max(at + by, 0), list.length - 1);
  box.scrollBy({ left: list[to].getBoundingClientRect().left - box.getBoundingClientRect().left });
};
document.addEventListener('click', (e) => {
  const b = e.target.closest('[data-slide]');
  if (b) turn(b.closest('.carousel').querySelector('.slides'), Number(b.dataset.slide));
});
document.addEventListener('keydown', (e) => {
  const by = { ArrowLeft: -1, ArrowRight: 1 }[e.key];
  if (by && e.target.classList?.contains('slides') && !e.altKey && !e.ctrlKey && !e.metaKey) { e.preventDefault(); turn(e.target, by); }
});
document.addEventListener('scroll', (e) => {
  const count = e.target.classList?.contains('slides') && e.target.parentElement.querySelector('.slide-at');
  if (!count) return;
  const { list, at, end } = places(e.target);
  count.textContent = `${end ? list.length : at + 1} / ${list.length}`;
}, true);

// Bausteine mit eigenem Skript laufen in abgeschlossenen Rahmen. Sie dürfen nur zwei Dinge: ihre Höhe melden
// und nach einem Klick ein Ziel öffnen, das im Baustein als Link steht.
addEventListener('message', (e) => {
  const msg = e.data && e.data.easycms;
  const frame = msg && [...document.querySelectorAll('.own-frame')].find((f) => f.contentWindow === e.source);
  if (!frame) return;
  if (typeof msg.height === 'number' && msg.height >= 0) frame.style.height = `${Math.min(Math.ceil(msg.height), 6000)}px`;
  if (typeof msg.open === 'string' && !document.documentElement.classList.contains('is-preview')
    && JSON.parse(frame.dataset.links || '[]').includes(msg.open) && document.activeElement === frame && (!navigator.userActivation || navigator.userActivation.isActive)) location.assign(msg.open);
});
