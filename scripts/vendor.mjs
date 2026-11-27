// Copia las librerías y las fuentes a public/ para servirlas desde el propio dominio (sin CDN ni Google Fonts)
// y une el lector de Excel con el editor del menú en public/menu-editor.js. Se ejecuta con `npm run build`.
import { copyFileSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';

mkdirSync('public/vendor', { recursive: true });
mkdirSync('public/fonts', { recursive: true });
const files = [
  ['node_modules/qrcode-generator/qrcode.js', 'public/vendor/qrcode.js'],
  ['node_modules/jspdf/dist/jspdf.umd.min.js', 'public/vendor/jspdf.js'],
  ['node_modules/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2', 'public/fonts/inter-latin.woff2'],
  ['node_modules/@fontsource-variable/inter/files/inter-latin-ext-wght-normal.woff2', 'public/fonts/inter-latin-ext.woff2'],
  ['node_modules/@fontsource-variable/fraunces/files/fraunces-latin-wght-normal.woff2', 'public/fonts/fraunces-latin.woff2'],
  ['node_modules/@fontsource-variable/fraunces/files/fraunces-latin-ext-wght-normal.woff2', 'public/fonts/fraunces-latin-ext.woff2'],
];
for (const [from, to] of files) copyFileSync(from, to);
writeFileSync('public/menu-editor.js', ['resources/qr/menu-excel.js', 'resources/qr/menu-editor.js'].map(f => readFileSync(f, 'utf8')).join('\n'));
console.log(`vendor: ${files.length + 1} archivos listos en public/`);
