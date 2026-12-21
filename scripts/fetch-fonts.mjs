// Self-host Hind Siliguri (Bengali + Latin, 400/500/600/700) into
// public/fonts at build time so no binary font files live in git and
// the font loads even where Google Fonts CDN is slow/blocked.
import fs from 'fs';
const css = await (await fetch('https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap', {
  headers: { 'User-Agent': 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/120 Safari/537.36' },
})).text();
fs.mkdirSync('public/fonts', { recursive: true });
for (const [, subset, body] of css.matchAll(/\/\*\s*(\S+)\s*\*\/\s*@font-face\s*{([^}]*)}/g)) {
  if (!['bengali', 'latin'].includes(subset)) continue;
  const weight = body.match(/font-weight:\s*(\d+)/)[1];
  const url = body.match(/url\((https:[^)]+\.woff2)\)/)[1];
  const buf = Buffer.from(await (await fetch(url)).arrayBuffer());
  fs.writeFileSync(`public/fonts/hind-siliguri-${subset}-${weight}.woff2`, buf);
  console.log(subset, weight, buf.length);
}
