<?php

namespace App\Enums;

enum SyncStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';
    case Processed = 'processed';
}
