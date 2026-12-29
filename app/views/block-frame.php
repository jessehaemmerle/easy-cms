<?php
/**
 * Baustein mit eigenem Skript. Das Dokument läuft ohne Herkunft und ohne Netz, siehe Renderer::frame().
 * Der Code kommt als JSON an, damit „</script>“ darin nichts beendet.
 */
use EasyCms\{Theme, Ui};
?>
<!DOCTYPE html>
<html lang="<?= e($lang) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<style><?= $fonts ?>
<?= Theme::css($look['vars'] + $look['sizes']) ?>:root{color-scheme:<?= $look['scheme'] ?>}
*,*::before,*::after{box-sizing:border-box}
html{-webkit-text-size-adjust:100%}
body{margin:0;color:var(--text);font:var(--size)/1.62 var(--body);overflow-wrap:break-word;overflow:hidden}
.root{display:flow-root;padding:4px}.root>:first-child{margin-top:0}
h2,h3,h4{font-family:var(--head);line-height:1.15;margin:0;text-wrap:balance}h2{font-size:var(--h2)}h3{font-size:1.25rem}h4{font-size:1em}
p{margin:0}.root>*+*{margin-top:1rem}a{color:var(--link);text-underline-offset:.18em}img,canvas,svg{max-width:100%}img{height:auto;display:block}
button{font:inherit;font-weight:650;line-height:1.3;background:var(--accent);color:var(--on-accent);border:2px solid var(--accent);border-radius:var(--button);padding:.6rem 1.2rem;cursor:pointer}
button:hover{background:var(--text);border-color:var(--text);color:var(--bg)}button:disabled{opacity:.6;cursor:default}
input:not([type=range],[type=checkbox],[type=radio],[type=color]),select,textarea{font:inherit;color:var(--text);background:var(--bg);border:1.5px solid var(--muted);border-radius:min(var(--radius),.7rem);padding:.55rem .7rem;max-width:100%}
input{accent-color:var(--accent)}:focus-visible{outline:3px solid var(--link);outline-offset:1px}
@media(prefers-reduced-motion:reduce){*,*::before,*::after{animation-duration:.01ms!important;transition-duration:.01ms!important}}
<?= $css ?></style>
</head>
<body>
<div class="root <?= e($class) ?>"><?= $html ?></div>
<?= Ui::data('block-data', $data) ?>
<script>
(() => {
  const root = document.querySelector('.root');
  const { code, data, lang } = JSON.parse(document.getElementById('block-data').textContent);
  const tell = (easycms) => parent.postMessage({ easycms }, '*');
  // Verschachtelte Rahmen hätten WebRTC wieder. Die Richtlinie verlangt für jedes erzeugte HTML diese Prüfung.
  if (window.trustedTypes) {
    trustedTypes.createPolicy('default', {
      createHTML: (html, type, sink) => (/srcdoc/i.test(sink) ? '' : html).replace(/<(?=\/?(iframe|frame|object|embed|portal|fencedframe))/gi, '&lt;').replace(/srcdoc/gi, 'data-off'),
      createScript: (text, type, sink) => (/location/i.test(sink) ? null : text),
    });
  }
  for (const k of ['RTCPeerConnection', 'webkitRTCPeerConnection', 'RTCDataChannel']) { try { delete window[k]; Object.defineProperty(window, k, { value: undefined }); } catch { /* gibt es hier nicht */ } }
  new ResizeObserver(() => tell({ height: root.getBoundingClientRect().height })).observe(root);
  document.addEventListener('click', (e) => {
    const a = e.target.closest && e.target.closest('a[href]');
    if (!a) return;
    e.preventDefault();
    tell({ open: a.getAttribute('href') });
  });
  document.addEventListener('submit', (e) => e.preventDefault());
  window.block = Object.freeze({ root, data, lang });
  const s = document.createElement('script');
  s.textContent = `(() => {\n${code}\n})();`;
  document.body.append(s);
})();
</script>
</body>
</html>
