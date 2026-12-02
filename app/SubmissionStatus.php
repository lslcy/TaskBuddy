<?php

namespace App;

enum SubmissionStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case RevisionRequired = 'revision_required';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending review',
            self::Approved => 'Approved',
            self::RevisionRequired => 'Revision required',
        };
    }
}
