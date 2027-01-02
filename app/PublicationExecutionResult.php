<?php

namespace App;

/** The outcome of one attempt, never a replacement for the stored publication status. */
enum PublicationExecutionResult
{
    case Published;
    case FacebookScheduled;
    case ConfirmationRequired;
    case MediaProcessing;
    case Waiting;
    case NotDue;
    case InProgress;
    case AlreadyPublished;
    case Cancelled;
    case NotFound;
    case NoLongerRelevant;
    case Failed;
    case Uncertain;
    case Stale;

    public function needsFollowUp(): bool
    {
        return match ($this) {
            self::FacebookScheduled, self::ConfirmationRequired, self::MediaProcessing,
            self::Waiting, self::NotDue, self::InProgress, self::Uncertain, self::Stale => true,
            default => false,
        };
    }
}
