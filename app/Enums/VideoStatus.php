<?php

namespace App\Enums;

enum VideoStatus: string
{
    case Queued = 'queued';
    case Transcribing = 'transcribing';
    case Ready = 'ready';
    case Rendering = 'rendering';
    case Done = 'done';
    case Failed = 'failed';

    public function isWorking(): bool
    {
        return in_array($this, [self::Queued, self::Transcribing, self::Rendering], true);
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Ready, self::Done], true);
    }
}
