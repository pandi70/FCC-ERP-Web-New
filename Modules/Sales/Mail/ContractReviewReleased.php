<?php

namespace Modules\Sales\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Modules\Sales\Models\ContractReview;

class ContractReviewReleased extends Mailable
{
    public function __construct(public ContractReview $contractReview) {}

    public function envelope(): Envelope
    {
        $wo = $this->contractReview->workOrder;

        return new Envelope(subject: "Contract review released: {$wo->wo_no} issue {$this->contractReview->issue_no}");
    }

    public function content(): Content
    {
        return new Content(view: 'sales::mail.contract-review-released');
    }
}
