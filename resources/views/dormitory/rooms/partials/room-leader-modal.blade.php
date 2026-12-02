{{-- Wizard Cari Ketua Kamar — dipakai halaman Penempatan dan detail Kamar.
     Ketua kamar boleh dari satuan pendidikan lain; santri sekolah asrama ini
     tidak ditawarkan di sini (mereka masuk lewat Tarik Data Santri). --}}
<div class="modal fade" id="roomLeaderModal" tabindex="-1" aria-hidden="true"
     data-leader-search="{{ route('user.asrama.api.rooms.leader-candidates', ['userId' => $userId, 'asramaUuid' => $asramaUuid, 'roomUuid' => '__ROOM__']) }}"
     data-leader-assign="{{ route('user.asrama.api.rooms.assign-leader', ['userId' => $userId, 'asramaUuid' => $asramaUuid, 'roomUuid' => '__ROOM__']) }}"
     data-leader-release="{{ route('user.asrama.api.rooms.release-leader', ['userId' => $userId, 'asramaUuid' => $asramaUuid, 'roomUuid' => '__ROOM__', 'residentId' => '__RESIDENT__']) }}">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header border-bottom-dashed">
                <div>
                    <h5 class="modal-title mb-1"><i class="ri-vip-crown-line me-2 text-warning"></i>Cari Ketua Kamar</h5>
                    <p class="text-muted small mb-0">
                        Kamar: <strong id="rl-room-name">—</strong>
                        <span class="d-block mt-1">
                            Boleh dari satuan pendidikan lain. Ketua otomatis ditempatkan sebagai penghuni kamar.
                        </span>
                    </p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex gap-2 mb-2">
                    <input type="search" id="rl-search" class="form-control"
                           placeholder="Tulis nama / NISN santri (min. 3 huruf)…" autocomplete="off">
                    <button type="button" class="btn btn-outline-primary flex-shrink-0" id="rl-load">
                        <i class="ri-search-line"></i>
                    </button>
                </div>
                <div class="alert alert-light border py-2 px-3 small mb-2" id="rl-hint">
                    Santri dari satuan pendidikan asrama ini tidak ditawarkan di sini.
                </div>
                <div id="rl-list" class="border rounded" style="max-height:340px;overflow:auto;">
                    <div class="text-center text-muted py-4 small">Tulis minimal 3 huruf nama atau NISN.</div>
                </div>
            </div>
            <div class="modal-footer">
                <span class="text-muted small me-auto" id="rl-count">0 dipilih</span>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-primary" id="rl-submit" disabled>
                    <i class="ri-vip-crown-line me-1"></i>Tetapkan Ketua
                </button>
            </div>
        </div>
    </div>
</div>
