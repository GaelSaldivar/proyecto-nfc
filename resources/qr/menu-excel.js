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
