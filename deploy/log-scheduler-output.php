<?php

use App\Logging\BoundedFileHandler;
use Monolog\Logger;

require dirname(__DIR__) . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(dirname(__DIR__));
$dotenv->safeLoad();

$maxBytes = max(1, (int) ($_ENV['LOG_MAX_FILE_MB'] ?? 10)) * 1024 * 1024;
$maxFiles = max(0, (int) ($_ENV['LOG_MAX_FILES'] ?? BoundedFileHandler::MAX_ARCHIVES));

$logger = new Logger('scheduler', [
    new BoundedFileHandler(dirname(__DIR__) . '/storage/logs/scheduler.log', $maxBytes, $maxFiles, Logger::INFO),
]);

// Read in small chunks so even an unusually long command line stays bounded.
while (($output = fgets(STDIN, 8192)) !== false) {
    $logger->info(rtrim($output, "\r\n"));
}
