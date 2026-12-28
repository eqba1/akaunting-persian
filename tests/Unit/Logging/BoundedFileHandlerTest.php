<?php

namespace Tests\Unit\Logging;

use App\Logging\BoundedFileHandler;
use Monolog\Logger;
use PHPUnit\Framework\TestCase;

class BoundedFileHandlerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/akaunting-bounded-log-' . bin2hex(random_bytes(8));
        mkdir($this->directory, 0700);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->directory);
    }

    public function test_it_limits_each_file_and_the_number_of_archives(): void
    {
        $path = $this->directory . '/app.log';
        $logger = new Logger('test', [new BoundedFileHandler($path, 1024, 2)]);

        for ($index = 0; $index < 30; $index++) {
            $logger->warning(str_repeat('x', 300));
        }

        $files = glob($path . '*') ?: [];
        $logs = array_filter($files, fn ($file) => $file !== $path . '.lock');

        $this->assertCount(3, $logs);

        foreach ($logs as $file) {
            $this->assertLessThanOrEqual(1024, filesize($file));
        }
    }

    public function test_it_truncates_a_single_oversized_record(): void
    {
        $path = $this->directory . '/app.log';
        $logger = new Logger('test', [new BoundedFileHandler($path, 1024, 2)]);

        $logger->error(str_repeat('z', 3000));

        $this->assertSame(1024, filesize($path));
        $this->assertStringContainsString('log record truncated', file_get_contents($path));
    }

    public function test_it_reduces_an_existing_oversized_log_on_the_next_write(): void
    {
        $path = $this->directory . '/app.log';
        file_put_contents($path, str_repeat('o', 3000));
        $logger = new Logger('test', [new BoundedFileHandler($path, 1024, 2)]);

        $logger->error('new event');

        $this->assertLessThanOrEqual(1024, filesize($path));
        $this->assertLessThanOrEqual(1024, filesize($path . '.1'));
        $this->assertStringContainsString('new event', file_get_contents($path));
    }
}
