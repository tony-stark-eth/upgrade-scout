<?php

declare(strict_types=1);

namespace UpgradeScout\Scan;

enum CheckStatus: string
{
    case Ok = 'ok';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
