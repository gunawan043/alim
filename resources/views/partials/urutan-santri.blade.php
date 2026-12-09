{{--
    Header "Urutkan" untuk daftar santri di halaman nilai.

    Pilihan nama/NIS hanya berlaku untuk tampilan ini (`?sort=`). Tombol
    "Jadikan bawaan" menyimpan pilihan sebagai bawaan satuan pendidikan
    milik rombel — hanya tampil untuk TU/Waka/KSP, dan server tetap
    menolak pengguna lain.

    Parameter:
      $urutanStudyGroupId : id rombel (wajib, untuk menyimpan bawaan)
      $urutanUserId       : id pengguna pada URL (wajib)
      $urutanAktif        : urutan yang sedang dipakai (name|nis)
      $urutanBolehSimpan  : true bila pengguna berhak menyimpan bawaan
      $urutanCatatan      : teks kecil di samping (opsional)
--}}
@php
    $urutanAktif = $urutanAktif ?? \App\Support\StudentOrder::resolveFor(request(), null);
    $urutanBolehSimpan = $urutanBolehSimpan ?? false;
    $urutanFormAction = route('user.schools.nilai-kelas.urutan-santri', [
        'userId' => $urutanUserId,
        'studyGroupId' => $urutanStudyGroupId,
    ]);
@endphp
<div class="d-flex flex-wrap align-items-center gap-2">
    <form method="GET" class="d-flex align-items-center gap-2 mb-0">
        @foreach (request()->except([\App\Support\StudentOrder::QUERY_KEY, \App\Support\StudentOrder::DIRECTION_KEY]) as $k => $v)
            @if (is_scalar($v) && $v !== '')
                <input type="hidden" name="{{ $k }}" value="{{ $v }}">
            @endif
        @endforeach
        <label for="urutanSantri" class="text-muted small fw-semibold mb-0 text-nowrap">
            <i class="ri-sort-asc me-1"></i>Urutkan:
        </label>
        <select name="{{ \App\Support\StudentOrder::QUERY_KEY }}" id="urutanSantri"
                class="form-select form-select-sm" style="width:auto;"
                onchange="this.form.submit()"
                title="Urutan tampilan daftar santri">
            @foreach (\App\Support\StudentOrder::options() as $value => $label)
                <option value="{{ $value }}" @selected($urutanAktif === $value)>{{ $label }}</option>
            @endforeach
        </select>
    </form>

    @if ($urutanBolehSimpan)
        <form method="POST" action="{{ $urutanFormAction }}" class="d-flex align-items-center gap-2 mb-0">
            @csrf
            <input type="hidden" name="order" value="{{ $urutanAktif }}">
            <button type="submit" class="btn btn-light btn-sm text-nowrap"
                    title="Simpan urutan ini sebagai bawaan seluruh daftar santri satuan pendidikan rombel ini">
                <i class="ri-save-line me-1"></i>Jadikan bawaan sekolah
            </button>
        </form>
    @elseif (! empty($urutanCatatan))
        <span class="badge bg-light text-muted border" style="font-size:10px;"
              title="Diatur oleh TU, Waka, atau Kepala Satuan Pendidikan">
            <i class="ri-sort-asc me-1"></i>{{ $urutanCatatan }}
        </span>
    @endif
</div>
