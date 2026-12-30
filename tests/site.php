<?php

declare(strict_types=1);

use ScraperCheck\ScraperCheck;
use ScraperCheck\Testing;

require __DIR__ . '/../autoload.php';

header("Content-Security-Policy: default-src 'self'");
(new ScraperCheck(Testing::settings(), ask: Testing::provider()))->guard();
echo 'the page';
