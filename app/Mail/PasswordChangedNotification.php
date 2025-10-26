<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class PasswordChangedNotification extends Mailable
{
    use Queueable, SerializesModels;

    public $user;
    public $changedAt;

    public function __construct($user, $changedAt)
    {
        $this->user = $user;
        $this->changedAt = $changedAt;
    }

    public function build()
    {
        return $this->subject('Password Akun Anda Telah Diubah')
                    ->view('emails.password_changed_notification');
    }
}
