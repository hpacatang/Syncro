<?php

namespace App\Notifications;

use App\Models\Submission;
use App\Notifications\Concerns\EnrichesNotificationPayload;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SubmissionResubmittedForReview extends Notification
{
    use Queueable, EnrichesNotificationPayload;

    public function __construct(public Submission $submission) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $submitter = $this->submission->user;
        $submitterName = $submitter?->displayName() ?? 'Unknown User';
        $department = $submitter?->department;
        $submitterLabel = $department
            ? $submitterName.' ('.$department->displayName().')'
            : $submitterName;

        return $this->enrichPayload([
            'title' => 'Revised submission ready for review',
            'message' => "{$submitterLabel} resubmitted submission #{$this->submission->id} for review.",
            'submission_id' => $this->submission->id,
            'sender_org' => $submitterLabel,
            'sender_name' => $submitterName,
            'type' => 'submission_resubmitted',
            'open_enhance' => true,
            'url' => route('dashboard.submissions.review', $this->submission),
        ], $submitter);
    }
}
