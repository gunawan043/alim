{{--
    Pilih blok sel seperti spreadsheet pada tabel nilai.

    Berlaku untuk tabel `js-tools-table` (Buku Nilai) dan `data-paste-grid`
    (Leger / tab Mapel).

    Cara kerja:
    - Seret dari satu sel input ke sel lain = memilih blok persegi; Shift+Klik
      memperluas blok dari sel jangkar; Klik satu sel membatalkan pilihan.
    - Ctrl/Cmd+C menyalin blok (TSV, siap ditempel ke Excel).
    - Delete/Backspace mengosongkan sel yang bisa diedit; Ctrl/Cmd+Shift+D
      mengisi seluruh blok dengan nilai sel pertama (tarik-isi).
    - Hanya sel berisi input yang dipilih; sel hasil hitung otomatis dan sel
      terkunci dilewati. Setiap aksi tercatat sebagai satu langkah Undo.
--}}
<style>
    /* Latar saja (bukan box-shadow): sel identitas memakai position: sticky. */
    .js-tools-table td.alim-sel,
    table[data-paste-grid] td.alim-sel { background-image: linear-gradient(rgba(var(--bs-primary-rgb), .14), rgba(var(--bs-primary-rgb), .14)); }
    .js-tools-table td.alim-sel-edge,
    table[data-paste-grid] td.alim-sel-edge { outline: 2px solid var(--bs-primary); outline-offset: -2px; }
</style>
<script>
(function () {
    'use strict';

    function cellInput(cell) {
        return cell ? cell.querySelector('input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"])') : null;
    }

    function dataRows(table) {
        return Array.prototype.slice.call(table.querySelectorAll('tbody tr')).filter(function (tr) {
            return tr.querySelector('td');
        });
    }

    function coordOf(cell) {
        var tr = cell.closest('tr');
        var table = cell.closest('table');
        if (!tr || !table) return null;

        var rows = dataRows(table);
        var r = rows.indexOf(tr);

        return r === -1 ? null : { r: r, c: Array.prototype.indexOf.call(tr.children, cell) };
    }

    function inputAt(table, r, c) {
        var rows = dataRows(table);
        if (r < 0 || r >= rows.length) return null;

        return cellInput(rows[r].children[c]);
    }

    function canEdit(inp) {
        return !!inp && !inp.readOnly && !inp.disabled;
    }

    function toast(message) {
        var el = document.createElement('div');
        el.textContent = message;
        el.style.cssText = 'position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:2000;'
            + 'background:#0f172a;color:#fff;padding:10px 16px;border-radius:8px;font-size:13px;'
            + 'box-shadow:0 6px 18px rgba(0,0,0,.2);max-width:90vw;text-align:center;';
        document.body.appendChild(el);
        window.setTimeout(function () { el.remove(); }, 2600);
    }

    function clearHighlight(table) {
        table.querySelectorAll('td.alim-sel, td.alim-sel-edge').forEach(function (td) {
            td.classList.remove('alim-sel', 'alim-sel-edge');
        });
    }

    function paint(table, a, b) {
        clearHighlight(table);

        var r1 = Math.min(a.r, b.r), r2 = Math.max(a.r, b.r);
        var c1 = Math.min(a.c, b.c), c2 = Math.max(a.c, b.c);
        var rows = dataRows(table);

        for (var r = r1; r <= r2; r++) {
            var tr = rows[r];
            if (!tr) continue;

            for (var c = c1; c <= c2; c++) {
                var td = tr.children[c];
                if (!td) continue;

                td.classList.add('alim-sel');
                if (r === r1 || r === r2 || c === c1 || c === c2) td.classList.add('alim-sel-edge');
            }
        }
    }

    // Nilai sel: teks tabel (hasil hitung) atau isi input.
    function cellValue(cell) {
        var inp = cellInput(cell);
        var text = (inp ? inp.value : cell.textContent).replace(/\u00a0/g, ' ').replace(/\s+/g, ' ').trim();

        return text === '—' || text === '---' ? '' : text;
    }

    function matrix(table, a, b) {
        var r1 = Math.min(a.r, b.r), r2 = Math.max(a.r, b.r);
        var c1 = Math.min(a.c, b.c), c2 = Math.max(a.c, b.c);
        var rows = dataRows(table);
        var out = [];

        for (var r = r1; r <= r2; r++) {
            var line = [];
            for (var c = c1; c <= c2; c++) {
                var td = rows[r] && rows[r].children[c];
                line.push(td ? cellValue(td) : '');
            }
            out.push(line);
        }

        return out;
    }

    function copyText(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }

        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.cssText = 'position:fixed;top:-1000px;opacity:0;';
        document.body.appendChild(ta);
        ta.select();

        try { document.execCommand('copy'); } catch (e) {}

        ta.remove();

        return Promise.resolve();
    }

    function fill(table, a, b, source) {
        var r1 = Math.min(a.r, b.r), r2 = Math.max(a.r, b.r);
        var c1 = Math.min(a.c, b.c), c2 = Math.max(a.c, b.c);
        var before = window.AlimGridUndo ? window.AlimGridUndo.snapshot(table) : null;
        var filled = 0, blocked = 0;

        for (var r = r1; r <= r2; r++) {
            for (var c = c1; c <= c2; c++) {
                var inp = inputAt(table, r, c);

                // Sel jangkar (sumber nilai) tidak ikut ditulis.
                if (!inp || (r === a.r && c === a.c)) continue;
                if (!canEdit(inp)) { blocked++; continue; }
                if (inp.value === source) continue;

                inp.value = source;
                inp.dispatchEvent(new Event('input', { bubbles: true }));
                inp.dispatchEvent(new Event('change', { bubbles: true }));
                filled++;
            }
        }

        if (filled > 0 && before && window.AlimGridUndo) window.AlimGridUndo.commitSnapshot(table, before);

        return { filled: filled, blocked: blocked };
    }

    function clear(table, a, b) {
        var r1 = Math.min(a.r, b.r), r2 = Math.max(a.r, b.r);
        var c1 = Math.min(a.c, b.c), c2 = Math.max(a.c, b.c);
        var before = window.AlimGridUndo ? window.AlimGridUndo.snapshot(table) : null;
        var cleared = 0, blocked = 0;

        for (var r = r1; r <= r2; r++) {
            for (var c = c1; c <= c2; c++) {
                var inp = inputAt(table, r, c);
                if (!inp) continue;
                if (!canEdit(inp)) { blocked++; continue; }
                if (inp.value === '') continue;

                inp.value = '';
                inp.dispatchEvent(new Event('input', { bubbles: true }));
                inp.dispatchEvent(new Event('change', { bubbles: true }));
                cleared++;
            }
        }

        if (cleared > 0 && before && window.AlimGridUndo) window.AlimGridUndo.commitSnapshot(table, before);

        return { cleared: cleared, blocked: blocked };
    }

    function selectionOf(table) {
        var sel = table.__alimSel;
        return sel && sel.a && sel.b ? sel : null;
    }

    function initTable(table) {
        if (table.dataset.alimSelReady === '1') return;

        // Hanya tabel nilai (punya sel angka). Tabel presensi/jurnal/riwayat tidak.
        if (!table.querySelector('tbody input[type="number"]')) return;

        table.dataset.alimSelReady = '1';

        var dragging = false;
        var sel = { a: null, b: null };
        table.__alimSel = sel;

        table.addEventListener('mousedown', function (e) {
            if (e.button !== 0) return;

            var input = e.target;
            if (!input || input.tagName !== 'INPUT' || !table.contains(input)) return;

            var td = input.closest('td');
            var c = td ? coordOf(td) : null;
            if (!c) return;

            if (e.shiftKey && sel.a) {
                // Shift+Klik: perluas blok dari sel jangkar.
                e.preventDefault();
                sel.b = c;
                paint(table, sel.a, sel.b);
                var anchor = inputAt(table, sel.a.r, sel.a.c);
                if (anchor) { anchor.focus(); if (anchor.select) anchor.select(); }
                return;
            }

            dragging = true;
            sel.a = c;
            sel.b = c;
            paint(table, sel.a, sel.b);
        });

        table.addEventListener('mouseover', function (e) {
            if (!dragging) return;

            var td = e.target && e.target.closest ? e.target.closest('td') : null;
            if (!td || !table.contains(td)) return;

            var c = coordOf(td);
            if (!c || (sel.b && c.r === sel.b.r && c.c === sel.b.c)) return;

            sel.b = c;
            paint(table, sel.a, sel.b);
        });

        document.addEventListener('mouseup', function () { dragging = false; });

        table.addEventListener('click', function (e) {
            // Klik satu sel tanpa seret: blok kembali satu sel.
            if (e.target.tagName !== 'INPUT') return;

            var td = e.target.closest('td');
            var c = td ? coordOf(td) : null;
            if (!c) return;

            if (!sel.a || sel.a.r !== c.r || sel.a.c !== c.c) {
                sel.a = c;
                sel.b = c;
                paint(table, sel.a, sel.b);
            }
        });

        table.addEventListener('keydown', function (e) {
            var s = selectionOf(table);
            if (!s) return;

            var multi = s.a.r !== s.b.r || s.a.c !== s.b.c;
            var key = (e.key || '').toLowerCase();
            var mod = e.ctrlKey || e.metaKey;

            if (key === 'escape') {
                sel.a = sel.b = null;
                clearHighlight(table);
                return;
            }

            // Tarik-isi: sel pertama disalin ke seluruh blok.
            if (mod && e.shiftKey && key === 'd') {
                e.preventDefault();
                var src = inputAt(table, s.a.r, s.a.c);
                var val = src ? String(src.value) : '';

                if (!canEdit(src)) {
                    toast('Sel awal blok tidak bisa diedit. Pilih blok mulai dari sel yang bisa diisi.');

                    return;
                }

                if (!multi) {
                    toast('Seret untuk memilih beberapa sel, lalu Ctrl+Shift+D untuk mengisi semua dengan nilai sel pertama.');

                    return;
                }

                var res = fill(table, s.a, s.b, val);

                if (res.blocked > 0) {
                    toast(res.blocked + ' sel dilewati karena masih terkunci.');
                }

                return;
            }

            if (key === 'delete' || key === 'backspace') {
                e.preventDefault();
                var r = clear(table, s.a, s.b);

                if (r.cleared === 0 && r.blocked > 0) {
                    toast('Sel yang dipilih masih terkunci. Isi Nilai Murni terlebih dahulu.');
                } else if (r.cleared > 0 && r.blocked > 0) {
                    toast(r.blocked + ' sel dilewati karena masih terkunci.');
                } else if (r.cleared > 0) {
                    toast(r.cleared + ' sel dikosongkan. Ctrl+Z untuk membatalkan.');
                }

                return;
            }

            // Ctrl/Cmd+C pada blok: salin sebagai TSV.
            if (mod && key === 'c' && multi) {
                e.preventDefault();

                var text = matrix(table, s.a, s.b).map(function (line) { return line.join('\t'); }).join('\n');

                copyText(text).then(function () {
                    toast('Blok ' + (s.b.r - s.a.r + 1) + '×' + (s.b.c - s.a.c + 1) + ' disalin.');
                });
            }
        });
    }

    function init() {
        document.querySelectorAll('table.js-tools-table, table[data-paste-grid]').forEach(initTable);
    }

    document.addEventListener('DOMContentLoaded', init);
    window.addEventListener('load', init);
    // Halaman yang memuat partial ini di akhir @section('script') sudah
    // melewati DOMContentLoaded saat skrip dijalankan.
    init();
})();
</script>
