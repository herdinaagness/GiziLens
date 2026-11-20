<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ResetPasswordMail extends Mailable
{
    use Queueable, SerializesModels;

    public $otpCode;

    /**
     * Create a new message instance.
     */
    public function __construct($otpCode)
    {
        $this->otpCode = $otpCode;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Gizilens - Kode Reset Password Anda',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            htmlString: '
            <div style="font-family: Arial, sans-serif; text-align: center; padding: 20px;">
                <h2 style="color: #4CAF50;">Reset Password Gizilens</h2>
                <p>Kami menerima permintaan untuk mereset password akun Anda. Silakan gunakan kode OTP berikut untuk mereset password Anda:</p>
                <h1 style="background: #f4f4f4; padding: 15px; border-radius: 10px; display: inline-block; letter-spacing: 5px;">' . $this->otpCode . '</h1>
                <p>Jika Anda tidak meminta reset password, abaikan email ini.</p>
                <p style="color: #888; font-size: 12px; margin-top: 30px;">Tim Gizilens &copy; ' . date('Y') . '</p>
            </div>
            '
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
