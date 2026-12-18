{{-- Skrip bersama modal setoran hafalan (Ziyadah/Rabt): posisi mushaf,
     nilai otomatis, draf isian, pekan efektif. Dipakai halaman setoran-harian
     dan input-hafalan. Variabel: $userId, $santri, $inputJenis, $scope. --}}
@php
    $scope = $scope ?? 'input';
    $inputJenis = $inputJenis ?? null;
    $santri = $santri ?? null;
    $autoOpen = $autoOpen ?? false;
@endphp
@push('scripts')
<script>
    function openHafalanModal(jenis) {
        const radio = document.getElementById('jenis_' + (jenis || 'ziyadah'));
        if (radio) {
            radio.checked = true;
            radio.dispatchEvent(new Event('change'));
        }
        if (window.bootstrap) bootstrap.Modal.getOrCreateInstance(document.getElementById('hafalanModal')).show();
    }
    // Setoran wajib punya jenis; tidak ada lagi pilihan "—".
    document.addEventListener('DOMContentLoaded', function () {
        const quranPositionUrl = @json(route('user.tahfidz.quran-position', ['userId' => $userId]));
        const pageStart = document.getElementById('smart_halaman_start');
        const pageEnd = document.getElementById('smart_halaman_end');
        const pageCount = document.getElementById('smart_jumlah_halaman');
        const lineCount = document.getElementById('smart_jumlah_baris');
        const positionPreview = document.getElementById('positionPreview');
        const scorePreview = document.getElementById('scorePreview');

        async function fillSmartQuranPosition() {
            const startSurah = document.getElementById('smart_surah_start');
            const endSurah = document.getElementById('surahEndPicker');
            const startAyah = document.getElementById('smart_ayat_start');
            const endAyah = document.querySelector('input[name="ayat_end"]');
            const s = startSurah?.selectedOptions?.[0]?.dataset?.number;
            const a = startAyah?.value;
            if (! s || ! a) return;
            const es = endSurah?.selectedOptions?.[0]?.dataset?.number || s;
            const ea = endAyah?.value || a;
            const url = new URL(quranPositionUrl, window.location.origin);
            url.searchParams.set('surah_start', s);
            url.searchParams.set('ayah_start', a);
            url.searchParams.set('surah_end', es);
            url.searchParams.set('ayah_end', ea);
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                const data = await response.json();
                if (! data.found || ! data.position) return;
                document.getElementById('smart_halaman_start').value = data.position.page_start;
                document.getElementById('smart_baris_start').value = data.position.line_start;
                document.getElementById('smart_halaman_end').value = data.position.page_end;
                document.getElementById('smart_baris_end').value = data.position.line_end;
                calculatePages();
                // Server sudah menghitung jumlah baris dengan kaidah Mushaf
                // Madinah (15 baris/halaman), jadi tidak dihitung ulang di sini.
                if (lineCount && data.position.lines) {
                    lineCount.value = data.position.lines;
                }
                if (positionPreview) {
                    positionPreview.textContent = `Halaman ${data.position.page_start}–${data.position.page_end} · baris ${data.position.line_start}–${data.position.line_end}`;
                }
            } catch (e) {}
        }

        function calculatePages() {
            if (! pageStart || ! pageEnd || ! pageCount) return;
            const start = parseFloat(pageStart.value);
            const end = parseFloat(pageEnd.value);
            if (! Number.isNaN(start) && ! Number.isNaN(end) && end >= start) {
                pageCount.value = Math.max(0, end - start + 1).toFixed(1).replace('.0', '');
            }
        }

        const nilaiSetoran = document.getElementById('smart_nilai_setoran');
        const pekanField = document.querySelector('input[name="week_number"]');

        // Nilai akhir: 100 - (2 x Jali) - (1 x Khofi), minimal 0.
        function calculateScore() {
            const jali = parseFloat(document.getElementById('smart_jali')?.value) || 0;
            const khofi = parseFloat(document.getElementById('smart_khofi')?.value) || 0;
            // Jali lebih berat: 2 poin per kesalahan.
            const score = Math.max(0, 100 - (jali * 2) - khofi);
            const teks = String(Number(score.toFixed(2)));
            if (scorePreview) scorePreview.textContent = 'Nilai akhir: ' + teks;
            if (nilaiSetoran) nilaiSetoran.value = teks;
        }

        [pageStart, pageEnd].forEach(input => input?.addEventListener('input', calculatePages));

        // Rabt dinilai dari hasil mengikat, bukan dari hafalan baru, jadi label
        // kolom nilai ikut berubah agar guru tidak salah mengisi.
        const hasilLabel = document.getElementById('smart_hasil_label');
        const syncHasilLabel = function () {
            const checked = document.querySelector('input[name="setoran_type"]:checked');
            if (hasilLabel) hasilLabel.textContent = checked?.value === 'robet' ? 'Nilai Rabt' : 'Nilai Hafalan';
        };
        document.querySelectorAll('input[name="setoran_type"]').forEach(radio => {
            radio.addEventListener('change', syncHasilLabel);
        });
        syncHasilLabel();

        // ── Draf isian ──────────────────────────────────────────────────
        // Modal bisa tertutup tanpa sengaja (klik luar, Esc, pindah halaman).
        // Isian disimpan ke localStorage per santri + jenis + tanggal, lalu
        // dipulihkan saat modal dibuka lagi. Draf dihapus setelah tersimpan.
        const form = document.querySelector('#hafalanModal form');
        const modalEl = document.getElementById('hafalanModal');
        const draftKeyBase = 'alim.setoran.draft.' + @json($santri?->id ?? '');
        const draftBar = document.getElementById('draftBar');
        const draftCheck = document.getElementById('draftRestore');

        function currentDraftKey() {
            const jenis = document.querySelector('input[name="setoran_type"]:checked')?.value || 'ziyadah';
            const date = document.getElementById('smart_setoran_date')?.value || '';
            return draftKeyBase + '.' + jenis + '.' + date;
        }

        function collectDraft() {
            if (! form) return null;
            const data = {};
            new FormData(form).forEach(function (value, key) {
                if (key === '_token') return;
                data[key] = value;
            });
            return data;
        }

        function saveDraft() {
            if (! form) return;
            try {
                const hasContent = ['smart_ayat_start', 'smart_hasil', 'smart_nilai_tikrar', 'smart_halaman_start']
                    .some(id => document.getElementById(id)?.value);
                if (! hasContent) return;
                localStorage.setItem(currentDraftKey(), JSON.stringify({
                    saved_at: Date.now(),
                    fields: collectDraft(),
                }));
            } catch (e) {}
        }

        function clearDraft() {
            try {
                Object.keys(localStorage)
                    .filter(k => k.indexOf(draftKeyBase + '.') === 0)
                    .forEach(k => localStorage.removeItem(k));
            } catch (e) {}
        }

        function restoreDraft() {
            if (! form) return;
            let draft = null;
            try { draft = JSON.parse(localStorage.getItem(currentDraftKey()) || 'null'); } catch (e) { draft = null; }
            if (! draft || ! draft.fields) {
                if (draftBar) draftBar.classList.add('d-none');
                return;
            }
            Object.keys(draft.fields).forEach(function (key) {
                const field = form.querySelector('[name="' + key + '"]');
                if (! field) return;
                if (field.type === 'radio') {
                    const radio = form.querySelector('[name="' + key + '"][value="' + draft.fields[key] + '"]');
                    if (radio) radio.checked = true;
                } else if (field.type === 'checkbox') {
                    field.checked = draft.fields[key] === 'on' || draft.fields[key] === '1';
                } else {
                    field.value = draft.fields[key];
                }
            });
            syncHasilLabel();
            calculateScore();
        }

        document.addEventListener('input', saveDraft, true);
        document.addEventListener('change', saveDraft, true);
        window.addEventListener('beforeunload', saveDraft);

        if (draftBar) {
            const existing = (function () {
                try { return localStorage.getItem(currentDraftKey()); } catch (e) { return null; }
            })();
            if (existing) {
                draftBar.classList.remove('d-none');
                if (draftCheck) draftCheck.checked = true;
                restoreDraft();
            }
        }

        if (draftCheck) {
            draftCheck.addEventListener('change', function () {
                if (this.checked) restoreDraft(); else clearDraft();
            });
        }

        form?.addEventListener('submit', clearDraft);
        ['smart_surah_start', 'surahEndPicker', 'smart_ayat_start'].forEach(function (id) {
            const field = document.getElementById(id);
            if (! field) return;
            field.addEventListener('change', fillSmartQuranPosition);
            if (window.jQuery) jQuery(field).on('change', fillSmartQuranPosition);
        });
        document.querySelector('input[name="ayat_end"]')?.addEventListener('change', fillSmartQuranPosition);
        ['smart_khofi', 'smart_jali'].forEach(id => document.getElementById(id)?.addEventListener('input', calculateScore));
        calculatePages();
        calculateScore();

        // Pekan dihitung ulang saat tanggal setoran berubah (kecuali saat
        // mengubah setoran lama, agar pekan aslinya tidak tertimpa).
        @if($santri)
        const pekanUrl = @json(route('user.tahfidz.pekan', ['userId' => $userId]));
        document.getElementById('smart_setoran_date')?.addEventListener('change', async function () {
            if (! pekanField || pekanField.dataset.pekanUbah) return;
            const url = new URL(pekanUrl, window.location.origin);
            url.searchParams.set('tanggal', this.value);
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                const data = await response.json();
                if (data && data.pekan) pekanField.value = data.pekan;
            } catch (e) {}
        });
        @endif

        document.getElementById('useLastPosition')?.addEventListener('click', function () {
            const data = JSON.parse(this.dataset.last || '{}');
            if (data.juz) document.getElementById('smart_juz').value = data.juz;
            if (data.surah_start_name) document.getElementById('smart_surah_start').value = data.surah_start_name;
            if (data.ayat_start) document.getElementById('smart_ayat_start').value = data.ayat_start;
            if (data.halaman_start) document.getElementById('smart_halaman_start').value = data.halaman_start;
        });

        if (window.jQuery && jQuery.fn.select2) {
            jQuery('#studentPicker').select2({ width: '100%', placeholder: 'Ketik kelas, NIS, atau nama santri...', allowClear: true });
            jQuery('#smart_surah_start, #surahEndPicker').select2({ width: '100%', placeholder: 'Cari nama surah...', allowClear: true });
        }
        @if($santri && $errors->any())
            openHafalanModal(@json(old('setoran_type') === 'robet' ? 'robet' : 'ziyadah'));
        @elseif($santri && $inputJenis)
            // Datang dari tombol Ziyadah/Rabt di daftar halaqah: langsung buka form.
            openHafalanModal(@json($inputJenis === 'robet' ? 'robet' : 'ziyadah'));
        @endif

        const hafalanModal = document.getElementById('hafalanModal');
        @if($santri && $autoOpen && ! $errors->any())
            // Modal setoran inline di halaman setoran-harian: santri dipilih
            // lewat query string, jadi modal langsung terbuka setelah halaman siap.
            openHafalanModal(@json($inputJenis === 'robet' ? 'robet' : 'ziyadah'));
        @endif
        function fitHafalanModal() {
            if (! hafalanModal) return;
            const body = hafalanModal.querySelector('.modal-body');
            const header = hafalanModal.querySelector('.modal-header');
            const footer = hafalanModal.querySelector('.modal-footer');
            if (! body) return;
            const available = (window.visualViewport?.height || window.innerHeight) - (header?.offsetHeight || 70) - (footer?.offsetHeight || 70) - 24;
            body.style.maxHeight = Math.max(220, available) + 'px';
            body.style.overflowY = 'auto';
        }
        hafalanModal?.addEventListener('shown.bs.modal', fitHafalanModal);
        window.addEventListener('resize', fitHafalanModal);
        window.visualViewport?.addEventListener('resize', fitHafalanModal);
    });
</script>
@endpush

