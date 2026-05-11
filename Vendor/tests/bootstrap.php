<?php

declare(strict_types=1);

/**
 * PHPUnit bootstrap: project root is the Vendor/ folder (contains app/, system/, tests/).
 */
chdir(dirname(__DIR__));

require dirname(__DIR__) . '/system/Test/bootstrap.php';
