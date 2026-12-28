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
