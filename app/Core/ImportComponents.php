<?php
declare(strict_types=1);

namespace App\Core;

use App\Support\DataNormalizer;
use App\Support\DateParser;

final class ImportComponents
{
    public static function validator(): RowValidator
    {
        return new RowValidator(
            new DataNormalizer(),
            new DateParser()
        );
    }
}
