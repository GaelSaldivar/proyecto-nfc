// Excel del menú digital: crea la plantilla (.xlsx) y lee lo que sube el usuario (.xlsx o .csv).
// Sin librerías externas: un .xlsx es un ZIP con archivos XML.
//   MenuExcel.write(menu)        -> Blob (.xlsx) con los platillos actuales (o un ejemplo si no hay)
//   MenuExcel.read(file)         -> Promise<{ sections, warnings, count }>
(function () {
  'use strict';
  var MARKS = new RegExp('[' + String.fromCharCode(0x300) + '-' + String.fromCharCode(0x36f) + ']', 'g');
  function norm(s) { return String(s == null ? '' : s).normalize('NFD').replace(MARKS, '').toLowerCase().trim(); }
  var TAGS = { recomendado: 'Recomendado', nuevo: 'Nuevo', picante: 'Picante', vegetariano: 'Vegetariano', vegano: 'Vegano', singluten: 'Sin gluten', oferta: 'Oferta', masvendido: 'Más vendido', ultimas: 'Últimas piezas', pedido: 'Sobre pedido' };
  var TAGS_CAT = { recomendado: 'Destacado', nuevo: 'Nuevo', oferta: 'Oferta', masvendido: 'Más vendido', ultimas: 'Últimas piezas', pedido: 'Sobre pedido' };
  var TAG_ALIAS = { recomendado: 'recomendado', recomendada: 'recomendado', recomendacion: 'recomendado', destacado: 'recomendado', destacada: 'recomendado', nuevo: 'nuevo', nueva: 'nuevo', picante: 'picante', picoso: 'picante', picosa: 'picante',
    vegetariano: 'vegetariano', vegetariana: 'vegetariano', vegano: 'vegano', vegana: 'vegano', singluten: 'singluten', glutenfree: 'singluten', libredegluten: 'singluten',
    oferta: 'oferta', promocion: 'oferta', masvendido: 'masvendido', ultimaspiezas: 'ultimas', ultimas: 'ultimas', sobrepedido: 'pedido', pedido: 'pedido', bajopedido: 'pedido' };
  // Palabras según el tipo: menú de comida o catálogo
  var WX = {
    menu: { group: 'Turno', item: 'Platillo', items: 'platillos', sheet: 'Menú', title: 'Cómo llenar el menú', secEx: 'Tacos, Bebidas, Postres…', groupEx: 'Desayuno, Comida o Cena', varEx: 'Chico: 25; Grande: 35', tags: 'Recomendado, Nuevo, Picante, Vegetariano, Vegano, Sin gluten', soldOut: 'Agotado' },
    catalogo: { group: 'Categoría', item: 'Producto', items: 'productos', sheet: 'Catálogo', title: 'Cómo llenar el catálogo', secEx: 'Blusas, Pantalones, Accesorios…', groupEx: 'Mujer, Hombre o Niños', varEx: 'CH: 250; M: 260; G: 270', tags: 'Destacado, Nuevo, Oferta, Más vendido, Últimas piezas, Sobre pedido', soldOut: 'No disponible' } };
  var LIM = { sections: 40, items: 150, total: 500, variants: 6, section: 60, sdesc: 200, name: 80, desc: 400, label: 30 };
  var COLS = function (w) { return [w.group, 'Sección', w.item, 'Descripción', 'Precio', 'Variantes', 'Etiquetas', 'Disponible']; };

  // ---------- ZIP ----------
  var CRC = (function () { var t = new Uint32Array(256); for (var n = 0; n < 256; n++) { var c = n; for (var k = 0; k < 8; k++) c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1; t[n] = c >>> 0; } return t; })();
  function crc32(b) { var c = 0xFFFFFFFF; for (var i = 0; i < b.length; i++) c = CRC[(c ^ b[i]) & 255] ^ (c >>> 8); return (c ^ 0xFFFFFFFF) >>> 0; }
  function zip(files) {
    var enc = new TextEncoder(), parts = [], central = [], off = 0;
    files.forEach(function (f) {
      var name = enc.encode(f.name), d = enc.encode(f.text), crc = crc32(d);
      var h = new DataView(new ArrayBuffer(30));
      h.setUint32(0, 0x04034b50, true); h.setUint16(4, 20, true); h.setUint16(6, 0x0800, true); h.setUint16(8, 0, true);
      h.setUint16(10, 0, true); h.setUint16(12, 0x21, true); h.setUint32(14, crc, true); h.setUint32(18, d.length, true);
      h.setUint32(22, d.length, true); h.setUint16(26, name.length, true); h.setUint16(28, 0, true);
      parts.push(new Uint8Array(h.buffer), name, d);
      var c = new DataView(new ArrayBuffer(46));
      c.setUint32(0, 0x02014b50, true); c.setUint16(4, 20, true); c.setUint16(6, 20, true); c.setUint16(8, 0x0800, true);
      c.setUint16(10, 0, true); c.setUint16(12, 0, true); c.setUint16(14, 0x21, true); c.setUint32(16, crc, true);
      c.setUint32(20, d.length, true); c.setUint32(24, d.length, true); c.setUint16(28, name.length, true);
      c.setUint32(42, off, true);
      central.push(new Uint8Array(c.buffer), name);
      off += 30 + name.length + d.length;
    });
    var size = central.reduce(function (n, p) { return n + p.length; }, 0);
    var e = new DataView(new ArrayBuffer(22));
    e.setUint32(0, 0x06054b50, true); e.setUint16(8, files.length, true); e.setUint16(10, files.length, true);
    e.setUint32(12, size, true); e.setUint32(16, off, true);
    return new Blob(parts.concat(central, [new Uint8Array(e.buffer)]), { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
  }
  var BAD_FILE = 'No se pudo leer el archivo. Guárdalo como «Libro de Excel (.xlsx)» o como CSV e inténtalo de nuevo.';
  function unzip(buf) {
    var u = new Uint8Array(buf), v = new DataView(buf), dec = new TextDecoder(), i = u.length - 22, entries = {};
    for (; i >= 0 && i >= u.length - 65557; i--) if (v.getUint32(i, true) === 0x06054b50) break;
    if (i < 0 || v.getUint32(i, true) !== 0x06054b50) throw new Error(BAD_FILE);
    var n = v.getUint16(i + 10, true), p = v.getUint32(i + 16, true);
    for (var k = 0; k < n; k++) {
      if (v.getUint32(p, true) !== 0x02014b50) throw new Error(BAD_FILE);
      var nlen = v.getUint16(p + 28, true);
      entries[dec.decode(u.subarray(p + 46, p + 46 + nlen))] = { method: v.getUint16(p + 10, true), size: v.getUint32(p + 20, true), at: v.getUint32(p + 42, true) };
      p += 46 + nlen + v.getUint16(p + 30, true) + v.getUint16(p + 32, true);
    }
    return async function text(name) {
      var e = entries[name]; if (!e) return null;
      var start = e.at + 30 + v.getUint16(e.at + 26, true) + v.getUint16(e.at + 28, true), data = u.subarray(start, start + e.size);
      if (e.method === 0) return dec.decode(data);
      if (e.method !== 8) throw new Error(BAD_FILE);
      if (typeof DecompressionStream === 'undefined') throw new Error('Tu navegador no puede leer archivos de Excel. Actualízalo o usa Chrome.');
      var s = new Blob([data]).stream().pipeThrough(new DecompressionStream('deflate-raw'));
      return dec.decode(await new Response(s).arrayBuffer());
    };
  }

  // ---------- escribir la plantilla ----------
  function x(s) { return String(s).replace(/[\x00-\x08\x0b\x0c\x0e-\x1f]/g, '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
  function colName(i) { return String.fromCharCode(65 + i); }
  function sheetXml(rows, widths, opts) {
    opts = opts || {};
    var body = rows.map(function (r, ri) {
      return '<row r="' + (ri + 1) + '">' + r.map(function (v, ci) {
        if (v === null || v === undefined || v === '') return '';
        var ref = colName(ci) + (ri + 1), st = ri === 0 && opts.header ? ' s="1"' : opts.wrap ? ' s="2"' : '';
        if (typeof v === 'number') return '<c r="' + ref + '"' + st + '><v>' + v + '</v></c>';
        return '<c r="' + ref + '" t="inlineStr"' + st + '><is><t xml:space="preserve">' + x(v) + '</t></is></c>';
      }).join('') + '</row>';
    }).join('');
    var dv = opts.validation ? '<dataValidations count="1"><dataValidation type="list" allowBlank="1" showErrorMessage="1" sqref="' + opts.validation + '"><formula1>"Sí,No"</formula1></dataValidation></dataValidations>' : '';
    return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">' +
      (opts.header ? '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>' : '<sheetViews><sheetView workbookViewId="0"/></sheetViews>') +
      '<cols>' + widths.map(function (w, i) { return '<col min="' + (i + 1) + '" max="' + (i + 1) + '" width="' + w + '" customWidth="1"/>'; }).join('') + '</cols>' +
      '<sheetData>' + body + '</sheetData>' + dv + '</worksheet>';
  }
  var EXAMPLES = {
    menu: [
      ['Desayuno', 'Chilaquiles', '', 'Con frijoles y café de olla', '', '', '', ''],
      ['Desayuno', 'Chilaquiles', 'Chilaquiles verdes', 'Con crema, queso y cebolla', 95, '', 'Recomendado, Picante', 'Sí'],
      ['Desayuno', 'Huevos', 'Huevos al gusto', 'Revueltos, estrellados o a la mexicana', '', 'Dos huevos: 75; Tres huevos: 90', 'Nuevo', 'Sí'],
      ['Comida', 'Hamburguesas', 'Hamburguesa clásica', 'Con papas a la francesa', 120, '', '', 'Sí'],
      ['Cena', 'Pizzas', 'Pizza de pepperoni', '', '', 'Mediana: 180; Grande: 230', 'Recomendado', 'Sí'],
      ['', 'Bebidas', 'Agua de horchata', '', '', 'Chica: 25; Grande: 35', 'Vegano', 'Sí'],
    ],
    catalogo: [
      ['Mujer', 'Blusas', '', 'Algodón y lino', '', '', '', ''],
      ['Mujer', 'Blusas', 'Blusa de lino', 'Colores: blanco, negro y arena', '', 'CH: 350; M: 350; G: 380', 'Nuevo', 'Sí'],
      ['Mujer', 'Bolsas', 'Bolsa de piel', 'Hecha a mano', 890, '', 'Destacado', 'Sí'],
      ['Hombre', 'Camisas', 'Camisa de mezclilla', '', 450, '', 'Oferta', 'Sí'],
      ['Niños', 'Playeras', 'Playera estampada', 'Tallas 4 a 12', 180, '', 'Últimas piezas', 'No'],
      ['', 'Accesorios', 'Tarjeta de regalo', 'El monto que tú elijas', '', '', 'Sobre pedido', 'Sí'],
    ],
  };
  function write(menu) {
    var mode = menu && menu.mode === 'catalogo' ? 'catalogo' : 'menu', w = WX[mode], TL = mode === 'catalogo' ? TAGS_CAT : TAGS;
    var gname = {}; (menu && menu.groups || []).forEach(function (g) { gname[g.id] = g.name; });
    var rows = [COLS(w)];
    (menu && menu.sections || []).forEach(function (s) {
      var g = gname[s.group] || '';
      if (s.description) rows.push([g, s.name, '', s.description, '', '', '', '']);
      s.items.forEach(function (it) {
        var p = it.price === '' || it.price == null ? '' : Number(String(it.price).replace(',', '.'));
        rows.push([g, s.name, it.name, it.description || '', isFinite(p) ? p : String(it.price),
          (it.variants || []).map(function (v) { return v.label + ': ' + v.price; }).join('; '),
          (it.tags || []).map(function (t) { return TL[t] || TAGS[t] || t; }).join(', '), it.available === false ? 'No' : 'Sí']);
      });
    });
    if (rows.length === 1) rows = rows.concat(EXAMPLES[mode]);
    var last = Math.max(rows.length + 300, 500);
    var help = [
      [w.title],
      [''],
      ['1. Llena la hoja «' + w.sheet + '»: una fila por ' + w.item.toLowerCase() + '. Puedes borrar los ejemplos.'],
      ['2. ' + w.group + ' (opcional): ' + w.groupEx + '. Agrupa varias secciones. Déjalo vacío si no lo usas o si la sección va en todos.'],
      ['3. Sección: el grupo del ' + w.item.toLowerCase() + ' (' + w.secEx + '). Las secciones salen en el orden en que aparecen.'],
      ['4. ' + w.item + ': el nombre (obligatorio).  Descripción: opcional.'],
      ['5. Precio: solo el número, por ejemplo 95 o 120.50 (sin el signo $ también funciona con él).'],
      ['6. Variantes (opcional): tamaños o presentaciones con su precio, separados por punto y coma. Ejemplo: ' + w.varEx],
      ['   Si pones variantes, no hace falta el precio.'],
      ['7. Etiquetas (opcional), separadas por comas: ' + w.tags],
      ['8. Disponible: Sí o No (si lo dejas vacío cuenta como Sí). «No» lo muestra como ' + w.soldOut + '.'],
      ['9. Para poner una descripción a una sección, escribe una fila con la Sección y la Descripción y deja vacío el ' + w.item + '.'],
      [''],
      ['Las fotos se agregan después en el editor. Si un ' + w.item.toLowerCase() + ' ya tenía foto y conservas el mismo nombre, la foto se mantiene.'],
      ['Guarda el archivo como «Libro de Excel (.xlsx)» y súbelo con el botón «Subir Excel».'],
    ];
    return zip([
      { name: '[Content_Types].xml', text: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>' },
      { name: '_rels/.rels', text: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>' },
      { name: 'xl/workbook.xml', text: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="' + w.sheet + '" sheetId="1" r:id="rId1"/><sheet name="Instrucciones" sheetId="2" r:id="rId2"/></sheets></workbook>' },
      { name: 'xl/_rels/workbook.xml.rels', text: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>' },
      { name: 'xl/styles.xml', text: '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFB45309"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="3"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment wrapText="1" vertical="top"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>' },
      { name: 'xl/worksheets/sheet1.xml', text: sheetXml(rows, [14, 18, 30, 46, 10, 32, 26, 12], { header: true, validation: 'H2:H' + last }) },
      { name: 'xl/worksheets/sheet2.xml', text: sheetXml(help, [110], {}) },
    ]);
  }

  // ---------- leer ----------
  function xml(s) { var d = new DOMParser().parseFromString(s, 'application/xml'); if (d.getElementsByTagName('parsererror').length) throw new Error(BAD_FILE); return d; }
  function els(node, tag) { return Array.prototype.slice.call(node.getElementsByTagNameNS('*', tag)); }
  function colIdx(ref) { var m = /^([A-Z]+)/.exec(ref), n = 0; if (!m) return -1; for (var i = 0; i < m[1].length; i++) n = n * 26 + m[1].charCodeAt(i) - 64; return n - 1; }
  async function readXlsx(buf) {
    var text = unzip(buf), wbText = await text('xl/workbook.xml');
    if (!wbText) throw new Error(BAD_FILE);
    var sheets = els(xml(wbText), 'sheet');
    var pick = sheets.filter(function (s) { var n = norm(s.getAttribute('name')); return n === 'menu' || n === 'catalogo'; })[0] || sheets[0];
    if (!pick) throw new Error(BAD_FILE);
    var rid = pick.getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id') || pick.getAttribute('r:id');
    var rel = els(xml(await text('xl/_rels/workbook.xml.rels')), 'Relationship').filter(function (r) { return r.getAttribute('Id') === rid; })[0];
    if (!rel) throw new Error(BAD_FILE);
    var target = rel.getAttribute('Target'), path = target.charAt(0) === '/' ? target.slice(1) : 'xl/' + target.replace(/^\.\//, '');
    var shared = [], sst = await text('xl/sharedStrings.xml');
    if (sst) shared = els(xml(sst), 'si').map(function (si) { return els(si, 't').filter(function (t) { return t.parentNode.localName !== 'rPh'; }).map(function (t) { return t.textContent; }).join(''); });
    var sheet = await text(path); if (!sheet) throw new Error(BAD_FILE);
    var rows = [];
    els(xml(sheet), 'row').forEach(function (r) {
      var row = [], ri = Number(r.getAttribute('r')) - 1;
      els(r, 'c').forEach(function (c, ci) {
        var ref = c.getAttribute('r'), col = ref ? colIdx(ref) : ci, t = c.getAttribute('t'), vEl = els(c, 'v')[0], val;
        if (t === 's') val = vEl ? shared[Number(vEl.textContent)] : '';
        else if (t === 'inlineStr') val = els(c, 't').map(function (e) { return e.textContent; }).join('');
        else if (t === 'b') val = vEl && vEl.textContent === '1' ? 'Sí' : 'No';
        else val = vEl ? vEl.textContent : '';
        if (col >= 0 && col < 30) row[col] = val == null ? '' : String(val);
      });
      rows[ri >= 0 ? ri : rows.length] = row;
    });
    return rows.map(function (r) { return r || []; });
  }
  function readCsv(buf) {
    var t = new TextDecoder('utf-8').decode(buf);
    if (t.indexOf(String.fromCharCode(0xFFFD)) >= 0) t = new TextDecoder('windows-1252').decode(buf);   // CSV guardado por Excel en español
    t = t.replace(/^﻿/, '');
    var first = t.split('\n')[0], sep = (first.match(/;/g) || []).length > (first.match(/,/g) || []).length ? ';' : (first.match(/\t/g) || []).length > (first.match(/,/g) || []).length ? '\t' : ',';
    var rows = [], row = [], cell = '', q = false;
    for (var i = 0; i < t.length; i++) {
      var ch = t[i];
      if (q) { if (ch === '"') { if (t[i + 1] === '"') { cell += '"'; i++; } else q = false; } else cell += ch; }
      else if (ch === '"') q = true;
      else if (ch === sep) { row.push(cell); cell = ''; }
      else if (ch === '\n' || ch === '\r') { if (ch === '\r' && t[i + 1] === '\n') i++; row.push(cell); rows.push(row); row = []; cell = ''; }
      else cell += ch;
    }
    if (cell || row.length) { row.push(cell); rows.push(row); }
    return rows;
  }

  function num(v) {
    if (v == null) return null;
    var s = String(v).replace(/[$\s]|mxn|usd|pesos?/gi, '').replace(/,(\d{1,2})$/, '.$1').replace(/,/g, '');
    if (s === '') return null;
    var n = Number(s);
    return isFinite(n) && n >= 0 && n <= 1e6 ? Math.round(n * 100) / 100 : NaN;
  }
  var HEAD = { turno: 'group', categoria: 'group', grupo: 'group', seccion: 'section', subcategoria: 'section', platillo: 'name', producto: 'name', servicio: 'name', nombre: 'name', descripcion: 'description', precio: 'price',
    variantes: 'variants', tamanos: 'variants', presentaciones: 'variants', etiquetas: 'tags', disponible: 'available', disponibilidad: 'available' };
  function toMenu(rows) {
    var warnings = [], sections = [], byName = {}, total = 0;
    var warn = function (row, msg) { warnings.push('Fila ' + row + ': ' + msg); };
    var cut = function (row, v, max, what) { v = String(v || '').replace(/\r\n?/g, '\n').trim(); if (v.length > max) { warn(row, what + ' muy largo, se recortó a ' + max + ' caracteres.'); v = v.slice(0, max).trim(); } return v; };
    // encabezados: la primera fila que tenga «Platillo» (si no hay, se usa el orden de la plantilla)
    var map = { group: 0, section: 1, name: 2, description: 3, price: 4, variants: 5, tags: 6, available: 7 }, start = 0;
    for (var h = 0; h < Math.min(rows.length, 10); h++) {
      var found = {};
      (rows[h] || []).forEach(function (c, i) { var k = HEAD[norm(c).replace(/[^a-z]/g, '')]; if (k && found[k] === undefined) found[k] = i; });
      if (found.name !== undefined) {
        if (found.section === undefined && found.group !== undefined) { found.section = found.group; delete found.group; }   // hojas viejas: «Categoría» era la sección
        map = found; start = h + 1; break;
      }
    }
    var get = function (r, k) { return map[k] === undefined ? '' : (r[map[k]] == null ? '' : String(r[map[k]])); };
    var current = null;
    for (var i = start; i < rows.length; i++) {
      var r = rows[i] || [], line = i + 1;
      if (!r.some(function (c) { return String(c || '').trim(); })) continue;
      var sName = cut(line, get(r, 'section'), LIM.section, 'Nombre de sección'), name = cut(line, get(r, 'name'), LIM.name, 'Nombre'), gName = cut(line, get(r, 'group'), 40, 'Turno o categoría');
      if (sName) {
        var key = norm(gName) + '|' + norm(sName);
        if (!byName[key]) {
          if (sections.length >= LIM.sections) { warn(line, 'puede haber hasta ' + LIM.sections + ' secciones; se omitió «' + sName + '».'); continue; }
          byName[key] = { name: sName, group: gName, description: '', items: [] }; sections.push(byName[key]);
        }
        current = byName[key];
      }
      if (!name) {
        var d = get(r, 'description').trim();
        if (current && d && !get(r, 'price').trim()) current.description = cut(line, d, LIM.sdesc, 'Descripción de sección');
        else if (d || get(r, 'price').trim()) warn(line, 'falta el nombre; se omitió.');
        continue;
      }
      if (!current) { current = byName['|general'] = { name: 'General', group: '', description: '', items: [] }; sections.push(current); }
      if (current.items.length >= LIM.items) { warn(line, '«' + current.name + '» ya tiene ' + LIM.items + '; se omitió «' + name + '».'); continue; }
      if (total >= LIM.total) { warn(line, 'puede haber hasta ' + LIM.total + ' en total; se omitió el resto.'); break; }
      var price = num(get(r, 'price')), priceRaw = get(r, 'price').trim();
      if (isNaN(price)) { warn(line, 'el precio «' + priceRaw + '» de «' + name + '» no es un número; quedó sin precio.'); price = null; }
      var variants = [];
      get(r, 'variants').split(/\s*[;|\n]\s*|\s+\/\s+/).forEach(function (part) {
        part = part.trim(); if (!part) return;
        var m = /^(.*?)[\s:=\-]*\$?\s*(\d[\d.,]*)\s*(?:mxn|usd|pesos?)?$/i.exec(part), vp = m ? num(m[2]) : NaN, label = m ? m[1].replace(/[\s:=\-$]+$/, '').trim() : '';
        if (!m || !label || isNaN(vp) || vp === null) { warn(line, 'no se entendió la variante «' + part + '» de «' + name + '». Usa el formato «Chico: 25».'); return; }
        if (variants.length >= LIM.variants) { warn(line, '«' + name + '» puede tener hasta ' + LIM.variants + ' variantes.'); return; }
        variants.push({ label: cut(line, label, LIM.label, 'Nombre de variante'), price: String(vp) });
      });
      var tags = [];
      get(r, 'tags').split(/[,;\/\n]/).forEach(function (t) {
        var k = norm(t).replace(/[^a-z]/g, ''); if (!k) return;
        var tag = TAG_ALIAS[k];
        if (!tag) warn(line, 'la etiqueta «' + t.trim() + '» no existe. Usa las que vienen en la hoja de instrucciones.');
        else if (tags.indexOf(tag) < 0) tags.push(tag);
      });
      var av = norm(get(r, 'available')).replace(/[^a-z0-9]/g, '');
      current.items.push({
        name: name, description: cut(line, get(r, 'description'), LIM.desc, 'Descripción'),
        price: variants.length || price === null ? '' : String(price), variants: variants, tags: tags,
        available: !/^(no|n|agotado|agotada|nodisponible|0|false|falso)$/.test(av), photo: null,
      });
      total++;
    }
    return { sections: sections.filter(function (s) { return s.items.length || s.description; }), warnings: warnings, count: total };
  }

  async function read(file) {
    if (file.size > 5 * 1048576) throw new Error('El archivo pesa más de 5 MB.');
    var name = (file.name || '').toLowerCase(), buf = await file.arrayBuffer();
    if (/\.xls$/.test(name)) throw new Error('Ese es el formato antiguo de Excel (.xls). Ábrelo y guárdalo como «Libro de Excel (.xlsx)».');
    var head = new Uint8Array(buf.slice(0, 2));
    var rows = head[0] === 0x50 && head[1] === 0x4b ? await readXlsx(buf) : readCsv(buf);
    var res = toMenu(rows);
    if (!res.count) throw new Error('No se encontró nada para cargar. Revisa que la columna «Platillo» o «Producto» tenga nombres.');
    return res;
  }

  window.MenuExcel = { write: write, read: read, _toMenu: toMenu };
})();

// Editor del menú digital. Lo usan el panel del administrador y la página del dueño del código.
//   MenuEditor.mount(elemento, { menu, defaults, saveUrl, photoUrl, availUrl, fromPhotoUrl, photoSrc, viewUrl, bar, onSaved, warnUnload })
//   availUrl (opcional): marca un platillo agotado o disponible al instante, sin tocar «Guardar menú».
//   describeUrl (opcional): muestra «Escribir con IA» junto a la descripción de cada platillo. Recibe
//     { name, section, business, description, mode } y devuelve { description }. No guarda nada.
//   fromPhotoUrl (opcional): muestra «Cargar desde foto». Recibe las fotos (photos[]) y devuelve un borrador
//     { menu: { sections: [...] }, warnings: [...] } con el mismo formato del menú. No guarda nada: el borrador
//     se revisa aquí y se publica con «Guardar menú».
// Devuelve { isDirty() }.
(function () {
  'use strict';
  var TAGS = [['recomendado', '⭐ Recomendado'], ['nuevo', '✨ Nuevo'], ['picante', '🌶️ Picante'], ['vegetariano', '🥕 Vegetariano'], ['vegano', '🌱 Vegano'], ['singluten', '🌾 Sin gluten']];
  var TAGS_CAT = [['recomendado', '⭐ Destacado'], ['nuevo', '✨ Nuevo'], ['oferta', '🏷️ Oferta'], ['masvendido', '🔥 Más vendido'], ['ultimas', '⏳ Últimas piezas'], ['pedido', '📦 Sobre pedido']];
  // Palabras del editor según el tipo (menú de comida o catálogo / lista de precios)
  var WORDS = {
    menu: { item: 'platillo', items: 'platillos', Item: 'Platillo', Items: 'Platillos', the: 'menú', save: 'Guardar menú', view: 'Ver menú', ph: 'Orden de tacos al pastor', secPh: 'Nombre de la sección (p. ej. Hamburguesas)',
      desc: '5 tacos con piña, cilantro y cebolla.', vars: 'Por ejemplo «Chico / Mediano / Grande» o «Media orden / Orden».', varPh: 'Chico', soldOut: 'Agotado', availOn: 'Disponible: toca para marcar agotado', availOff: 'Agotado: toca para marcar disponible',
      availHint: 'El interruptor verde lo marca disponible o agotado', icon: 'plate', promo: 'promoción', promos: 'Promociones del día', promosHint: 'Salen hasta arriba del menú solo los días que elijas. Por ejemplo «Martes de 2×1 en tacos».', promoPh: 'Martes de 2×1', promoDesc: 'Descripción (opcional): en la compra de una orden, la segunda es gratis.',
      bizPh: 'Tacos Don Pepe', tagPh: 'Tacos al pastor y de asada desde 1998.', hoursPh: 'Lunes a sábado 13:00 a 23:00\nDomingo 13:00 a 18:00', notePh: 'Precios en pesos mexicanos. IVA incluido.', style: 'Estilo del menú', defSec: 'Platillos',
      groups: 'Turnos del menú', group: 'turno', Group: 'Turno', groupsHint: 'Divide tu menú en Desayuno, Comida y Cena (o los que quieras). Cada turno tiene su horario y sus propias secciones: al escanear se abre solo el turno de esa hora.',
      groupPh: 'Desayuno', noGroup: 'Todo el día', noGroupHint: 'Estas secciones se ven en todos los turnos (por ejemplo Bebidas o Postres).', addGroup: 'Agregar turno' },
    catalogo: { item: 'producto', items: 'productos', Item: 'Producto o servicio', Items: 'Productos', the: 'catálogo', save: 'Guardar catálogo', view: 'Ver catálogo', ph: 'Blusa de lino / Corte de cabello', secPh: 'Nombre de la sección (p. ej. Blusas)',
      desc: 'Tallas CH, M y G. Colores: blanco, negro y arena.', vars: 'Por ejemplo «CH / M / G», «250 ml / 500 ml» o «Básico / Completo».', varPh: 'Mediana', soldOut: 'No disponible', availOn: 'Disponible: toca para marcar no disponible', availOff: 'No disponible: toca para marcar disponible',
      availHint: 'El interruptor verde lo marca disponible o no disponible', icon: 'tag', promo: 'oferta', promos: 'Ofertas', promosHint: 'Salen hasta arriba del catálogo los días que elijas. Por ejemplo «20 % en tintes esta semana».', promoPh: '20 % en tintes', promoDesc: 'Descripción (opcional): válido en todos los tonos.',
      bizPh: 'Boutique Luna', tagPh: 'Ropa y accesorios para toda la familia.', hoursPh: 'Lunes a sábado 10:00 a 20:00\nDomingo 11:00 a 15:00', notePh: 'Precios con IVA. Envíos a todo Torreón.', style: 'Estilo del catálogo', defSec: 'Productos',
      groups: 'Categorías', group: 'categoría', Group: 'Categoría', groupsHint: 'Agrupa tus secciones en categorías, por ejemplo «Mujer», «Hombre» y «Niños», y dentro de cada una sus secciones (Blusas, Pantalones…).',
      groupPh: 'Mujer', noGroup: 'Sin categoría', noGroupHint: 'Estas secciones se ven en todas las categorías.', addGroup: 'Agregar categoría' } };
  var P = {
    sparkles: 'M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09ZM18.259 8.715 18 9.75l-.259-1.035a3.375 3.375 0 0 0-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 0 0 2.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 0 0 2.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 0 0-2.456 2.456ZM16.894 20.567 16.5 21.75l-.394-1.183a2.25 2.25 0 0 0-1.423-1.423L13.5 18.75l1.183-.394a2.25 2.25 0 0 0 1.423-1.423l.394-1.183.394 1.183a2.25 2.25 0 0 0 1.423 1.423l1.183.394-1.183.394a2.25 2.25 0 0 0-1.423 1.423Z',
    plus: 'M12 4.5v15m7.5-7.5h-15',
    trash: 'm14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0',
    up: 'm4.5 15.75 7.5-7.5 7.5 7.5', down: 'm19.5 8.25-7.5 7.5-7.5-7.5',
    copy: 'M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 0 1-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 0 1 1.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 0 0-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 0 1-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 0 0-3.375-3.375h-1.5a1.125 1.125 0 0 1-1.125-1.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H9.75',
    photo: 'm2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z',
    eye: 'M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
    check: 'm4.5 12.75 6 6 9-13.5', clock: 'M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
    search: 'm21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z',
    layers: 'M6.429 9.75 2.25 12l4.179 2.25m0-4.5 5.571 3 5.571-3m-11.142 0L2.25 7.5 12 2.25l9.75 5.25-4.179 2.25m0 0L21.75 12l-4.179 2.25m0 0 4.179 2.25L12 21.75 2.25 16.5l4.179-2.25m11.142 0-5.571 3-5.571-3',
    tag: 'M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 0 0 5.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 0 0 9.568 3Z M6 6h.008v.008H6V6Z', x: 'M6 18 18 6M6 6l12 12', alert: 'M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z',
    pencil: 'm16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125',
    plate: 'M12 8.25v-1.5m0 1.5c-1.355 0-2.697.056-4.024.166C6.845 8.51 6 9.473 6 10.608v2.513m6-4.871c1.355 0 2.697.056 4.024.166C17.155 8.51 18 9.473 18 10.608v2.513M15 8.25v-1.5m-6 1.5v-1.5m12 9.75-1.5.75a3.354 3.354 0 0 1-3 0 3.354 3.354 0 0 0-3 0 3.354 3.354 0 0 1-3 0 3.354 3.354 0 0 0-3 0 3.354 3.354 0 0 1-3 0L3 16.5m15-3.379a48.474 48.474 0 0 0-6-.371c-2.032 0-4.034.126-6 .371m12 0c.39.049.777.102 1.163.16 1.07.16 1.837 1.094 1.837 2.175v5.169c0 .621-.504 1.125-1.125 1.125H4.125A1.125 1.125 0 0 1 3 20.625v-5.17c0-1.08.768-2.014 1.837-2.174A47.78 47.78 0 0 1 6 13.12',
  };
  function ic(n, cls) { return '<svg class="' + (cls || 'size-4') + '" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="' + P[n] + '"/></svg>'; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function uid() { var a = 'abcdefghijklmnopqrstuvwxyz0123456789', out = ''; crypto.getRandomValues(new Uint8Array(10)).forEach(function (b) { out += a[b % 36]; }); return out; }
  function num(v) { if (v === '' || v == null) return null; var s = String(v).replace(/[$\s]/g, '').replace(/,(\d{1,2})$/, '.$1').replace(/,/g, ''); var n = Number(s); return s === '' || !isFinite(n) ? null : n; }
  function money(v, cur) { var n = num(v); if (n == null) return ''; try { return new Intl.NumberFormat('es-MX', { style: 'currency', currency: cur || 'MXN', minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 }).format(n); } catch (e) { return '$' + n; } }
  var priceStr = function (v) { return v == null ? '' : String(v); };

  // Reduce la imagen en el navegador (las fotos de celular pesan varios MB)
  function shrink(file, max) {
    return new Promise(function (ok, ko) {
      var url = URL.createObjectURL(file), img = new Image();
      img.onload = function () {
        var s = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight)), cv = document.createElement('canvas');
        cv.width = Math.max(1, Math.round(img.naturalWidth * s)); cv.height = Math.max(1, Math.round(img.naturalHeight * s));
        var ctx = cv.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, cv.width, cv.height); ctx.drawImage(img, 0, 0, cv.width, cv.height);
        URL.revokeObjectURL(url);
        cv.toBlob(function (b) { b ? ok(b) : ko(new Error('No se pudo procesar la imagen')); }, 'image/jpeg', 0.82);
      };
      img.onerror = function () { URL.revokeObjectURL(url); ko(new Error('No se pudo leer la imagen. Usa JPG, PNG o WebP.')); };
      img.src = url;
    });
  }

  function normalize(m, defaults) {
    m = m && typeof m === 'object' ? JSON.parse(JSON.stringify(m)) : null;
    if (!m) m = { name: (defaults && defaults.name) || '', sections: [{ id: uid(), name: (defaults && defaults.mode) === 'catalogo' ? 'Productos' : 'Platillos', description: '', items: [] }] };
    ['name', 'tagline', 'whatsapp', 'phone', 'address', 'hours', 'note'].forEach(function (k) { m[k] = m[k] || ''; });
    m.mode = m.mode || (defaults && defaults.mode) || 'menu';
    m.color = m.color || '#b45309'; m.theme = m.theme || 'claro'; m.style = m.style || 'moderno'; m.layout = m.layout || 'lista'; m.currency = m.currency || 'MXN'; m.chat = m.chat === 'no' ? 'no' : 'si';
    m.logo = m.logo || null; m.cover = m.cover || null;
    m.promos = (m.promos || []).map(function (p) { return { id: p.id || uid(), title: p.title || '', text: p.text || '', price: priceStr(p.price), days: (p.days || []).slice(), photo: p.photo || null }; });
    var wOf = function (w) { return w ? { days: (w.days || []).slice(), from: w.from || '', to: w.to || '' } : null; };
    m.groups = (m.groups || []).map(function (g) { return { id: g.id || uid(), name: g.name || '', when: wOf(g.when) }; });
    m.sections = (m.sections || []).map(function (s) {
      var w = wOf(s.when);
      return { id: s.id || uid(), name: s.name || '', description: s.description || '', when: w, group: s.group || '', items: (s.items || []).map(function (it) {
        return { id: it.id || uid(), name: it.name || '', description: it.description || '', price: priceStr(it.price),
          variants: (it.variants || []).map(function (v) { return { label: v.label || '', price: priceStr(v.price) }; }),
          tags: it.tags || [], available: it.available !== false, photo: it.photo || null };
      }) };
    });
    return m;
  }

  function mount(root, opts) {
    var m = normalize(opts.menu, opts.defaults);
    var dirty = false, saving = false, openItem = null, collapsed = {}, busy = {}, error = '', savedAt = 0;
    var note = '', filterQ = '', saved = {};   // aviso breve · búsqueda · platillos que ya están guardados en el servidor
    function markSaved() { saved = {}; m.sections.forEach(function (s) { s.items.forEach(function (it) { saved[it.id] = true; }); }); }
    if (opts.menu) markSaved();
    var W = function () { return WORDS[m.mode] || WORDS.menu; };
    var promo = function (pid) { return m.promos.filter(function (p) { return p.id === pid; })[0]; };
    var pending = null, excelMsg = '', excelBusy = false;   // importación desde Excel (o borrador de las fotos)
    var descBusy = null, descMsg = {};   // «Escribir con IA»: platillo que se está describiendo y avisos por platillo
    var MAX_MENU_PHOTOS = 5, photoBusy = false, photoMsg = '', photoStep = '', photoAbort = null;   // menú desde foto
    var photoSrc = opts.photoSrc || function (id) { return id; };
    var bar = opts.bar || null;

    var sec = function (sid) { return m.sections.filter(function (s) { return s.id === sid; })[0]; };
    var grp = function (gid) { return m.groups.filter(function (g) { return g.id === gid; })[0]; };
    var sameGroup = function (s) { return m.sections.filter(function (x) { return (x.group || '') === (s.group || ''); }); };
    // Sube o baja una sección entre las de su mismo turno o categoría
    function moveSec(s, d) {
      var sib = sameGroup(s), k = sib.indexOf(s), o = sib[k + d]; if (!o) return;
      var a = m.sections.indexOf(s), b = m.sections.indexOf(o); m.sections[a] = o; m.sections[b] = s;
    }
    var whenTxt = function (w) {
      if (!w) return '';
      var DS = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'], days = w.days.length ? [1, 2, 3, 4, 5, 6, 0].filter(function (d) { return w.days.indexOf(d) >= 0; }).map(function (d) { return DS[d]; }).join(', ') : '';
      return [days, w.from && w.to ? w.from + ' a ' + w.to : ''].filter(Boolean).join(' · ');
    };
    var item = function (sid, iid) { var s = sec(sid); return s && s.items.filter(function (i) { return i.id === iid; })[0]; };
    var count = function () { return m.sections.reduce(function (n, s) { return n + s.items.length; }, 0); };
    function touch() { dirty = true; savedAt = 0; note = ''; paintBar(); }
    // Días de la semana (lunes primero). Vacío = todos los días.
    var DAYS = [[1, 'L', 'lunes'], [2, 'M', 'martes'], [3, 'M', 'miércoles'], [4, 'J', 'jueves'], [5, 'V', 'viernes'], [6, 'S', 'sábado'], [0, 'D', 'domingo']];
    function dayChips(act, days, attrs) {
      return '<div class="flex gap-1">' + DAYS.map(function (d) {
        var on = days.indexOf(d[0]) >= 0;
        return '<button type="button" data-act="' + act + '" data-d="' + d[0] + '" ' + attrs + ' aria-pressed="' + on + '" aria-label="' + d[2] + '" title="' + d[2] + '" class="grid size-8 place-items-center rounded-full text-xs font-semibold ring-1 transition ' + (on ? 'bg-indigo-600 text-white ring-indigo-600' : 'bg-white text-zinc-600 ring-zinc-200 hover:ring-zinc-300 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-zinc-700') + '">' + d[1] + '</button>';
      }).join('') + '</div>';
    }
    function toggleDay(arr, d) { var k = arr.indexOf(d); if (k >= 0) arr.splice(k, 1); else arr.push(d); }
    function move(arr, i, d) { var j = i + d; if (j < 0 || j >= arr.length) return; var t = arr[i]; arr[i] = arr[j]; arr[j] = t; }

    // ---------- piezas ----------
    function field(bind, label, value, o) {
      o = o || {};
      var id = 'me_' + bind.replace(/[^a-z0-9]/gi, '_');
      var input = o.area
        ? '<textarea id="' + id + '" data-b="' + bind + '" rows="' + (o.rows || 2) + '" maxlength="' + (o.max || 300) + '" placeholder="' + esc(o.ph || '') + '" class="field resize-y">' + esc(value) + '</textarea>'
        : '<input id="' + id + '" data-b="' + bind + '" value="' + esc(value) + '" maxlength="' + (o.max || 200) + '" placeholder="' + esc(o.ph || '') + '"' + (o.type ? ' type="' + o.type + '"' : '') + (o.mode ? ' inputmode="' + o.mode + '"' : '') + ' class="field' + (o.cls ? ' ' + o.cls : '') + '">';
      return '<div class="' + (o.wide ? 'sm:col-span-2' : '') + '">' + (label ? '<label class="field-label" for="' + id + '">' + label + (o.opt ? ' <span class="font-normal text-zinc-400">(opcional)</span>' : '') + '</label>' : '') + input + (o.hint ? '<p class="hint">' + o.hint + '</p>' : '') + '</div>';
    }
    function seg(bind, value, options) {
      return '<div class="grid gap-1 rounded-lg bg-zinc-100 p-1 text-sm font-medium dark:bg-zinc-800" style="grid-template-columns:repeat(' + options.length + ',minmax(0,1fr))">' + options.map(function (o) {
        var on = o[0] === value;
        return '<button type="button" data-act="set" data-k="' + bind + '" data-v="' + o[0] + '" class="rounded-md px-2 py-1.5 transition ' + (on ? 'bg-white text-zinc-900 shadow-xs dark:bg-zinc-700 dark:text-white' : 'text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white') + '">' + o[1] + '</button>';
      }).join('') + '</div>';
    }
    function iconBtn(act, icon, label, attrs, extra) {
      return '<button type="button" data-act="' + act + '" ' + (attrs || '') + ' title="' + label + '" aria-label="' + label + '" class="btn btn-ghost btn-icon size-8! shrink-0 ' + (extra || '') + '">' + ic(icon) + '</button>';
    }
    function photoSlot(slot, id, cls, emptyIcon) {
      var b = busy[slot];
      return '<label class="relative grid shrink-0 cursor-pointer place-items-center overflow-hidden bg-zinc-100 text-zinc-400 ring-1 ring-zinc-200 transition hover:ring-indigo-400 dark:bg-zinc-800 dark:ring-zinc-700 ' + cls + '" title="Cambiar imagen">' +
        (id ? '<img src="' + esc(photoSrc(id)) + '" alt="" class="absolute inset-0 size-full object-cover">' : ic(emptyIcon || 'photo', 'size-6')) +
        (b ? '<span class="absolute inset-0 grid place-items-center bg-white/70 text-xs font-medium text-zinc-700 dark:bg-zinc-900/70 dark:text-zinc-200">Subiendo…</span>' : '') +
        '<input type="file" accept="image/png,image/jpeg,image/webp" data-photo="' + slot + '" class="sr-only"></label>';
    }

    function generalHtml() {
      return '<section class="rounded-2xl bg-white p-4 ring-1 ring-zinc-200 sm:p-5 dark:bg-zinc-900 dark:ring-zinc-800">' +
        '<h3 class="text-sm font-semibold">Datos del negocio</h3>' +
        '<div class="mt-3"><span class="field-label">¿Qué vas a mostrar?</span>' + seg('mode', m.mode, [['menu', 'Menú de comida'], ['catalogo', 'Catálogo o lista de precios']]) +
          '<p class="hint">' + (m.mode === 'catalogo' ? 'Para tiendas, estéticas, talleres o consultorios: productos o servicios con foto y precio.' : 'Para restaurantes, cafeterías y bares: platillos con foto y precio.') + '</p></div>' +
        '<div class="mt-4"><span class="field-label">Portada y logo</span><div class="relative">' +
          photoSlot('cover', m.cover, 'h-28 w-full rounded-xl sm:h-36', 'photo') +
          '<div class="absolute -bottom-6 left-4">' + photoSlot('logo', m.logo, 'size-16 rounded-2xl ring-4! ring-white! dark:ring-zinc-900!', W().icon) + '</div>' +
        '</div><div class="mt-8 flex flex-wrap gap-x-4 gap-y-1 text-xs">' +
          (m.cover ? '<button type="button" data-act="rmphoto" data-slot="cover" class="font-medium text-red-600 hover:underline dark:text-red-400">Quitar portada</button>' : '<span class="text-zinc-500">Toca la portada o el logo para subir una imagen.</span>') +
          (m.logo ? '<button type="button" data-act="rmphoto" data-slot="logo" class="font-medium text-red-600 hover:underline dark:text-red-400">Quitar logo</button>' : '') +
        '</div></div>' +
        '<div class="mt-5 grid gap-4 sm:grid-cols-2">' +
          field('name', 'Nombre del negocio', m.name, { max: 80, wide: true, ph: W().bizPh }) +
          field('tagline', 'Descripción', m.tagline, { area: true, max: 200, wide: true, opt: true, ph: W().tagPh }) +
          field('whatsapp', 'WhatsApp', m.whatsapp, { type: 'tel', mode: 'tel', max: 30, opt: true, ph: '871 123 4567', hint: 'Solo como dato de contacto. Con 10 dígitos se toma como de México.' }) +
          field('phone', 'Teléfono', m.phone, { type: 'tel', mode: 'tel', max: 30, opt: true, ph: '871 123 4567' }) +
          field('address', 'Dirección', m.address, { max: 200, wide: true, opt: true, ph: 'Av. Juárez 123, Centro, Torreón' }) +
          field('hours', 'Horario', m.hours, { area: true, max: 300, opt: true, ph: W().hoursPh }) +
          field('note', 'Nota al final', m.note, { area: true, max: 300, opt: true, ph: W().notePh }) +
        '</div>' +
        '<div class="mt-5 grid gap-4 border-t border-zinc-100 pt-4 sm:grid-cols-2 dark:border-zinc-800">' +
          '<div class="sm:col-span-2"><span class="field-label">' + W().style + '</span>' + seg('style', m.style, [['moderno', 'Moderno · fotos grandes'], ['carta', 'Carta · letra elegante']]) + '</div>' +
          '<div><span class="field-label">Color</span><input type="color" data-b="color" value="' + esc(m.color) + '" class="h-10 w-20 cursor-pointer rounded-lg border border-zinc-300 bg-white p-1 dark:border-zinc-700 dark:bg-zinc-900"></div>' +
          '<div><span class="field-label">Moneda</span>' + seg('currency', m.currency, [['MXN', 'Pesos (MXN)'], ['USD', 'Dólares (USD)']]) + '</div>' +
          '<div><span class="field-label">Fondo</span>' + seg('theme', m.theme, [['claro', 'Claro'], ['oscuro', 'Oscuro']]) + '</div>' +
          '<div><span class="field-label">' + W().Items + '</span>' + seg('layout', m.layout, [['lista', 'Lista'], ['cuadricula', 'Cuadrícula']]) + '</div>' +
          '<div class="sm:col-span-2"><span class="field-label">Chat de recomendaciones con IA</span>' + seg('chat', m.chat, [['si', 'Encendido'], ['no', 'Apagado']]) +
            '<p class="hint">Botón «' + (m.mode === 'catalogo' ? '¿Te ayudo a elegir?' : '¿Qué te recomiendo?') + '» en tu página: tus clientes preguntan qué pedir y la IA les recomienda solo de tu ' + W().the + ', con tus precios. No toma pedidos.</p></div>' +
        '</div></section>';
    }

    function promosHtml() {
      return '<section class="rounded-2xl bg-white p-4 ring-1 ring-zinc-200 sm:p-5 dark:bg-zinc-900 dark:ring-zinc-800">' +
        '<h3 class="flex items-center gap-2 text-sm font-semibold">' + ic('tag', 'size-4 text-indigo-500') + W().promos + '</h3>' +
        '<p class="mt-0.5 text-xs text-zinc-500">' + W().promosHint + '</p>' +
        (m.promos.length ? '<ul class="mt-4 space-y-3">' + m.promos.map(function (p) {
          var a = 'data-pid="' + p.id + '"', k = 'p.' + p.id + '.';
          return '<li class="rounded-xl bg-zinc-50 p-3 ring-1 ring-zinc-200 dark:bg-zinc-800/40 dark:ring-zinc-700">' +
            '<div class="flex gap-3">' + photoSlot('promo:' + p.id, p.photo, 'size-20 rounded-xl', 'tag') +
              '<div class="min-w-0 flex-1 space-y-2"><input data-b="' + k + 'title" value="' + esc(p.title) + '" maxlength="80" placeholder="' + W().promoPh + '" aria-label="Título de la ' + W().promo + '" class="field font-medium">' +
              '<input data-b="' + k + 'price" value="' + esc(p.price) + '" maxlength="12" inputmode="decimal" placeholder="Precio (opcional)" aria-label="Precio de la ' + W().promo + '" class="field max-w-40"></div>' +
              iconBtn('promo-del', 'trash', 'Eliminar ' + W().promo, a, 'text-red-600! dark:text-red-400!') + '</div>' +
            (p.photo ? '<button type="button" data-act="rmphoto" data-slot="promo:' + p.id + '" class="mt-1 text-xs font-medium text-red-600 hover:underline dark:text-red-400">Quitar foto</button>' : '') +
            '<textarea data-b="' + k + 'text" rows="2" maxlength="300" placeholder="' + W().promoDesc + '" aria-label="Descripción de la ' + W().promo + '" class="field mt-2 resize-y">' + esc(p.text) + '</textarea>' +
            '<div class="mt-2.5 flex flex-wrap items-center gap-x-3 gap-y-1.5"><span class="text-xs font-medium text-zinc-600 dark:text-zinc-400">Días:</span>' + dayChips('promo-day', p.days, a) +
              '<span class="text-xs text-zinc-500">' + (p.days.length ? '' : 'Ninguno elegido = todos los días') + '</span></div>' +
          '</li>';
        }).join('') + '</ul>' : '') +
        (m.promos.length < 12 ? '<button type="button" data-act="promo-add" class="btn btn-secondary btn-sm mt-3">' + ic('plus') + (m.mode === 'catalogo' ? 'Agregar oferta' : 'Agregar promoción') + '</button>' : '') +
      '</section>';
    }
    // Turnos (menú) o categorías (catálogo): agrupan secciones
    function groupsHtml() {
      var w = W(), cat = m.mode === 'catalogo';
      var rows = m.groups.map(function (g, i) {
        var a = 'data-gid="' + g.id + '"', n = m.sections.filter(function (s) { return s.group === g.id; }).length, gw = g.when;
        return '<li class="rounded-xl bg-zinc-50 p-3 ring-1 ring-zinc-200 dark:bg-zinc-800/40 dark:ring-zinc-700">' +
          '<div class="flex items-center gap-1.5"><input data-b="g.' + g.id + '.name" value="' + esc(g.name) + '" maxlength="40" placeholder="' + w.groupPh + '" aria-label="Nombre del ' + w.group + '" class="field min-w-0 flex-1 font-semibold">' +
            '<span class="hidden shrink-0 px-1 text-xs text-zinc-500 sm:inline">' + n + ' secc.</span>' +
            iconBtn('grp-up', 'up', 'Subir', a + (i === 0 ? ' disabled' : ''), 'disabled:opacity-30') + iconBtn('grp-down', 'down', 'Bajar', a + (i === m.groups.length - 1 ? ' disabled' : ''), 'disabled:opacity-30') +
            iconBtn('grp-del', 'trash', 'Eliminar ' + w.group, a, 'text-red-600! dark:text-red-400!') + '</div>' +
          (cat ? '' : '<div class="mt-2.5 space-y-2">' +
            '<div class="grid grid-cols-2 gap-2 text-xs text-zinc-500"><label class="min-w-0">Desde<input type="time" data-b="gw.' + g.id + '.from" value="' + esc(gw ? gw.from : '') + '" class="field mt-1 px-2!"></label>' +
              '<label class="min-w-0">Hasta<input type="time" data-b="gw.' + g.id + '.to" value="' + esc(gw ? gw.to : '') + '" class="field mt-1 px-2!"></label></div>' +
            '<div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">' + dayChips('grp-day', gw ? gw.days : [], a) + '<span class="text-xs text-zinc-500">' + (gw && gw.days.length ? '' : 'Ninguno = todos los días') + '</span></div></div>') +
        '</li>';
      }).join('');
      return '<section class="rounded-2xl bg-white p-4 ring-1 ring-zinc-200 sm:p-5 dark:bg-zinc-900 dark:ring-zinc-800">' +
        '<h3 class="flex items-center gap-2 text-sm font-semibold">' + ic(cat ? 'layers' : 'clock', 'size-4 text-indigo-500') + w.groups + ' <span class="font-normal text-zinc-400">(opcional)</span></h3>' +
        '<p class="mt-0.5 text-xs text-zinc-500">' + w.groupsHint + '</p>' +
        (rows ? '<ul class="mt-4 space-y-2.5">' + rows + '</ul>' : '') +
        '<div class="mt-3 flex flex-wrap gap-2">' + (m.groups.length < 8 ? '<button type="button" data-act="grp-add" class="btn btn-secondary btn-sm">' + ic('plus') + w.addGroup + '</button>' : '') +
          (!m.groups.length && !cat ? '<button type="button" data-act="grp-preset" class="btn btn-ghost btn-sm">' + ic('clock') + 'Crear Desayuno, Comida y Cena</button>' : '') + '</div>' +
        (!cat && m.groups.length ? '<p class="hint">Hora de Torreón. Si un turno termina después de medianoche (p. ej. 20:00 a 02:00) también funciona. Sin horario, el turno se ve siempre.</p>' : '') +
      '</section>';
    }
    // Horario de una sección: solo aparece en el menú en esos días y horas (p. ej. Desayunos de 7:00 a 12:00)
    function whenHtml(s) {
      var ids = 'data-sid="' + s.id + '"', w = s.when;
      return '<div class="rounded-xl bg-white p-3 ring-1 ring-zinc-200 dark:bg-zinc-900 dark:ring-zinc-800">' +
        '<div class="flex items-center gap-3"><span class="text-zinc-400">' + ic('clock') + '</span><span class="min-w-0 flex-1"><span class="block text-sm font-medium">Horario anterior de la sección</span>' +
          '<span class="block text-xs text-zinc-500">Ahora los horarios van en «Turnos del menú». Apágalo para que la sección se vea siempre, o crea turnos.</span></span>' +
          '<button type="button" role="switch" aria-checked="' + !!w + '" data-act="sec-when" ' + ids + ' aria-label="Horario de la sección" class="relative h-6 w-10 shrink-0 rounded-full transition ' + (w ? 'bg-indigo-600' : 'bg-zinc-300 dark:bg-zinc-700') + '"><span class="absolute top-0.5 size-5 rounded-full bg-white shadow transition-all ' + (w ? 'left-[18px]' : 'left-0.5') + '"></span></button></div>' +
        (w ? '<div class="mt-3 space-y-2.5 border-t border-zinc-100 pt-3 dark:border-zinc-800">' +
          '<div class="flex flex-wrap items-center gap-x-3 gap-y-1.5">' + dayChips('sec-day', w.days, ids) + '<span class="text-xs text-zinc-500">' + (w.days.length ? '' : 'Ninguno = todos los días') + '</span></div>' +
          '<div class="grid grid-cols-2 gap-2 text-xs text-zinc-500"><label class="min-w-0">Desde<input type="time" data-b="w.' + s.id + '.from" value="' + esc(w.from) + '" class="field mt-1 px-2!"></label>' +
          '<label class="min-w-0">Hasta<input type="time" data-b="w.' + s.id + '.to" value="' + esc(w.to) + '" class="field mt-1 px-2!"></label></div>' +
          '<p class="text-xs text-zinc-500">Hora de Torreón. Si termina después de medianoche (p. ej. 20:00 a 02:00) también funciona.</p></div>' : '') +
      '</div>';
    }

    // Descripción del platillo con el botón «Escribir con IA»
    function descField(s, it, k) {
      if (!opts.describeUrl) return field(k + 'description', 'Descripción', it.description, { area: true, max: 400, opt: true, ph: W().desc });
      var busy = descBusy === it.id, ids = 'data-sid="' + s.id + '" data-iid="' + it.id + '"', msg = descMsg[it.id];
      return '<div><div class="mb-1.5 flex items-end justify-between gap-2"><label class="field-label mb-0!" for="me_' + (k + 'description').replace(/[^a-z0-9]/gi, '_') + '">Descripción <span class="font-normal text-zinc-400">(opcional)</span></label>' +
        '<button type="button" data-act="describe" ' + ids + (busy || descBusy ? ' disabled' : '') + ' class="inline-flex items-center gap-1.5 rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700 ring-1 ring-indigo-600/15 transition hover:bg-indigo-100 disabled:opacity-60 dark:bg-indigo-950/40 dark:text-indigo-300 dark:ring-indigo-400/20">' +
          (busy ? '<span class="size-3.5 animate-spin rounded-full border-2 border-indigo-200 border-t-indigo-600 dark:border-indigo-800 dark:border-t-indigo-300" aria-hidden="true"></span>Escribiendo…' : ic('sparkles', 'size-3.5') + (it.description ? 'Mejorar con IA' : 'Escribir con IA')) + '</button></div>' +
        field(k + 'description', '', it.description, { area: true, max: 400, ph: W().desc }).replace(/<\/div>$/, '') +
        (msg ? '<p class="hint ' + (msg.err ? 'text-red-600! dark:text-red-400!' : '') + '" role="status">' + esc(msg.text) + '</p>' : '') + '</div></div>';
    }
    async function describe(s, it) {
      if (descBusy) return;
      if ((it.name || '').trim().length < 2) { descMsg[it.id] = { err: true, text: 'Escribe primero el nombre del ' + W().item + '.' }; render(); return; }
      descBusy = it.id; delete descMsg[it.id]; render();
      try {
        var r = await fetch(opts.describeUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify({ name: it.name, section: s.name, business: m.name, description: it.description, mode: m.mode }) });
        var data = await r.json().catch(function () { return {}; });
        if (r.status === 401) throw new Error('Tu sesión terminó. Recarga la página y vuelve a entrar.');
        if (!r.ok || !data.description) throw new Error(data.error || 'No se pudo escribir la descripción. Intenta de nuevo.');
        it.description = data.description; touch();
        descMsg[it.id] = { text: 'Escrita con IA: revisa que coincida con tu ' + W().item + ' y cámbiala si hace falta. Se publica al tocar «' + W().save + '».' };
      } catch (x) {
        descMsg[it.id] = { err: true, text: x.message || 'No se pudo escribir la descripción. Intenta de nuevo.' };
      } finally {
        descBusy = null; render();
      }
    }
    function itemRow(s, it, i) {
      var open = openItem === it.id, p = it.variants.length ? (it.variants.length > 1 ? 'Desde ' + money(Math.min.apply(null, it.variants.map(function (v) { return num(v.price) || 0; })), m.currency) : money(it.variants[0].price, m.currency)) : money(it.price, m.currency);
      var ids = 'data-sid="' + s.id + '" data-iid="' + it.id + '"';
      var head = '<div class="flex items-center gap-2 p-2 pr-1.5">' +
        '<span class="grid size-11 shrink-0 place-items-center overflow-hidden rounded-lg bg-zinc-100 text-zinc-400 dark:bg-zinc-800">' + (it.photo ? '<img src="' + esc(photoSrc(it.photo)) + '" alt="" class="size-full object-cover">' : ic(W().icon, 'size-5')) + '</span>' +
        '<button type="button" data-act="toggle-item" ' + ids + ' class="min-w-0 flex-1 text-left">' +
          '<span data-sum-name="' + it.id + '" class="block truncate text-sm font-medium ' + (it.name ? '' : 'text-zinc-400') + '">' + esc(it.name || W().Item + ' sin nombre') + '</span>' +
          '<span class="flex items-center gap-2 text-xs text-zinc-500"><span data-sum-price="' + it.id + '">' + esc(p || 'Sin precio') + '</span>' + (it.available ? '' : '<span class="badge badge-zinc text-red-600!">' + W().soldOut + '</span>') + '</span></button>' +
        '<button type="button" role="switch" aria-checked="' + it.available + '" data-act="avail" ' + ids + ' title="' + (it.available ? W().availOn : W().availOff) + '" class="relative h-6 w-10 shrink-0 rounded-full transition ' + (it.available ? 'bg-emerald-500' : 'bg-zinc-300 dark:bg-zinc-700') + '"><span class="absolute top-0.5 size-5 rounded-full bg-white shadow transition-all ' + (it.available ? 'left-[18px]' : 'left-0.5') + '"></span><span class="sr-only">Disponible</span></button>' +
        '<span class="hidden sm:contents">' + iconBtn('item-up', 'up', 'Subir', ids + (i === 0 ? ' disabled' : ''), 'disabled:opacity-30') + iconBtn('item-down', 'down', 'Bajar', ids + (i === s.items.length - 1 ? ' disabled' : ''), 'disabled:opacity-30') + '</span>' +
        iconBtn('toggle-item', open ? 'check' : 'pencil', open ? 'Listo' : 'Editar', ids) +
      '</div>';
      if (!open) return '<li class="rounded-xl bg-white ring-1 ring-zinc-200 dark:bg-zinc-900 dark:ring-zinc-800">' + head + '</li>';
      var k = 'i.' + s.id + '.' + it.id + '.';
      var body = '<div class="space-y-4 border-t border-zinc-100 p-3 sm:p-4 dark:border-zinc-800">' +
        '<div class="flex gap-4">' + photoSlot('item:' + s.id + ':' + it.id, it.photo, 'size-24 rounded-xl') +
          '<div class="min-w-0 flex-1 space-y-3">' + field(k + 'name', 'Nombre', it.name, { max: 80, ph: W().ph }) +
          (it.variants.length ? '' : field(k + 'price', 'Precio', it.price, { mode: 'decimal', max: 12, ph: '95', cls: 'max-w-40' })) + '</div></div>' +
        (it.photo ? '<button type="button" data-act="rmphoto" data-slot="item:' + s.id + ':' + it.id + '" class="-mt-2 text-xs font-medium text-red-600 hover:underline dark:text-red-400">Quitar foto</button>' : '') +
        descField(s, it, k) +
        '<div><span class="field-label">Tamaños o variantes <span class="font-normal text-zinc-400">(opcional)</span></span>' +
          (it.variants.length ? '<ul class="space-y-2">' + it.variants.map(function (v, vi) {
            var vk = 'v.' + s.id + '.' + it.id + '.' + vi + '.';
            return '<li class="flex items-center gap-2"><input data-b="' + vk + 'label" value="' + esc(v.label) + '" maxlength="30" placeholder="' + W().varPh + '" class="field min-w-0 flex-1"><input data-b="' + vk + 'price" value="' + esc(v.price) + '" maxlength="12" inputmode="decimal" placeholder="Precio" class="field w-24! shrink-0 sm:w-28!">' +
              iconBtn('var-del', 'x', 'Quitar variante', ids + ' data-vi="' + vi + '"') + '</li>';
          }).join('') + '</ul>' : '<p class="hint mt-0! mb-2">' + W().vars + ' Si agregas variantes, se muestran en lugar del precio.</p>') +
          (it.variants.length < 6 ? '<button type="button" data-act="var-add" ' + ids + ' class="btn btn-ghost btn-sm mt-1.5">' + ic('plus') + 'Agregar variante</button>' : '') + '</div>' +
        '<div><span class="field-label">Etiquetas</span><div class="flex flex-wrap gap-1.5">' + (m.mode === 'catalogo' ? TAGS_CAT : TAGS).map(function (t) {
          var on = it.tags.indexOf(t[0]) >= 0;
          return '<button type="button" data-act="tag" ' + ids + ' data-tag="' + t[0] + '" aria-pressed="' + on + '" class="rounded-full px-3 py-1.5 text-xs font-medium ring-1 transition ' + (on ? 'bg-indigo-600 text-white ring-indigo-600' : 'bg-white text-zinc-600 ring-zinc-200 hover:ring-zinc-300 dark:bg-zinc-900 dark:text-zinc-300 dark:ring-zinc-700') + '">' + t[1] + '</button>';
        }).join('') + '</div></div>' +
        '<div class="flex flex-wrap items-center gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">' +
          '<span class="contents sm:hidden">' + iconBtn('item-up', 'up', 'Subir', ids + (i === 0 ? ' disabled' : ''), 'disabled:opacity-30') + iconBtn('item-down', 'down', 'Bajar', ids + (i === s.items.length - 1 ? ' disabled' : ''), 'disabled:opacity-30') + '</span>' +
          '<button type="button" data-act="item-dup" ' + ids + ' class="btn btn-ghost btn-sm">' + ic('copy') + 'Duplicar</button>' +
          '<button type="button" data-act="item-del" ' + ids + ' class="btn btn-danger btn-sm">' + ic('trash') + 'Eliminar</button>' +
          '<button type="button" data-act="toggle-item" ' + ids + ' class="btn btn-secondary btn-sm ml-auto">' + ic('check') + 'Listo</button>' +
        '</div></div>';
      return '<li class="rounded-xl bg-white shadow-sm ring-2 ring-indigo-500/60 dark:bg-zinc-900">' + head + body + '</li>';
    }

    var MARKS0 = new RegExp('[' + String.fromCharCode(0x300) + '-' + String.fromCharCode(0x36f) + ']', 'g');
    function fnorm(s) { return String(s || '').normalize('NFD').replace(MARKS0, '').toLowerCase(); }
    function sectionHtml(s, i) {
      var shown = filterQ ? s.items.filter(function (it) { return fnorm(it.name + ' ' + it.description).indexOf(fnorm(filterQ)) >= 0; }) : s.items;
      if (filterQ && !shown.length) return '';
      var c = !filterQ && collapsed[s.id], ids = 'data-sid="' + s.id + '"', sib = sameGroup(s), first = sib[0] === s, last = sib[sib.length - 1] === s, w = W();
      var pick = m.groups.length ? '<label class="flex items-center gap-2 text-xs text-zinc-500"><span class="shrink-0">' + w.Group + ':</span><select data-b="s.' + s.id + '.group" class="field py-1.5! text-sm!">' +
        m.groups.map(function (g) { return '<option value="' + g.id + '"' + (s.group === g.id ? ' selected' : '') + '>' + esc(g.name || ('(' + w.group + ' sin nombre)')) + '</option>'; }).join('') +
        '<option value=""' + (s.group ? '' : ' selected') + '>' + w.noGroup + '</option></select></label>' : '';
      return '<section class="rounded-2xl bg-zinc-50 ring-1 ring-zinc-200 dark:bg-zinc-800/40 dark:ring-zinc-800">' +
        '<div class="flex items-center gap-1 p-2 sm:p-3">' +
          iconBtn('toggle-sec', c ? 'down' : 'up', c ? 'Mostrar ' + w.items : 'Ocultar ' + w.items, ids) +
          '<input data-b="s.' + s.id + '.name" value="' + esc(s.name) + '" maxlength="60" placeholder="' + W().secPh + '" aria-label="Nombre de la sección" class="field min-w-0 flex-1 font-semibold">' +
          '<span class="hidden shrink-0 px-1 text-xs text-zinc-500 sm:inline">' + s.items.length + '</span>' +
          iconBtn('sec-up', 'up', 'Subir sección', ids + (first ? ' disabled' : ''), 'disabled:opacity-30 hidden sm:inline-flex') +
          iconBtn('sec-down', 'down', 'Bajar sección', ids + (last ? ' disabled' : ''), 'disabled:opacity-30 hidden sm:inline-flex') +
          iconBtn('sec-del', 'trash', 'Eliminar sección', ids, 'text-red-600! dark:text-red-400!') +
        '</div>' +
        (c ? '' : '<div class="space-y-3 px-2 pb-3 sm:px-3">' +
          pick +
          '<input data-b="s.' + s.id + '.description" value="' + esc(s.description) + '" maxlength="200" placeholder="Descripción de la sección (opcional)" aria-label="Descripción de la sección" class="field text-sm!">' +
          (m.mode !== 'catalogo' && !m.groups.length && s.when ? whenHtml(s) : '') +
          (shown.length ? '<ul class="space-y-2">' + shown.map(function (it) { return itemRow(s, it, s.items.indexOf(it)); }).join('') + '</ul>' : '<p class="py-2 text-center text-sm text-zinc-500">Esta sección todavía no tiene ' + w.items + '.</p>') +
          '<div class="flex flex-wrap gap-2"><button type="button" data-act="item-add" ' + ids + ' class="btn btn-secondary btn-sm">' + ic('plus') + 'Agregar ' + W().item + '</button>' +
          '<span class="contents sm:hidden">' + iconBtn('sec-up', 'up', 'Subir sección', ids + (first ? ' disabled' : ''), 'disabled:opacity-30 ml-auto') + iconBtn('sec-down', 'down', 'Bajar sección', ids + (last ? ' disabled' : ''), 'disabled:opacity-30') + '</span></div>' +
        '</div>') +
      '</section>';
    }

    function barHtml() {
      var status = saving ? 'Guardando…' : note && !dirty && !error ? '<span class="inline-flex items-center gap-1.5 text-emerald-600 dark:text-emerald-400">' + ic('check') + esc(note) + '</span>' : error ? '<span class="text-red-600 dark:text-red-400">' + ic('alert', 'size-4 inline -mt-0.5') + ' ' + esc(error) + '</span>' : dirty ? '<span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full bg-amber-500"></span>Cambios sin guardar</span>' : savedAt ? '<span class="inline-flex items-center gap-1.5 text-emerald-600 dark:text-emerald-400">' + ic('check') + 'Guardado: el código ya muestra el ' + W().the + '</span>' : '<span class="text-zinc-500">' + count() + ' ' + (count() === 1 ? W().item : W().items) + ' en ' + m.sections.length + ' secci' + (m.sections.length === 1 ? 'ón' : 'ones') + '</span>';
      return '<div class="min-w-0 flex-1 text-sm" data-status>' + status + '</div>' +
        (opts.viewUrl ? '<a href="' + esc(opts.viewUrl) + '" target="_blank" rel="noopener" class="btn btn-ghost shrink-0">' + ic('eye') + '<span class="hidden sm:inline">' + W().view + '</span></a>' : '') +
        '<button type="button" data-act="save" class="btn btn-primary shrink-0" ' + (saving ? 'disabled' : '') + '>' + ic('check') + W().save + '</button>';
    }
    function paintBar() {
      var html = barHtml();
      if (bar) { bar.innerHTML = html; return; }
      var b = root.querySelector('[data-me-bar]'); if (b) b.innerHTML = html;
    }

    // ---------- Excel ----------
    function excelHtml() {
      var n = count();
      var box = '<div class="mb-3 flex flex-col gap-3 rounded-2xl bg-emerald-50 p-4 ring-1 ring-emerald-600/15 sm:flex-row sm:items-center dark:bg-emerald-950/30 dark:ring-emerald-400/20">' +
        '<div class="min-w-0 flex-1"><p class="text-sm font-semibold text-emerald-900 dark:text-emerald-200">Llénalo con Excel</p>' +
        '<p class="mt-0.5 text-xs text-emerald-800/80 dark:text-emerald-300/80">' + (n ? 'Descarga tu ' + W().the + ' en Excel, cámbialo y vuelve a subirlo.' : 'Descarga la plantilla, escribe tus ' + W().items + ' y súbela.') + ' Las fotos se agregan aquí después.</p>' +
        (excelMsg ? '<p class="mt-2 flex gap-1.5 text-xs font-medium text-red-600 dark:text-red-400">' + ic('alert', 'size-4 shrink-0') + esc(excelMsg) + '</p>' : '') + '</div>' +
        '<div class="flex flex-wrap gap-2 sm:shrink-0"><button type="button" data-act="excel-dl" class="btn btn-secondary btn-sm flex-auto">' + ic('down') + (n ? 'Descargar mi ' + W().the : 'Descargar plantilla') + '</button>' +
        '<label class="btn btn-primary btn-sm flex-auto cursor-pointer ' + (excelBusy ? 'pointer-events-none opacity-60' : '') + '">' + ic('up') + (excelBusy ? 'Leyendo…' : 'Subir Excel') +
        '<input type="file" data-excel accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv" class="sr-only"></label></div></div>';
      if (!pending) return box;
      var p = pending, w = p.warnings, fromPhoto = p.source === 'photo';
      var total = p.count + ' ' + (p.count === 1 ? W().item : W().items) + ' en ' + p.sections.length + ' secci' + (p.sections.length === 1 ? 'ón' : 'ones');
      return box + '<div class="mb-3 rounded-2xl bg-white p-4 shadow-sm ring-2 ring-indigo-500/60 dark:bg-zinc-900">' +
        '<p class="flex items-center gap-2 text-sm font-semibold"><span class="text-emerald-600">' + ic('check') + '</span>' + (fromPhoto ? 'Esto salió de ' + esc(p.file) + ': ' : '«' + esc(p.file) + '»: ') + total + '</p>' +
        (fromPhoto ? draftHtml(p) :
        '<ul class="mt-2 grid gap-x-4 gap-y-0.5 text-xs text-zinc-600 sm:grid-cols-2 dark:text-zinc-400">' + p.sections.slice(0, 12).map(function (s) { return '<li class="truncate">· ' + esc(s.name) + ' — ' + s.items.length + '</li>'; }).join('') + (p.sections.length > 12 ? '<li>· y ' + (p.sections.length - 12) + ' más</li>' : '') + '</ul>') +
        (w.length ? '<div class="mt-3 rounded-lg bg-amber-50 px-3 py-2.5 text-xs text-amber-800 ring-1 ring-amber-600/15 dark:bg-amber-950/50 dark:text-amber-300"><p class="font-semibold">Revisa ' + (w.length === 1 ? 'este aviso' : 'estos ' + w.length + ' avisos') + ':</p><ul class="mt-1 space-y-0.5">' +
          w.slice(0, 10).map(function (t) { return '<li>' + esc(t) + '</li>'; }).join('') + (w.length > 10 ? '<li>…y ' + (w.length - 10) + ' más.</li>' : '') + '</ul></div>' : '') +
        '<div class="mt-4 flex flex-wrap gap-2">' +
          '<button type="button" data-act="import-replace" class="btn btn-primary btn-sm">' + ic('check') + (n ? 'Reemplazar mis ' + W().items : 'Cargar ' + W().items) + '</button>' +
          (n ? '<button type="button" data-act="import-append" class="btn btn-secondary btn-sm">' + ic('plus') + 'Agregar a lo que ya tengo</button>' : '') +
          '<button type="button" data-act="import-cancel" class="btn btn-ghost btn-sm">Cancelar</button></div>' +
        '<p class="hint">' + (fromPhoto ? 'La lectura de la foto puede equivocarse: revisa nombres y precios antes de guardar. ' : '') + 'Si un ' + W().item + ' se llama igual que uno que ya tenía foto, la foto se conserva. Nada se publica hasta que toques «' + W().save + '».</p></div>';
    }

    // ---------- menú desde foto ----------
    function photoBoxHtml() {
      if (!opts.fromPhotoUrl) return '';
      var box = 'mb-3 flex gap-3 rounded-2xl bg-indigo-50 p-4 ring-1 ring-indigo-600/15 dark:bg-indigo-950/30 dark:ring-indigo-400/20';
      if (photoBusy) {
        return '<div class="' + box + ' items-center" role="status" aria-live="polite">' +
          '<span class="size-5 shrink-0 animate-spin rounded-full border-2 border-indigo-200 border-t-indigo-600 dark:border-indigo-800 dark:border-t-indigo-300" aria-hidden="true"></span>' +
          '<div class="min-w-0 flex-1"><p data-photo-step class="text-sm font-semibold text-indigo-900 dark:text-indigo-200">' + esc(photoStep) + '</p>' +
          '<p class="mt-0.5 text-xs text-indigo-800/80 dark:text-indigo-300/80">Puede tardar hasta un minuto. Nada cambia en tu ' + W().the + ' hasta que lo revises.</p></div>' +
          '<button type="button" data-act="photo-cancel" class="btn btn-secondary btn-sm shrink-0">' + ic('x') + 'Cancelar</button></div>';
      }
      return '<div class="' + box + ' flex-col sm:flex-row sm:items-center">' +
        '<div class="min-w-0 flex-1"><p class="text-sm font-semibold text-indigo-900 dark:text-indigo-200">Cargar desde foto</p>' +
        '<p class="mt-0.5 text-xs text-indigo-800/80 dark:text-indigo-300/80">Toma una foto de tu ' + W().the + ' impreso (o elige hasta ' + MAX_MENU_PHOTOS + ' si tiene varias hojas) y armamos las secciones, ' + W().items + ' y precios para que los revises.</p>' +
        (photoMsg ? '<p class="mt-2 flex gap-1.5 text-xs font-medium text-red-600 dark:text-red-400">' + ic('alert', 'size-4 shrink-0') + esc(photoMsg) + '</p>' : '') + '</div>' +
        '<label class="btn btn-primary btn-sm cursor-pointer sm:shrink-0">' + ic('photo') + 'Cargar desde foto' +
        '<input type="file" data-menu-photos multiple accept="image/png,image/jpeg,image/webp" class="sr-only"></label></div>';
    }
    // Vista previa del borrador: secciones con sus platillos y precios
    function draftHtml(p) {
      var priceOf = function (it) {
        if (it.variants.length) return it.variants.map(function (v) { return v.label + ' ' + money(v.price, m.currency); }).join(' · ');
        return money(it.price, m.currency) || 'Sin precio';
      };
      return '<div class="mt-3 max-h-80 space-y-3 overflow-y-auto rounded-xl bg-zinc-50 p-3 ring-1 ring-zinc-200 dark:bg-zinc-800/40 dark:ring-zinc-700">' + p.sections.map(function (s) {
        return '<div><p class="text-xs font-semibold text-zinc-800 dark:text-zinc-100">' + esc(s.name) + (s.group ? ' <span class="font-normal text-zinc-500">· ' + esc(s.group) + '</span>' : '') + '</p>' +
          '<ul class="mt-1 divide-y divide-zinc-200 dark:divide-zinc-700">' + s.items.map(function (it) {
            var noPrice = !it.variants.length && num(it.price) == null;
            return '<li class="flex items-start justify-between gap-3 py-1.5 text-xs"><span class="min-w-0"><span class="block font-medium text-zinc-700 dark:text-zinc-200">' + esc(it.name) + '</span>' +
              (it.description ? '<span class="block text-zinc-500">' + esc(it.description) + '</span>' : '') + '</span>' +
              '<span class="shrink-0 text-right tabular-nums ' + (noPrice ? 'text-amber-600 dark:text-amber-400' : 'text-zinc-700 dark:text-zinc-200') + '">' + esc(priceOf(it)) + '</span></li>';
          }).join('') + '</ul></div>';
      }).join('') + '</div>';
    }
    // Convierte la respuesta del servidor en el mismo «pendiente» que usa la importación de Excel
    function draftFromPhotos(data, n) {
      var d = (data && (data.menu || data.draft)) || data || {}, tagList = (m.mode === 'catalogo' ? TAGS_CAT : TAGS).map(function (t) { return t[0]; });
      var str = function (v) { return v == null ? '' : String(v).trim(); };
      var sections = (Array.isArray(d.sections) ? d.sections : []).map(function (s) {
        var items = (Array.isArray(s.items) ? s.items : []).map(function (it) {
          var variants = (Array.isArray(it.variants) ? it.variants : []).map(function (v) { return { label: str(v.label), price: str(v.price) }; }).filter(function (v) { return v.label || v.price; });
          return { name: str(it.name), description: str(it.description), price: variants.length ? '' : str(it.price), variants: variants,
            tags: (Array.isArray(it.tags) ? it.tags : []).filter(function (t) { return tagList.indexOf(t) >= 0; }), available: it.available !== false };
        }).filter(function (it) { return it.name; });
        return { name: str(s.name) || W().defSec, description: str(s.description), group: str(s.group), items: items };
      }).filter(function (s) { return s.items.length; });
      var count = sections.reduce(function (k, s) { return k + s.items.length; }, 0);
      if (!count) throw new Error('No encontramos ' + W().items + ' en la foto. Prueba con una foto más cerca, derecha y con buena luz.');
      return { source: 'photo', file: n === 1 ? 'tu foto' : 'tus ' + n + ' fotos', sections: sections, count: count,
        warnings: (Array.isArray(data && data.warnings) ? data.warnings : []).map(String) };
    }
    function setPhotoStep(txt) { photoStep = txt; var el = root.querySelector('[data-photo-step]'); if (el) el.textContent = txt; }
    async function fromPhotos(files) {
      if (!files.length || photoBusy) return;
      if (files.length > MAX_MENU_PHOTOS) { photoMsg = 'Elige hasta ' + MAX_MENU_PHOTOS + ' fotos a la vez.'; render(); return; }
      var ctrl = new AbortController(), timer = null, n = files.length;
      photoAbort = ctrl; photoBusy = true; photoMsg = ''; pending = null;
      photoStep = n === 1 ? 'Preparando la foto…' : 'Preparando ' + n + ' fotos…'; render();
      try {
        var fd = new FormData();
        for (var i = 0; i < n; i++) {
          var blob = await shrink(files[i], 2000);   // más grande que las fotos de platillos: el texto tiene que leerse
          if (ctrl.signal.aborted) return;
          fd.append('photos[]', new File([blob], 'hoja-' + (i + 1) + '.jpg', { type: 'image/jpeg' }));
        }
        fd.append('mode', m.mode);
        var t0 = Date.now(), reading = 'Leyendo tu ' + W().the + '…';
        setPhotoStep(reading);
        timer = setInterval(function () { setPhotoStep(reading + ' ' + Math.round((Date.now() - t0) / 1000) + ' s'); }, 1000);
        var r = await fetch(opts.fromPhotoUrl, { method: 'POST', body: fd, credentials: 'same-origin', signal: ctrl.signal });
        var data = await r.json().catch(function () { return {}; });
        if (r.status === 401) throw new Error('Tu sesión terminó. Recarga la página y vuelve a entrar.');
        if (r.status === 413) throw new Error('Las fotos pesan demasiado. Prueba con menos fotos a la vez.');
        if (!r.ok) throw new Error(data.error || 'No se pudo leer la foto. Intenta de nuevo.');
        pending = draftFromPhotos(data, n);
      } catch (x) {
        if (!ctrl.signal.aborted) photoMsg = x.message || 'No se pudo leer la foto. Intenta de nuevo.';
      } finally {
        clearInterval(timer);
        if (photoAbort === ctrl) {
          photoAbort = null; photoBusy = false; render();
          var rev = root.querySelector('[data-act="import-replace"]'); if (rev) rev.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
      }
    }
    var MARKS = new RegExp('[' + String.fromCharCode(0x300) + '-' + String.fromCharCode(0x36f) + ']', 'g');
    function nm(s) { return String(s || '').normalize('NFD').replace(MARKS, '').toLowerCase().trim(); }
    function applyImport(mode) {
      var photos = {};
      m.sections.forEach(function (s) { s.items.forEach(function (it) { if (!it.photo) return; photos[nm(s.name) + '|' + nm(it.name)] = it.photo; if (!photos['|' + nm(it.name)]) photos['|' + nm(it.name)] = it.photo; }); });
      // turnos o categorías del Excel: se usan los que ya existen con ese nombre o se crean
      var gidOf = function (name) {
        if (!name) return '';
        var g = m.groups.filter(function (x) { return nm(x.name) === nm(name); })[0];
        if (!g && m.groups.length < 8) { g = { id: uid(), name: name, when: null }; m.groups.push(g); }
        return g ? g.id : '';
      };
      var secs = pending.sections.map(function (s) {
        return { id: uid(), name: s.name, description: s.description || '', when: null, group: gidOf(s.group), items: s.items.map(function (it) {
          return { id: uid(), name: it.name, description: it.description, price: it.price, variants: it.variants, tags: it.tags, available: it.available,
            photo: photos[nm(s.name) + '|' + nm(it.name)] || photos['|' + nm(it.name)] || null };
        }) };
      });
      if (mode === 'replace') m.sections = secs;
      else secs.forEach(function (ns) {
        var ex = m.sections.filter(function (s) { return nm(s.name) === nm(ns.name) && (s.group || '') === ns.group; })[0];
        if (!ex) { m.sections.push(ns); return; }
        if (!ex.description) ex.description = ns.description;
        if (pending.source !== 'photo') { ex.items = ex.items.concat(ns.items); return; }
        // Desde foto: lo que ya está en el menú se queda (foto, disponibilidad); solo se le completa el precio que le falte
        ns.items.forEach(function (it) {
          var old = ex.items.filter(function (o) { return nm(o.name) === nm(it.name); })[0];
          if (!old) { ex.items.push(it); return; }
          if (old.price == null && !(old.variants || []).length) { old.price = it.price; old.variants = it.variants; }
          if (!old.description) old.description = it.description;
        });
      });
      pending = null; openItem = null; collapsed = {};
    }
    function downloadExcel() {
      var a = document.createElement('a'), url = URL.createObjectURL(window.MenuExcel.write(m));
      a.href = url; a.download = (m.mode === 'catalogo' ? 'catalogo_' : 'menu_') + (nm(m.name).replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '') || 'digital') + '.xlsx';
      document.body.appendChild(a); a.click(); a.remove(); setTimeout(function () { URL.revokeObjectURL(url); }, 4000);
    }

    function addSecBtn(gid, label) {
      return '<button type="button" data-act="sec-add"' + (gid != null ? ' data-gid="' + gid + '"' : '') + ' class="flex w-full items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-zinc-300 py-3.5 text-sm font-medium text-zinc-600 transition hover:border-indigo-400 hover:text-indigo-600 dark:border-zinc-700 dark:text-zinc-300 dark:hover:border-indigo-500">' + ic('plus') + label + '</button>';
    }
    function secsHtml() {
      var w = W(), none = filterQ ? '<p class="rounded-2xl bg-white py-8 text-center text-sm text-zinc-500 ring-1 ring-zinc-200 dark:bg-zinc-900 dark:ring-zinc-800">Ningún ' + w.item + ' coincide con «' + esc(filterQ) + '».</p>' : '';
      if (!m.groups.length) return (m.sections.map(sectionHtml).join('') || none) + (filterQ ? '' : addSecBtn(null, 'Agregar sección'));
      var blocks = m.groups.concat([{ id: '', name: w.noGroup, when: null }]).map(function (g) {
        var list = m.sections.filter(function (s) { return (s.group || '') === g.id; }), inner = list.map(sectionHtml).join('');
        if (filterQ && !inner) return '';
        if (!g.id && !list.length && !filterQ) return '<div class="rounded-2xl border border-dashed border-zinc-200 p-3 dark:border-zinc-800"><p class="px-1 pb-2 text-xs text-zinc-500"><b class="font-semibold text-zinc-700 dark:text-zinc-200">' + w.noGroup + '</b> · ' + w.noGroupHint + '</p>' + addSecBtn('', 'Agregar sección en «' + w.noGroup + '»') + '</div>';
        return '<div class="space-y-3"><div class="flex items-center gap-2 px-1 pt-2"><span class="grid size-7 place-items-center rounded-lg bg-indigo-50 text-indigo-600 dark:bg-indigo-950/60 dark:text-indigo-300">' + ic(g.id ? (m.mode === 'catalogo' ? 'layers' : 'clock') : 'tag', 'size-4') + '</span>' +
          '<h4 class="min-w-0 flex-1 truncate text-[15px] font-semibold">' + esc(g.name || ('(' + w.group + ' sin nombre)')) + (g.when && m.mode !== 'catalogo' ? ' <span class="text-xs font-normal text-zinc-500">· ' + esc(whenTxt(g.when)) + '</span>' : '') + '</h4>' +
          '<span class="text-xs text-zinc-500">' + list.length + ' secc.</span></div>' +
          (!g.id ? '<p class="-mt-2 px-1 text-xs text-zinc-500">' + w.noGroupHint + '</p>' : '') +
          inner + (filterQ ? '' : addSecBtn(g.id, 'Agregar sección en «' + (g.name || w.group) + '»')) + '</div>';
      }).join('');
      return blocks || none;
    }
    function render() {
      var y = window.scrollY;
      root.innerHTML = '<div class="space-y-5">' + generalHtml() + promosHtml() + groupsHtml() +
        '<div><div class="mb-3 flex items-end justify-between gap-3"><div><h3 class="text-sm font-semibold">Secciones y ' + W().items + '</h3><p class="text-xs text-zinc-500">Toca un ' + W().item + ' para editarlo. ' + W().availHint + (opts.availUrl ? ' y se guarda al instante' : '') + '.</p></div></div>' +
        photoBoxHtml() + excelHtml() +
        (count() > 6 ? '<label class="mb-3 flex items-center gap-2 rounded-xl bg-white px-3 ring-1 ring-zinc-200 focus-within:ring-2 focus-within:ring-indigo-500 dark:bg-zinc-900 dark:ring-zinc-800"><span class="text-zinc-400">' + ic('search') + '</span>' +
          '<input type="search" data-filter value="' + esc(filterQ) + '" placeholder="Buscar ' + W().item + ' (para editarlo o marcarlo ' + W().soldOut.toLowerCase() + ')" aria-label="Buscar" class="w-full bg-transparent py-2.5 text-sm outline-none"></label>' : '') +
        '<div class="space-y-3" data-secs>' + secsHtml() + '</div></div>' +
        (bar ? '' : '<div data-me-bar class="sticky bottom-0 z-10 -mx-1 flex items-center gap-2 rounded-2xl bg-white/95 p-3 shadow-lg ring-1 ring-zinc-200 backdrop-blur dark:bg-zinc-900/95 dark:ring-zinc-800"></div>') +
        '</div>';
      paintBar();
      if (!bar) window.scrollTo(0, y);
    }

    // ---------- cambios en los campos ----------
    root.addEventListener('input', function (e) {
      if (e.target.matches('[data-filter]')) { filterQ = e.target.value.trim(); var box = root.querySelector('[data-secs]'); if (box) box.innerHTML = secsHtml(); return; }
      var b = e.target.dataset.b; if (!b) return;
      var p = b.split('.'), v = e.target.value;
      if (p.length === 1) m[b] = v;
      else if (p[0] === 's') { sec(p[1])[p[2]] = v; if (p[2] === 'group') { touch(); render(); return; } }
      else if (p[0] === 'g') grp(p[1])[p[2]] = v;
      else if (p[0] === 'gw') { var g0 = grp(p[1]); if (!g0.when) g0.when = { days: [], from: '', to: '' }; g0.when[p[2]] = v; }
      else if (p[0] === 'i') {
        var it = item(p[1], p[2]); it[p[3]] = v;
        if (p[3] === 'name') { var n = root.querySelector('[data-sum-name="' + it.id + '"]'); if (n) { n.textContent = v || W().Item + ' sin nombre'; n.classList.toggle('text-zinc-400', !v); } }
        if (p[3] === 'price') { var pr = root.querySelector('[data-sum-price="' + it.id + '"]'); if (pr) pr.textContent = money(v, m.currency) || 'Sin precio'; }
      } else if (p[0] === 'v') item(p[1], p[2]).variants[+p[3]][p[4]] = v;
      else if (p[0] === 'p') promo(p[1])[p[2]] = v;
      else if (p[0] === 'w') sec(p[1]).when[p[2]] = v;
      touch();
    });

    // ---------- botones ----------
    root.addEventListener('click', handleClick);
    if (bar) bar.addEventListener('click', handleClick);
    function handleClick(e) {
      var b = e.target.closest('[data-act]'); if (!b || b.disabled) return;
      var a = b.dataset.act, s = b.dataset.sid && sec(b.dataset.sid), it = b.dataset.iid && item(b.dataset.sid, b.dataset.iid);
      var si = s ? m.sections.indexOf(s) : -1, ii = it ? s.items.indexOf(it) : -1, focus = null;
      switch (a) {
        case 'save': return save();
        case 'describe': describe(s, it); return;
        case 'excel-dl': excelMsg = ''; downloadExcel(); return;
        case 'import-cancel': pending = null; render(); return;
        case 'photo-cancel': if (photoAbort) photoAbort.abort(); photoAbort = null; photoBusy = false; photoMsg = ''; render(); return;
        case 'import-replace':
          if (count() && !confirm('Se reemplazarán los ' + count() + ' ' + W().items + ' actuales por los ' + (pending.source === 'photo' ? 'de la foto' : 'del Excel') + '. ¿Continuar?')) return;
          applyImport('replace'); break;
        case 'import-append': applyImport('append'); break;
        case 'set': m[b.dataset.k] = b.dataset.v; break;
        case 'rmphoto': setPhoto(b.dataset.slot, null); break;
        case 'sec-add': { var ns = { id: uid(), name: '', description: '', when: null, group: b.dataset.gid || '', items: [] }; m.sections.push(ns); focus = '[data-b="s.' + ns.id + '.name"]'; break; }
        case 'sec-up': moveSec(s, -1); break;
        case 'sec-down': moveSec(s, 1); break;
        case 'grp-add': { var ng = { id: uid(), name: '', when: null }; m.groups.push(ng); focus = '[data-b="g.' + ng.id + '.name"]'; break; }
        case 'grp-preset':
          m.groups = [{ id: uid(), name: 'Desayuno', when: { days: [], from: '07:00', to: '12:00' } }, { id: uid(), name: 'Comida', when: { days: [], from: '12:00', to: '18:00' } }, { id: uid(), name: 'Cena', when: { days: [], from: '18:00', to: '23:00' } }];
          break;
        case 'grp-up': case 'grp-down': { var gg = grp(b.dataset.gid); move(m.groups, m.groups.indexOf(gg), a === 'grp-up' ? -1 : 1); break; }
        case 'grp-day': { var gd = grp(b.dataset.gid); if (!gd.when) gd.when = { days: [], from: '', to: '' }; toggleDay(gd.when.days, +b.dataset.d); break; }
        case 'grp-del': {
          var gx = grp(b.dataset.gid), used = m.sections.filter(function (x) { return x.group === gx.id; }).length;
          if (!confirm('¿Eliminar ' + (m.mode === 'catalogo' ? 'la categoría' : 'el turno') + ' «' + (gx.name || 'sin nombre') + '»?' + (used ? ' Sus ' + used + ' secciones no se borran: pasan a «' + W().noGroup + '».' : ''))) return;
          m.sections.forEach(function (x) { if (x.group === gx.id) x.group = ''; }); m.groups.splice(m.groups.indexOf(gx), 1); break;
        }
        case 'sec-del':
          if (s.items.length && !confirm('¿Eliminar la sección «' + (s.name || 'sin nombre') + '» y sus ' + s.items.length + ' ' + W().items + '?')) return;
          m.sections.splice(si, 1); break;
        case 'toggle-sec': collapsed[s.id] = !collapsed[s.id]; render(); return;
        case 'item-add': { var ni = { id: uid(), name: '', description: '', price: '', variants: [], tags: [], available: true, photo: null }; s.items.push(ni); openItem = ni.id; collapsed[s.id] = false; focus = '[data-b="i.' + s.id + '.' + ni.id + '.name"]'; break; }
        case 'toggle-item': openItem = openItem === it.id ? null : it.id; render(); return;
        case 'item-up': move(s.items, ii, -1); break;
        case 'item-down': move(s.items, ii, 1); break;
        case 'item-dup': { var copy = JSON.parse(JSON.stringify(it)); copy.id = uid(); copy.name = it.name ? it.name + ' (copia)' : ''; s.items.splice(ii + 1, 0, copy); openItem = copy.id; focus = '[data-b="i.' + s.id + '.' + copy.id + '.name"]'; break; }
        case 'item-del':
          if (!confirm('¿Eliminar «' + (it.name || 'este ' + W().item) + '»?')) return;
          s.items.splice(ii, 1); if (openItem === it.id) openItem = null; break;
        case 'avail':
          it.available = !it.available;
          if (opts.availUrl && saved[it.id]) { quickAvail(it); render(); return; }   // ya está publicado: se guarda solo este cambio
          break;
        case 'promo-add': { var np = { id: uid(), title: '', text: '', price: '', days: [], photo: null }; m.promos.push(np); focus = '[data-b="p.' + np.id + '.title"]'; break; }
        case 'promo-del': { var pr = promo(b.dataset.pid); if (pr.title && !confirm('¿Eliminar la ' + W().promo + ' «' + pr.title + '»?')) return; m.promos.splice(m.promos.indexOf(pr), 1); break; }
        case 'promo-day': toggleDay(promo(b.dataset.pid).days, +b.dataset.d); break;
        case 'sec-when': s.when = s.when ? null : { days: [], from: '', to: '' }; if (s.when) focus = '[data-b="w.' + s.id + '.from"]'; break;
        case 'sec-day': toggleDay(s.when.days, +b.dataset.d); break;
        case 'tag': { var t = b.dataset.tag, k = it.tags.indexOf(t); if (k >= 0) it.tags.splice(k, 1); else it.tags.push(t); break; }
        case 'var-add':
          if (!it.variants.length) it.variants.push({ label: '', price: it.price || '' });
          it.variants.push({ label: '', price: '' }); it.price = '';
          focus = '[data-b="v.' + s.id + '.' + it.id + '.' + (it.variants.length - 1) + '.label"]'; break;
        case 'var-del': it.variants.splice(+b.dataset.vi, 1); if (it.variants.length === 1) { it.price = it.variants[0].price; it.variants = []; } break;
        default: return;
      }
      touch(); render();
      if (focus) { var f = root.querySelector(focus); if (f) { f.focus(); f.scrollIntoView({ block: 'center', behavior: 'smooth' }); } }
    }

    // ---------- fotos ----------
    function setPhoto(slot, id) {
      if (slot === 'logo' || slot === 'cover') m[slot] = id;
      else if (slot.indexOf('promo:') === 0) { var pr = promo(slot.slice(6)); if (pr) pr.photo = id; }
      else { var p = slot.split(':'), it = item(p[1], p[2]); if (it) it.photo = id; }
    }
    root.addEventListener('change', async function (e) {
      if (e.target.matches('[data-menu-photos]')) { var pf = Array.prototype.slice.call(e.target.files || []); e.target.value = ''; fromPhotos(pf); return; }
      if (e.target.matches('[data-excel]')) {
        var xf = e.target.files[0]; if (!xf) return;
        if (photoBusy) return;
        excelBusy = true; excelMsg = ''; pending = null; render();
        try { var res = await window.MenuExcel.read(xf); res.file = xf.name; pending = res; }
        catch (x) { excelMsg = x.message || 'No se pudo leer el archivo.'; }
        excelBusy = false; render();
        var box = root.querySelector('[data-act="import-replace"]'); if (box) box.scrollIntoView({ block: 'center', behavior: 'smooth' });
        return;
      }
      var slot = e.target.dataset.photo; if (!slot) return;
      var file = e.target.files[0]; if (!file) return;
      busy[slot] = true; render();
      try {
        var blob = await shrink(file, slot === 'cover' ? 1400 : slot === 'logo' ? 400 : 900);
        var fd = new FormData(); fd.append('photo', new File([blob], 'foto.jpg', { type: 'image/jpeg' }));
        var r = await fetch(opts.photoUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        var data = await r.json().catch(function () { return {}; });
        if (!r.ok) throw new Error(data.error || 'No se pudo subir la imagen');
        setPhoto(slot, data.id); error = ''; touch();
      } catch (x) { error = x.message; }
      delete busy[slot]; render();
    });

    // ---------- guardar ----------
    function check() {
      if (!m.name.trim()) return ['Escribe el nombre del negocio.', '[data-b="name"]'];
      for (var pi = 0; pi < m.promos.length; pi++) {
        var pr = m.promos[pi];
        if (!pr.title.trim()) return ['Hay una ' + W().promo + ' sin título.', '[data-b="p.' + pr.id + '.title"]'];
        if (pr.price !== '' && num(pr.price) == null) return ['El precio de la ' + W().promo + ' «' + pr.title + '» no es válido.', '[data-b="p.' + pr.id + '.price"]'];
      }
      for (var gi = 0; gi < m.groups.length; gi++) {
        var g = m.groups[gi], gw = m.mode === 'catalogo' ? null : g.when;
        if (!g.name.trim()) return ['Hay ' + (m.mode === 'catalogo' ? 'una categoría' : 'un turno') + ' sin nombre.', '[data-b="g.' + g.id + '.name"]'];
        if (gw && (!gw.from !== !gw.to)) return ['En el horario de «' + g.name + '» completa la hora de inicio y la de fin.', '[data-b="gw.' + g.id + '.' + (gw.from ? 'to' : 'from') + '"]'];
        if (gw && gw.from && gw.from === gw.to) return ['En el horario de «' + g.name + '» la hora de inicio y la de fin son iguales.', '[data-b="gw.' + g.id + '.to"]'];
      }
      for (var i = 0; i < m.sections.length; i++) {
        var s = m.sections[i];
        if (!s.name.trim()) return ['Hay una sección sin nombre.', '[data-b="s.' + s.id + '.name"]'];
        if (!m.groups.length && s.when && (!s.when.from !== !s.when.to)) { collapsed[s.id] = false; return ['En el horario de «' + s.name + '» completa la hora de inicio y la de fin.', '[data-b="w.' + s.id + '.' + (s.when.from ? 'to' : 'from') + '"]']; }
        if (!m.groups.length && s.when && s.when.from && s.when.from === s.when.to) { collapsed[s.id] = false; return ['En el horario de «' + s.name + '» la hora de inicio y la de fin son iguales.', '[data-b="w.' + s.id + '.to"]']; }
        for (var j = 0; j < s.items.length; j++) {
          var it = s.items[j];
          if (!it.name.trim()) { openItem = it.id; collapsed[s.id] = false; return ['En «' + s.name + '» hay un ' + W().item + ' sin nombre.', '[data-b="i.' + s.id + '.' + it.id + '.name"]']; }
          if (it.price !== '' && num(it.price) == null) { openItem = it.id; collapsed[s.id] = false; return ['El precio de «' + it.name + '» no es válido.', '[data-b="i.' + s.id + '.' + it.id + '.price"]']; }
          for (var k = 0; k < it.variants.length; k++) {
            var v = it.variants[k];
            if (!v.label.trim() || num(v.price) == null) { openItem = it.id; collapsed[s.id] = false; return ['Completa el nombre y el precio de cada variante de «' + it.name + '».', '[data-b="v.' + s.id + '.' + it.id + '.' + k + '.' + (v.label.trim() ? 'price' : 'label') + '"]']; }
          }
        }
      }
      return null;
    }
    async function save() {
      if (saving) return;
      var bad = check();
      if (bad) { error = bad[0]; filterQ = ''; render(); var f = root.querySelector(bad[1]); if (f) { f.focus(); f.scrollIntoView({ block: 'center', behavior: 'smooth' }); } return; }
      saving = true; error = ''; paintBar();
      try {
        m.groups.forEach(function (g) { if (g.when && !g.when.from && !g.when.to && !g.when.days.length) g.when = null; });
        if (m.groups.length) m.sections.forEach(function (x) { x.when = null; });   // con turnos, el horario es del turno
        var r = await fetch(opts.saveUrl, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(m), credentials: 'same-origin' });
        var data = await r.json().catch(function () { return {}; });
        if (r.status === 401) throw new Error('Tu sesión terminó. Recarga la página y vuelve a entrar (copia tus cambios antes).');
        if (!r.ok) throw new Error(data.error || 'No se pudo guardar');
        dirty = false; savedAt = Date.now(); note = ''; markSaved();
        if (opts.onSaved) opts.onSaved(data);
      } catch (x) { error = x.message; }
      saving = false; paintBar();
    }

    // Agotado / disponible al instante (solo ese platillo; lo demás sigue esperando «Guardar menú»)
    async function quickAvail(it) {
      var want = it.available; error = '';
      try {
        var r = await fetch(opts.availUrl, { method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: it.id, available: want }), credentials: 'same-origin' });
        var data = await r.json().catch(function () { return {}; });
        if (r.status === 409) { touch(); return; }   // el servidor todavía no lo tiene: se guarda con «Guardar menú»
        if (r.status === 401) throw new Error('Tu sesión terminó. Recarga la página y vuelve a entrar.');
        if (!r.ok) throw new Error(data.error || 'No se pudo guardar');
        note = '«' + (it.name || W().Item) + '» ' + (want ? 'disponible' : W().soldOut.toLowerCase()) + ' · ya se ve en el ' + W().the;
      } catch (x) { it.available = !want; error = x.message; render(); return; }
      paintBar();
    }

    if (opts.warnUnload) window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    render();
    return { isDirty: function () { return dirty; } };
  }

  window.MenuEditor = { mount: mount };
})();
