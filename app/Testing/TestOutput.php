<?php

declare(strict_types=1);

namespace Modules\FilamentTest\Testing;

use Closure;

final class TestOutput
{
    private readonly Closure $writer;

    public function __construct(callable $writer)
    {
        $this->writer = $writer(...);
    }

    public function line(string $message = ''): void
    {
        ($this->writer)($message, true);
    }

    public function inline(string $message): void
    {
        ($this->writer)($message, false);
    }

    public function section(string $message): void
    {
        $this->line();
        $this->line($message);
    }

    public function info(string $message): void
    {
        $this->line("Info: {$message}");
    }

    public function success(string $message): void
    {
        $this->line("Success: {$message}");
    }

    public function warning(string $message): void
    {
        $this->line("Warning: {$message}");
    }

    public function error(string $message): void
    {
        $this->line("Error: {$message}");
    }
}
