<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class AccountDeletionLinkMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $name,
        public string $link,
        public int $expiryMinutes,
    ) {}

    public function build()
    {
        return $this->subject('Konfirmasi Hapus Akun ALIM')
            ->view('emails.account-deletion-link')
            ->with([
                'userName' => $this->name,
                'link' => $this->link,
                'expiryMinutes' => $this->expiryMinutes,
            ]);
    }
}
