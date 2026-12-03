<?php

namespace App\Domain\Reports\Sustainability\Mail;

use App\Models\User;
use App\Support\Brand;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "Your monthly report is ready" (FRD V01.14 "ايميل شهري: ايميل تذكير بجاهزية التقرير الشهري", part 8.5). A reminder
 * with a link to the reports page set to last month — no file attached and nothing generated for the client (interim
 * answer و3 (2) and (5)); the client asks for the report there.
 */
class MonthlyReportReminderMail extends Mailable
{
    public function __construct(
        public readonly User $recipient,
        public readonly string $month,
        public readonly int $trips,
        public readonly string $url,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Your :month sustainability report is ready — :app', ['month' => $this->month, 'app' => Brand::name()]));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.monthly-report');
    }
}
