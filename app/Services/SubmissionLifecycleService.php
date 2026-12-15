<?php

namespace App\Services;

use App\Submission\Enums\SubmissionLifecycleStatus;
use App\Submission\Exceptions\InvalidLifecycleTransitionException;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class SubmissionLifecycleService
{
   
    private const TRANSITIONS = [
        'submitted'          => ['dept_approved', 'under_peer_review', 'rejected'],
        'dept_approved'      => ['under_peer_review', 'rejected'],
        'under_peer_review'  => ['approved', 'revised', 'rejected'],
        'revised'            => ['under_peer_review', 'rejected'],
        'approved'           => ['posted', 'revised', 'rejected'],
        'rejected'           => [], // Once rejected, it cannot be undone
        'posted'             => [],
    ];

   
    private const ROLE_TARGETS = [
        'admin'      => ['dept_approved', 'approved', 'rejected', 'revised', 'posted'],
        'pair'       => ['approved', 'rejected', 'revised', 'posted'],
        'department' => ['dept_approved', 'approved', 'rejected', 'revised', 'posted'],
        'org'        => ['approved', 'revised', 'under_peer_review'],
    ];

    public function current(Submission $submission): SubmissionLifecycleStatus
    {
        return SubmissionLifecycleStatus::fromLegacy($submission->workflow_status);
    }

    public function allowedTransitions(Submission $submission, User $actor): array
    {
        $current = $this->current($submission);
        $targets = self::TRANSITIONS[$current->value] ?? [];

        return array_values(array_filter(
            array_map(
                fn (string $value) => SubmissionLifecycleStatus::from($value),
                $targets
            ),
            fn (SubmissionLifecycleStatus $target) => $this->canTransition($submission, $actor, $target)
        ));
    }

    public function canTransition(
        Submission $submission,
        User $actor,
        SubmissionLifecycleStatus $target,
        ?SubmissionLifecycleStatus $from = null
    ): bool {
        $from ??= $this->current($submission);

        if ($from === $target) {
            return false;
        }

        $allowed = self::TRANSITIONS[$from->value] ?? [];
        if (! in_array($target->value, $allowed, true)) {
            return false;
        }

        return $this->actorMaySet($submission, $actor, $target);
    }

    public function transition(
        Submission $submission,
        SubmissionLifecycleStatus $target,
        User $actor,
        array $context = []
    ): Submission {
        $from = $this->current($submission);

        if (! $this->canTransition($submission, $actor, $target, $from)) {
            if ($from === SubmissionLifecycleStatus::Posted) {
                throw new InvalidLifecycleTransitionException(
                    'This submission has been published and posted. It is view only and cannot be undone.'
                );
            }
            if ($from === SubmissionLifecycleStatus::Rejected) {
                throw new InvalidLifecycleTransitionException(
                    'This submission has been rejected. A rejection is final and cannot be undone.'
                );
            }

            throw new InvalidLifecycleTransitionException(
                sprintf(
                    'Cannot move submission #%d from %s to %s.',
                    $submission->id,
                    $from->label(),
                    $target->label()
                )
            );
        }

        $submission->workflow_status = $target->value;
        $submission->status          = $this->legacyStatusFor($target);

        if ($target === SubmissionLifecycleStatus::Posted) {
            $submission->posted_at = isset($context['posted_at'])
                ? \Carbon\Carbon::parse($context['posted_at'])
                : now();

            if (isset($context['scheduled_post_at'])) {
                $submission->scheduled_post_at = \Carbon\Carbon::parse($context['scheduled_post_at']);
            }
        }

        if (isset($context['org_review_notes'])) {
            $submission->org_review_notes = $context['org_review_notes'];
        }

        if (isset($context['pair_feedback'])) {
            $submission->pair_feedback = $context['pair_feedback'];
        }

        $submission->save();

        Log::info('Submission lifecycle transition', [
            'submission_id' => $submission->id,
            'from'          => $from->value,
            'to'            => $target->value,
            'actor_id'      => $actor->id,
            'actor_role'    => $actor->role,
        ]);

        return $submission->fresh();
    }

    public function systemTransition(Submission $submission, SubmissionLifecycleStatus $target, array $context = []): Submission
    {
        $from    = $this->current($submission);
        $allowed = self::TRANSITIONS[$from->value] ?? [];

        if (! in_array($target->value, $allowed, true) && $from !== $target) {
            throw new InvalidLifecycleTransitionException(
                sprintf('System cannot move submission #%d from %s to %s.', $submission->id, $from->value, $target->value)
            );
        }

        $submission->workflow_status = $target->value;
        $submission->status          = $this->legacyStatusFor($target);

        if (isset($context['org_review_notes'])) {
            $submission->org_review_notes = $context['org_review_notes'];
        }

        if (isset($context['pair_feedback'])) {
            $submission->pair_feedback = $context['pair_feedback'];
        }

        if ($target === SubmissionLifecycleStatus::Posted) {
            $submission->posted_at = isset($context['posted_at'])
                ? \Carbon\Carbon::parse($context['posted_at'])
                : now();
        }

        $submission->save();

        return $submission->fresh();
    }

    private function actorMaySet(Submission $submission, User $actor, SubmissionLifecycleStatus $target): bool
    {
        if ($actor->isAdmin()) {
            return in_array($target->value, self::ROLE_TARGETS['admin'], true);
        }

        if ($actor->isPair()) {
            return in_array($target->value, self::ROLE_TARGETS['pair'], true);
        }

        if ($actor->isDepartment()) {
            if ($target === SubmissionLifecycleStatus::UnderPeerReview
                && $this->current($submission) === SubmissionLifecycleStatus::Revised
                && (int) $submission->user_id === (int) $actor->id) {
                return true;
            }

            return $actor->department_id !== null
                && (int) $submission->review_department_id === (int) $actor->department_id
                && in_array($target->value, self::ROLE_TARGETS['department'], true);
        }

        if ($actor->isOrg()) {
            if ((int) $submission->user_id !== (int) $actor->id) {
                return false;
            }

            $current = $this->current($submission);

            return in_array($target->value, self::ROLE_TARGETS['org'], true)
                && ($current === SubmissionLifecycleStatus::UnderPeerReview
                    || ($current === SubmissionLifecycleStatus::Revised
                        && $target === SubmissionLifecycleStatus::UnderPeerReview));
        }

        return false;
    }

    private function legacyStatusFor(SubmissionLifecycleStatus $status): string
    {
        return match ($status) {
            SubmissionLifecycleStatus::Approved,
            SubmissionLifecycleStatus::Posted        => 'approved',
            SubmissionLifecycleStatus::DeptApproved,
            SubmissionLifecycleStatus::UnderPeerReview,
            SubmissionLifecycleStatus::Revised       => 'under_review',
            default                                  => 'pending',
        };
    }
}
