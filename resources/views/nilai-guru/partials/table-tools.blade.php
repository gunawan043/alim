{{-- Tools tabel seragam Buku Nilai: pencarian nama, pengurutan kolom, gaya tabel Leger. --}}
<style>
    .js-tools-table { font-size: 12px; }
    /* Header beku (lapisan teratas, latar opak) */
    .js-tools-table thead th { position: sticky; top: 0; z-index: 30; background: var(--bs-tertiary-bg); font-weight: 600; }
    .js-tools-table tbody tr:hover td { background: rgba(var(--bs-primary-rgb), .05); }
    /* Gaya spreadsheet: tanpa border (border dari tabel); fokus hanya latar halus */
    .js-tools-table input { width: 100%; height: 28px; border: 0; border-radius: 0; background: transparent; text-align: center; font-size: 12px; color: var(--bs-body-color); }
    .js-tools-table input::placeholder { text-align: center; opacity: .45; }
    .js-tools-table input:focus { border: 0; outline: none; box-shadow: none; background: rgba(var(--bs-primary-rgb), .06); }
    .js-tools-table th[data-tt-dir] { cursor: pointer; }
    .js-tools-table th[data-tt-dir="asc"]::after { content: " ▲"; font-size: 9px; color: var(--bs-primary); }
    .js-tools-table th[data-tt-dir="desc"]::after { content: " ▼"; font-size: 9px; color: var(--bs-primary); }
</style>
<script>
(function () {
    function cellVal(cell) {
        if (!cell) return null;
        var inp = cell.querySelector('input, select');
        var raw = (inp ? inp.value : cell.textContent).trim();
        if (raw === '' || raw === '\u2014' || raw === '-' || raw === '---') return null;
        var n = parseFloat(raw.replace(',', '.'));
        return isNaN(n) ? raw.toLowerCase() : n;
    }

    function headerColumns(table) {
        var rows = table.querySelectorAll('thead tr');
        var occupied = [];
        var list = [];
        rows.forEach(function (tr, r) {
            var c = 0;
            tr.querySelectorAll('th, td').forEach(function (cell) {
                occupied[r] = occupied[r] || [];
                while (occupied[r][c]) c++;
                var cs = parseInt(cell.getAttribute('colspan') || '1', 10);
                var rs = parseInt(cell.getAttribute('rowspan') || '1', 10);
                list.push({ th: cell, colIndex: c });
                for (var rr = r; rr < r + rs; rr++) {
                    occupied[rr] = occupied[rr] || [];
                    for (var cc = c; cc < c + cs; cc++) occupied[rr][cc] = true;
                }
                c += cs;
            });
        });
        return list;
    }

    function applyTops(table) {
        var top = 0;
        table.querySelectorAll('thead tr').forEach(function (tr) {
            var h = tr.getBoundingClientRect().height;
            tr.querySelectorAll('th').forEach(function (th) { th.style.top = top + 'px'; });
            top += h;
        });
    }

    function rowsOf(table) {
        return Array.prototype.slice.call(table.querySelectorAll('tbody tr')).filter(function (r) {
            return r.querySelector('td');
        });
    }

    // Tombol Undo/Redo sama persis dengan yang dibuat grid-undo; fungsinya
    // diambil dari window.AlimGridUndo agar undo/redo tetap satu sumber.
    function ensureUndoButtons(table, bar) {
        if (bar.querySelector('.grid-undo-btn')) return;

        function btn(label, title) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-sm btn-outline-secondary grid-undo-btn';
            b.innerHTML = label;
            b.title = title;
            b.disabled = true;

            return b;
        }

        var undoBtn = btn('<i class="ri-arrow-go-back-line me-1"></i>Undo', 'Batalkan perubahan terakhir (Ctrl+Z)');
        var redoBtn = btn('<i class="ri-arrow-go-forward-line me-1"></i>Redo', 'Ulangi perubahan (Ctrl+Shift+Z)');

        undoBtn.addEventListener('click', function () {
            if (window.AlimGridUndo) window.AlimGridUndo.undo(table);
        });
        redoBtn.addEventListener('click', function () {
            if (window.AlimGridUndo) window.AlimGridUndo.redo(table);
        });

        bar.insertBefore(undoBtn, bar.firstChild);
        bar.insertBefore(redoBtn, undoBtn.nextSibling);
    }

    function initSearch(table) {
        var wrap = table.closest('.table-responsive') || table.parentNode;
        if (!wrap || !wrap.parentNode) return;
        if (wrap.previousElementSibling && wrap.previousElementSibling.classList.contains('tt-search')) return;

        // Satu halaman cukup satu kolom cari. W1 sudah punya kolom cari nama
        // sendiri di atas tabel, sehingga kolom tambahan di sini hanya akan
        // menghasilkan deretan tombol tanpa isi.
        if (document.querySelector('.tt-search')) return;

        // Satu bilah untuk Undo/Redo dan kolom cari, tepat di atas tabel:
        // Undo/Redo di kiri, cari di kanan.
        var bar = wrap.previousElementSibling;

        if (!bar || !bar.classList.contains('grid-undo-bar')) {
            bar = document.createElement('div');
            bar.className = 'grid-undo-bar d-flex align-items-center gap-2 px-3 pt-2 pb-2';
            wrap.parentNode.insertBefore(bar, wrap);
        }

        // Grid-undo menolak membuat tombol bila bilah sudah ada, sehingga
        // bilah yang dibuat di sini akan berisi kolom cari saja. Tombolnya
        // dibuat di sini dengan tampilan dan fungsi yang sama.
        ensureUndoButtons(table, bar);

        var box = document.createElement('div');
        box.className = 'tt-search d-flex ms-auto';
        box.innerHTML = '<input type="text" class="form-control form-control-sm" style="max-width:240px;" placeholder="Cari nama santri...">';
        bar.appendChild(box);

        var input = box.querySelector('input');
        input.addEventListener('input', function () {
            var q = this.value.toLowerCase().trim();
            rowsOf(table).forEach(function (row) {
                var nameCell = row.querySelector('[data-col="name"]') || row.children[2] || row.children[1];
                var name = (nameCell ? nameCell.textContent : '').toLowerCase();
                row.style.display = (q === '' || name.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    }

    // Kunci teks yang sebanding langsung, tanpa localeCompare: perbedaan
    // locale membuat "Aisyah"/"AQEELA" dan sejenisnya bertukar tempat antar
    // browser. Spasi = 00, a=01 … z=26, karakter lain = 99 — sama untuk huruf
    // besar dan kecil, panjang selalu 120 karakter.
    function nameKey(text) {
        var s = String(text || '').toLowerCase().trim();
        var out = '';

        // Selalu 60 karakter: kekosongan diisi kode 00 (spasi) supaya nama
        // pendek tidak dianggap "lebih panjang" dari nama panjang.
        for (var i = 0; i < 60; i++) {
            var c = i < s.length ? s.charAt(i) : ' ';
            var n = c === ' ' ? 0 : (c >= 'a' && c <= 'z' ? c.charCodeAt(0) - 96 : 99);
            out += (n < 10 ? '0' : '') + n;
        }

        return out;
    }

    function cellText(cell) {
        if (!cell) return '';
        var inp = cell.querySelector('input, select');
        return (inp ? inp.value : cell.textContent).trim();
    }

    // Kolom nomor (#, No) tidak bisa diurutkan karena isinya hanya nomor
    // baris. Kolom NIS DAN Nama bisa diklik: NIS diurutkan sebagai angka
    // (9 sebelum 10, "AMPi 024001" menurut angkanya), nama sebagai teks A–Z.
    var LOCKED = ['#', 'no', 'nomor'];

    // NIS boleh berawalan huruf ("AMPi 024001", "2024/AB/001"). Semua digit
    // dipadatkan agar dibandingkan sebagai angka, sisanya sebagai teks.
    function nisKey(text) {
        var raw = String(text || '').trim();
        var digits = raw.replace(/\D/g, '');

        return [digits === '' ? 1 : 0, digits === '' ? 0 : Number(digits), raw.toLowerCase()];
    }

    function initSort(table) {
        headerColumns(table).forEach(function (entry) {
            var th = entry.th;
            var idx = entry.colIndex;
            var label = th.textContent.trim().toLowerCase();
            if (LOCKED.indexOf(label) !== -1) return;

            var isNis = label === 'nis';

            th.style.cursor = 'pointer';
            th.addEventListener('click', function () {
                var dir = th.getAttribute('data-tt-dir') === 'asc' ? 'desc' : 'asc';
                table.querySelectorAll('th[data-tt-dir]').forEach(function (h) { h.removeAttribute('data-tt-dir'); });
                th.setAttribute('data-tt-dir', dir);
                var flip = dir === 'desc' ? -1 : 1;

                rowsOf(table).sort(function (a, b) {
                    if (isNis) {
                        var ka2 = nisKey(cellText(a.children[idx]));
                        var kb2 = nisKey(cellText(b.children[idx]));

                        for (var i = 0; i < 3; i++) {
                            if (ka2[i] !== kb2[i]) return (ka2[i] < kb2[i] ? -1 : 1) * flip;
                        }

                        return 0;
                    }

                    var va = cellVal(a.children[idx]);
                    var vb = cellVal(b.children[idx]);
                    if (va === null && vb === null) return 0;
                    if (va === null) return 1;
                    if (vb === null) return -1;
                    if (typeof va === 'number' && typeof vb === 'number') return (va - vb) * flip;

                    // Teks (nama): bandingkan kuncinya, bukan localeCompare.
                    // Perbedaan locale membalik urutan "Aisyah"/"AQEELA".
                    var ka = nameKey(cellText(a.children[idx]));
                    var kb = nameKey(cellText(b.children[idx]));

                    return ka === kb ? 0 : (ka < kb ? -flip : flip);
                }).forEach(function (r) { table.querySelector('tbody').appendChild(r); });

                // Nomor urut (#) ditulis ulang agar tidak bertentangan dengan
                // urutan baris — inilah tanda daftar terkelompok menurut absen.
                var no = 0;
                rowsOf(table).forEach(function (row) {
                    var first = row.children[0];
                    if (first && /^\s*\d+\s*$/.test(first.textContent)) first.textContent = ++no;
                });
            });
        });
    }

    window.setW1Status = function (sid, status, btn) {
        var colors = { hadir: 'primary', terlambat: 'warning', sakit: 'warning', izin: 'success', alpa: 'danger' };

        var group = btn.closest('.status-group');
        if (group) {
            group.querySelectorAll('.status-btn').forEach(function (b) {
                var c = b.getAttribute('data-color') || colors[b.getAttribute('data-s')] || 'primary';
                b.classList.remove('on');
                b.classList.remove('btn-' + c);
                b.classList.add('btn-soft-' + c);
            });
        }

        var color = btn.getAttribute('data-color') || colors[status] || 'primary';
        btn.classList.remove('btn-soft-' + color);
        btn.classList.add('btn-' + color, 'on');

        var input = document.getElementById('w1-status-' + sid);
        if (input) input.value = status;

        var row = btn.closest('.presensi-row, tr');
        if (row) row.setAttribute('data-status', status);

        var wrap = document.getElementById('w1-note-wrap-' + sid);
        var notes = document.getElementById('w1-notes-' + sid);
        if (status === 'hadir') {
            if (wrap) wrap.classList.add('d-none');
            if (notes) notes.classList.add('d-none');
        } else {
            if (wrap) wrap.classList.remove('d-none');
            if (notes) { notes.classList.remove('d-none'); notes.focus(); }
        }

        // Simpan otomatis (bila halaman menyediakan hook)
        if (typeof window.__w1AutoSave === 'function') {
            window.__w1AutoSave(sid);
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('table.js-tools-table').forEach(function (table) {
            initSearch(table);
            initSort(table);
            applyTops(table);
            window.addEventListener('resize', function () { applyTops(table); });
        });
    });
})();
</script>

@include('partials.paste-grid')
@include('partials.select-grid')
