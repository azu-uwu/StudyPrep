<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class WeeklyProgressMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public array $summary
    ) {}

    public function build()
    {
        return $this
            ->subject(
                '[StudyPrep] Tổng kết học tập hằng tuần'
            )
            ->view('emails.weekly-progress');
    }
}
