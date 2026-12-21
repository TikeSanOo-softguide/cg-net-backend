<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Financial / operational retention
    |--------------------------------------------------------------------------
    |
    | Leave these unset until legal and accounting requirements are verified.
    | The cleanup command is a no-op while a value is empty, so records are not
    | purged on an invented schedule.
    |
    */
    'financial_retention_days' => env('ACCOUNT_DELETION_FINANCIAL_RETENTION_DAYS'),
    'operational_retention_days' => env('ACCOUNT_DELETION_OPERATIONAL_RETENTION_DAYS'),
];
