{{-- Logika wizard Cari Ketua Kamar (lihat partials/room-leader-modal.blade.php).
     Menempel ke modal #roomLeaderModal; buka lewat openRoomLeaderWizard(roomId, roomName). --}}
<script>
window.openRoomLeaderWizard = function (roomId, roomName) {
    const modalEl = document.getElementById('roomLeaderModal');
    if (!modalEl || !roomId) return;

    const state = modalEl._rlState = modalEl._rlState || {};
    state.roomId = roomId;
    state.roomName = roomName || '';

    document.getElementById('rl-room-name').textContent = state.roomName || '—';
    document.getElementById('rl-search').value = '';
    document.getElementById('rl-list').innerHTML =
        '<div class="text-center text-muted py-4 small">Tulis minimal 3 huruf nama atau NISN.</div>';
    refreshRlCount();

    new bootstrap.Modal(modalEl).show();
    setTimeout(() => document.getElementById('rl-search').focus(), 350);
};

function rlState() {
    return document.getElementById('roomLeaderModal')._rlState || {};
}

function rlSelected() {
    const checked = document.querySelector('#rl-list input[type=radio]:checked');
    return checked ? checked.value : null;
}

function refreshRlCount() {
    const n = rlSelected() ? 1 : 0;
    document.getElementById('rl-count').textContent = n + ' dipilih';
    document.getElementById('rl-submit').disabled = n === 0;
}

function rlEsc(value) {
    return String(value ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

function rlLoad() {
    const modalEl = document.getElementById('roomLeaderModal');
    const state = rlState();
    const q = document.getElementById('rl-search').value.trim();
    const listEl = document.getElementById('rl-list');
    const hintEl = document.getElementById('rl-hint');

    if (!state.roomId) return;
    if (q.length < 3) {
        listEl.innerHTML = '<div class="text-center text-muted py-4 small">Tulis minimal 3 huruf nama atau NISN.</div>';
        refreshRlCount();
        return;
    }

    listEl.innerHTML = '<div class="text-center py-4"><span class="spinner-border spinner-border-sm me-2"></span>Mencari…</div>';

    fetch(modalEl.dataset.leaderSearch.replace('__ROOM__', state.roomId) + '?q=' + encodeURIComponent(q), {
        headers: { 'Accept': 'application/json' }
    })
        .then(r => r.json())
        .then(function (data) {
            if (!data.success) {
                listEl.innerHTML = '<div class="text-center text-danger py-4 small">Gagal mencari santri.</div>';
                return;
            }
            if (!data.students || !data.students.length) {
                listEl.innerHTML = '<div class="text-center text-muted py-4 small">Tidak ada santri yang cocok. Pastikan gender sesuai asrama dan santri berasal dari satuan pendidikan lain.</div>';
                refreshRlCount();
                return;
            }

            if (data.dormitory_school) {
                hintEl.innerHTML = 'Santri <strong>' + rlEsc(data.dormitory_school) + '</strong> tidak ditawarkan di sini — tempatkan mereka lewat <em>Tarik Data Santri</em>.';
            }

            listEl.innerHTML = data.students.map(function (s) {
                const placementClass = s.in_this_dormitory
                    ? 'badge bg-info-subtle text-info'
                    : 'badge bg-light text-muted border';
                return '<label class="d-flex align-items-start gap-2 border-bottom px-3 py-2" style="cursor:pointer">' +
                    '<input type="radio" class="form-check-input mt-1 flex-shrink-0" name="rl-student" value="' + rlEsc(s.id) + '">' +
                    '<span class="flex-grow-1">' +
                        '<span class="fw-semibold d-block">' + rlEsc(s.name) +
                            ' <span class="text-muted small fw-normal">· ' + rlEsc(s.class_name || '-') + '</span>' +
                        '</span>' +
                        '<span class="text-muted small d-block">' +
                            rlEsc(s.school_name || 'Satuan pendidikan tidak tercatat') +
                            ' · NISN ' + rlEsc(s.nisn || '-') +
                        '</span>' +
                        '<span class="' + placementClass + ' mt-1">' + rlEsc(s.placement) + '</span>' +
                        (s.placement && s.placement !== 'Belum berkamar'
                            ? '<span class="text-warning small d-block mt-1"><i class="ri-arrow-right-line me-1"></i>Bila ditetapkan, santri dipindahkan ke kamar ini.</span>'
                            : '') +
                    '</span>' +
                '</label>';
            }).join('');

            listEl.querySelectorAll('input[type=radio]').forEach(r => r.addEventListener('change', refreshRlCount));
            refreshRlCount();
        })
        .catch(function () {
            listEl.innerHTML = '<div class="text-center text-danger py-4 small">Gagal mencari santri.</div>';
        });
}

document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('roomLeaderModal');
    if (!modalEl) return;

    const searchEl = document.getElementById('rl-search');
    const submitBtn = document.getElementById('rl-submit');
    const csrf = "{{ csrf_token() }}";
    let typing = null;

    document.getElementById('rl-load').addEventListener('click', rlLoad);
    searchEl.addEventListener('input', function () {
        clearTimeout(typing);
        typing = setTimeout(rlLoad, 400);
    });
    searchEl.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); clearTimeout(typing); rlLoad(); }
    });
    modalEl.addEventListener('shown.bs.modal', function () {
        if (document.querySelector('#rl-list input[type=radio]')) return;
        searchEl.focus();
    });

    submitBtn.addEventListener('click', function () {
        const studentId = rlSelected();
        const state = rlState();
        if (!studentId || !state.roomId) return;

        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan…';

        fetch(modalEl.dataset.leaderAssign.replace('__ROOM__', state.roomId), {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ student_id: studentId })
        })
            .then(r => r.json())
            .then(function (data) {
                if (data.success) {
                    Swal.fire({ icon: 'success', title: 'Ketua kamar ditetapkan', text: data.message, timer: 1600, showConfirmButton: false })
                        .then(() => window.location.reload());
                    return;
                }
                Swal.fire({ icon: 'error', title: 'Gagal', text: data.message || 'Terjadi kesalahan.' });
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="ri-vip-crown-line me-1"></i>Tetapkan Ketua';
            })
            .catch(function () {
                Swal.fire({ icon: 'error', title: 'Gagal', text: 'Terjadi kesalahan saat menyimpan.' });
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<i class="ri-vip-crown-line me-1"></i>Tetapkan Ketua';
            });
    });
});

/* Lepas status ketua kamar — santri tetap penghuni. */
window.releaseRoomLeader = function (roomId, residentId, nama) {
    const modalEl = document.getElementById('roomLeaderModal');
    if (!modalEl || !roomId) return;

    fetch(modalEl.dataset.leaderRelease.replace('__ROOM__', roomId).replace('__RESIDENT__', residentId), {
        method: 'DELETE',
        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': "{{ csrf_token() }}" }
    })
        .then(r => r.json())
        .then(function (data) {
            if (data.success) { window.location.reload(); }
            else { Swal.fire({ icon: 'error', title: 'Gagal', text: data.message || 'Terjadi kesalahan.' }); }
        })
        .catch(function () {
            Swal.fire({ icon: 'error', title: 'Gagal', text: 'Terjadi kesalahan.' });
        });
};
</script>
