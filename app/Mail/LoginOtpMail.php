<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class LoginOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public $code;
    public $purposeLabel;

    public function __construct(string $code, string $purposeLabel = 'login verification')
    {
        $this->code = $code;
        $this->purposeLabel = $purposeLabel;
    }

    public function build()
    {
        return $this->subject('Your verification code')
            ->html(
                '<p>Hello,</p>' .
                '<p>Your ' . e($this->purposeLabel) . ' code is:</p>' .
                '<p style="font-size:28px;font-weight:bold;letter-spacing:4px;">' . e($this->code) . '</p>' .
                '<p>The code is valid for 10 minutes.</p>' .
                '<p>If you did not request this, please ignore this email.</p>'
            );
    }
}
