{{-- Peringatan nilai belum tersimpan: modal untuk navigasi internal + prompt native saat menutup tab. --}}
@once
    @push('scripts')
        <script src="https://cdn.lordicon.com/lordicon.js"></script>
    @endpush
@endonce

<div class="modal fade zoomIn" id="unsavedChangesModal" tabindex="-1" aria-labelledby="unsavedChangesTitle" aria-hidden="true"
     data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body text-center p-4 p-sm-5">
                <lord-icon src="https://cdn.lordicon.com/tdrtiskw.json" trigger="loop"
                           colors="primary:#f7b84b,secondary:#005981"
                           style="width:120px;height:120px"></lord-icon>

                <div class="mt-4">
                    <h4 class="mb-3" id="unsavedChangesTitle">Nilai Belum Tersimpan</h4>
                    <p class="text-muted mb-2">
                        Ada <strong>perubahan nilai yang belum tersimpan</strong>.
                        Jika halaman ditutup sekarang, perubahan tersebut bisa hilang.
                    </p>
                    <p class="text-muted small mb-4">
                        Klik <strong>Simpan Sekarang</strong> untuk menyimpan lalu melanjutkan,
                        atau <strong>Tinggalkan Halaman</strong> untuk membuang perubahan.
                    </p>

                    <div id="unsavedChangesError" class="alert alert-danger py-2 mb-4 d-none small text-start"></div>

                    <div class="hstack gap-2 justify-content-center flex-wrap">
                        <button type="button" class="btn btn-link link-secondary fw-medium material-shadow-none"
                                data-bs-dismiss="modal">
                            <i class="ri-close-line me-1 align-middle"></i>Batal
                        </button>
                        <button type="button" class="btn btn-outline-danger" id="unsavedChangesDiscard">
                            <i class="ri-arrow-right-line me-1"></i>Tinggalkan Halaman
                        </button>
                        <button type="button" class="btn btn-primary" id="unsavedChangesSave">
                            <i class="ri-save-line me-1"></i>Simpan Sekarang
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var modalEl = document.getElementById('unsavedChangesModal');
    if (!modalEl) return;

    var saveBtn = document.getElementById('unsavedChangesSave');
    var discardBtn = document.getElementById('unsavedChangesDiscard');
    var errorEl = document.getElementById('unsavedChangesError');

    var sources = {};
    var pendingAction = null;
    var saving = false;
    var bypass = false;
    var modal = null;
    var selectToRestore = null;

    function modalInstance() {
        if (!modal && window.bootstrap) {
            modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        }
        return modal;
    }

    function isDirty() {
        return Object.keys(sources).some(function (key) {
            return sources[key].dirty;
        });
    }

    function clearError() {
        if (!errorEl) return;
        errorEl.textContent = '';
        errorEl.classList.add('d-none');
    }

    function showError(message) {
        if (!errorEl) return;
        errorEl.textContent = message || 'Gagal menyimpan. Periksa koneksi lalu coba lagi.';
        errorEl.classList.remove('d-none');
    }

    function setSaving(state) {
        if (!saveBtn) return;
        saveBtn.disabled = state;
        saveBtn.innerHTML = state
            ? '<span class="spinner-border spinner-border-sm me-1"></span>Menyimpan…'
            : '<i class="ri-save-line me-1"></i>Simpan Sekarang';
    }

    function proceed() {
        var action = pendingAction;
        pendingAction = null;
        selectToRestore = null;
        bypass = true;
        clearError();

        var instance = modalInstance();
        if (instance) instance.hide();

        if (typeof action === 'function') {
            action();
        } else if (typeof action === 'string') {
            window.location.href = action;
        }
    }

    function saveAll() {
        if (saving) return Promise.resolve(false);

        var keys = Object.keys(sources).filter(function (key) {
            return sources[key].dirty && typeof sources[key].save === 'function';
        });

        if (!keys.length) return Promise.resolve(true);

        saving = true;
        setSaving(true);
        clearError();

        return keys.reduce(function (chain, key) {
            return chain.then(function (ok) {
                if (ok === false) return false;
                return sources[key].save();
            });
        }, Promise.resolve(true))
        .then(function (ok) {
            if (ok === false) {
                showError('Nilai belum berhasil disimpan. Periksa koneksi lalu coba lagi.');
                return false;
            }
            return true;
        })
        .catch(function (error) {
            showError(error && error.message ? error.message : 'Gagal menyimpan.');
            return false;
        })
        .finally(function () {
            saving = false;
            setSaving(false);
        });
    }

    function askNavigation(action) {
        pendingAction = action;

        if (!isDirty()) {
            proceed();
            return;
        }

        clearError();
        var instance = modalInstance();

        if (!instance) {
            if (window.confirm('Ada nilai yang belum tersimpan. Tinggalkan halaman?')) {
                proceed();
            } else {
                pendingAction = null;
            }
            return;
        }

        instance.show();
    }

    window.UnsavedChangesGuard = {
        register: function (key, saveFn) {
            var current = sources[key] || { dirty: false };
            sources[key] = { dirty: !!current.dirty, save: saveFn };
        },
        setDirty: function (key, dirty) {
            if (!sources[key]) sources[key] = { dirty: false, save: null };
            sources[key].dirty = !!dirty;
        },
        markDirty: function (key) {
            this.setDirty(key, true);
        },
        markSaved: function (key) {
            this.setDirty(key, false);
        },
        isDirty: isDirty,
        askNavigation: askNavigation,
        allowNavigation: function () {
            bypass = true;
            pendingAction = null;
            clearError();
            var instance = modalInstance();
            if (instance) instance.hide();
        },
        saveNow: function (action) {
            pendingAction = action || null;
            return saveAll().then(function (ok) {
                if (ok) {
                    proceed();
                } else {
                    var instance = modalInstance();
                    if (instance) instance.show();
                }
                return ok;
            });
        }
    };

    // Navigasi internal lewat tautan: tampilkan modal, bukan langsung pindah.
    document.addEventListener('click', function (event) {
        if (bypass || !isDirty()) return;
        if (event.defaultPrevented || event.button !== 0) return;
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

        var target = event.target && event.target.closest ? event.target.closest('a[href]') : null;
        if (!target) return;
        if (target.target && target.target !== '_self') return;
        if (target.hasAttribute('download') || target.dataset.bsToggle || target.dataset.bsDismiss) return;

        var href = target.getAttribute('href');
        if (!href || href.charAt(0) === '#' || /^(javascript:|mailto:|tel:)/i.test(href)) return;

        var url;
        try {
            url = new URL(href, window.location.href);
        } catch (error) {
            return;
        }

        if (url.origin !== window.location.origin) return;
        if (url.href === window.location.href) return;

        event.preventDefault();
        event.stopPropagation();
        askNavigation(function () {
            window.location.href = url.href;
        });
    }, true);

    // Form yang bukan form autosave nilai (mis. filter periode, publish) juga
    // diproteksi dengan modal. Form autosave menandai dirinya agar tidak
    // dipotong dua kali.
    document.addEventListener('submit', function (event) {
        if (bypass || !isDirty()) return;

        var form = event.target;
        if (!form || form.dataset.unsavedGuardAllow === '1') return;

        var submitter = event.submitter || null;
        event.preventDefault();
        event.stopPropagation();

        askNavigation(function () {
            bypass = true;
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit(submitter || undefined);
            } else {
                form.submit();
            }
        });
    }, true);

    // Navigasi lewat select yang memakai onchange="location.href=..." (mis. pindah buku).
    document.addEventListener('focusin', function (event) {
        var target = event.target;
        if (target && target.tagName === 'SELECT') {
            target.dataset.guardPreviousValue = target.value;
        }
    }, true);

    document.addEventListener('change', function (event) {
        if (bypass || !isDirty()) return;

        var target = event.target;
        if (!target || !target.getAttribute) return;

        var onchange = target.getAttribute('onchange') || '';
        if (onchange.indexOf('location.href') === -1 || !target.value) return;

        event.preventDefault();
        event.stopPropagation();

        selectToRestore = target;
        var href = target.value;
        askNavigation(function () {
            window.location.href = href;
        });
    }, true);

    // Tutup/refresh tab: browser hanya mengizinkan dialog bawaan, bukan modal kustom.
    window.addEventListener('beforeunload', function (event) {
        if (bypass || !isDirty()) return;
        event.preventDefault();
        event.returnValue = '';
        return '';
    });

    if (saveBtn) {
        saveBtn.addEventListener('click', function () {
            saveAll().then(function (ok) {
                if (ok) proceed();
            });
        });
    }

    if (discardBtn) {
        discardBtn.addEventListener('click', function () {
            proceed();
        });
    }

    // Indikator autosave bisa diklik untuk membuka modal bila ada perubahan
    // yang belum tersimpan (mis. setelah koneksi gagal).
    var indicator = document.getElementById('autosave-indicator');
    if (indicator) {
        indicator.style.cursor = 'pointer';
        indicator.title = 'Klik untuk membuka peringatan & menyimpan nilai yang belum tersimpan';
        indicator.addEventListener('click', function () {
            if (!isDirty()) return;
            askNavigation(null);
        });
    }

    modalEl.addEventListener('hidden.bs.modal', function () {
        if (!saving) {
            pendingAction = null;
            clearError();

            // Batal pada navigasi select: kembalikan pilihan sebelumnya.
            if (!bypass && selectToRestore) {
                if (selectToRestore.dataset.guardPreviousValue !== undefined) {
                    selectToRestore.value = selectToRestore.dataset.guardPreviousValue;
                }
                selectToRestore = null;
            }
        }
    });
})();
</script>
