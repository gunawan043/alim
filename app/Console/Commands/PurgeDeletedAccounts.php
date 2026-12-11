<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\AccountDeletionService;
use Illuminate\Console\Command;

/** Anonimkan akun wali yang masa tenggang hapus akunnya sudah lewat. */
class PurgeDeletedAccounts extends Command
{
    protected $signature = 'accounts:purge-deleted';

    protected $description = 'Hapus permanen (anonimkan) akun wali yang meminta hapus akun setelah masa tenggang';

    public function handle(AccountDeletionService $deletions): int
    {
        $result = $deletions->purgeDue();

        $this->info("Selesai: {$result['completed']} akun dihapus, {$result['cancelled']} dibatalkan.");

        return self::SUCCESS;
    }
}
