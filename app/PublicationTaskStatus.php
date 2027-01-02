<?php

namespace App;

enum PublicationTaskStatus: string
{
    case Pending = 'pending';
    case Registering = 'registering';
    case Registered = 'registered';
    case RegistrationFailed = 'registration_failed';
    case RegistrationUncertain = 'registration_uncertain';
    case Processing = 'processing';
    case ExecutionUncertain = 'execution_uncertain';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Superseded = 'superseded';
    case Failed = 'failed';

    public const TERMINAL = [self::Completed, self::Cancelled, self::Superseded, self::Failed];
}
