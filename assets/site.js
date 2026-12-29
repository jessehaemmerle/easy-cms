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
