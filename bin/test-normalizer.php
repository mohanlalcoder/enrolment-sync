<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Support\DataNormalizer;
use App\Support\DateParser;

$normalizer = new DataNormalizer();
$dateParser = new DateParser();

echo "========== NORMALISATION ==========\n";

echo $normalizer->email(' USER@EXAMPLE.COM ') . PHP_EOL;
echo $normalizer->displayName('  Mohan    Lal  ') . PHP_EOL;
echo $normalizer->courseCode(' cs101 ') . PHP_EOL;
echo $normalizer->role(' STUDENT ') . PHP_EOL;

echo "\n========== DATE CONVERSION ==========\n";

$date = $dateParser->toUtc('2026-03-11T09:00:00');

echo $date->format('Y-m-d H:i:s.uP') . PHP_EOL;