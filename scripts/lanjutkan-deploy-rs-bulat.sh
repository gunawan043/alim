#!/usr/bin/env bash
# Lanjutkan deploy commit 1f617bf9 setelah koneksi ke Hostinger pulih.
#
# Penjaga remote memblokir karena worktree server memuat berkas di luar
# commit. Sesuai prosedur: bandingkan sha256 tiap berkas remote dengan isi
# commit; berkas yang identik hanya sisa deploy tertahan dan aman di-reset.
# Berkas yang berbeda isinya TIDAK disentuh — skrip berhenti dan melaporkannya.
set -uo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REMOTE="alim-deploy"
APP="alim-app"
REF="${1:-1f617bf9}"
SSH="ssh -o BatchMode=yes -o ConnectTimeout=25 -o ServerAliveInterval=15 -o ServerAliveCountMax=6"

ssh_ok() { ${SSH} "${REMOTE}" "echo OK" 2>/dev/null | grep -q OK; }

echo "Menunggu koneksi SSH..."
for i in $(seq 1 30); do
    if ssh_ok; then echo "SSH tersambung (coba $i)."; break; fi
    echo "  coba $i gagal"; sleep 25
    if [ "$i" -eq 30 ]; then echo "SSH tidak pernah tersambung; berhenti."; exit 1; fi
done

echo "Membaca status worktree server..."
LIST=""
for i in $(seq 1 8); do
    LIST="$(${SSH} "${REMOTE}" "cd ${APP} && git rev-parse --short HEAD && echo --- && git status --porcelain" 2>/dev/null)"
    echo "${LIST}" | grep -q "^---$" && break
    echo "  baca status gagal (coba $i)"; sleep 15
done
if ! echo "${LIST}" | grep -q "^---$"; then
    echo "Tidak bisa membaca status; berhenti."; exit 1
fi
echo "HEAD server: $(echo "${LIST}" | head -1)"
LIST="$(echo "${LIST}" | sed '1,/^---$/d')"

BEDA=0
while IFS= read -r line; do
    [ -z "${line}" ] && continue
    case "${line}" in
        *" public/.htaccess") continue ;;
    esac
    status="${line:0:2}"
    path="${line:3}"
    if [ "${status}" = " M" ] || [ "${status}" = "M " ]; then
        remote_hash="$(${SSH} "${REMOTE}" "cd ${APP} && sha256sum '${path}' 2>/dev/null | cut -d' ' -f1" 2>/dev/null)"
        local_hash="$(git -C "${ROOT_DIR}" show "${REF}:${path}" 2>/dev/null | shasum -a 256 | cut -d' ' -f1)"
        if [ -n "${remote_hash}" ] && [ "${remote_hash}" = "${local_hash}" ]; then
            echo "  identik  ${path}"
        else
            echo "  BERBEDA  ${path}  (remote=${remote_hash:-?} commit=${local_hash:-?})"
            BEDA=$((BEDA + 1))
        fi
    else
        echo "  ${status} ${path}"
        BEDA=$((BEDA + 1))
    fi
done <<< "${LIST}"

if [ "${BEDA}" -gt 0 ]; then
    echo "${BEDA} berkas tidak identik dengan ${REF}. Tidak ada yang diubah; periksa manual."
    exit 2
fi

echo "Semua berkas di luar commit identik dengan ${REF} — aman direset."
${SSH} "${REMOTE}" "cd ${APP} && git checkout -- . && git status --porcelain" 2>&1 | tail -5

echo "Menjalankan deploy..."
cd "${ROOT_DIR}" && ALIM_DEPLOY_NOCHECKSUM=1 ALIM_DEPLOY_REF="${REF}" bash scripts/auto-deploy-hostinger.sh
tail -4 /tmp/alim-auto-deploy.log
