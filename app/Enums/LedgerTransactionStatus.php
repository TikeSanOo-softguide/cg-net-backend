<?php

namespace App\Enums;

enum LedgerTransactionStatus: string
{
    case Processing = 'processing';
    case Review = 'review';
    case Completed = 'completed';
    case Failed = 'failed';
}
