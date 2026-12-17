<?php

namespace App\Enums;

enum FinancialSummaryScanType: string
{
    case Full = 'full';
    case Range = 'range';
}
