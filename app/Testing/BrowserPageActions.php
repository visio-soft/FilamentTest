<?php

declare(strict_types=1);

namespace Modules\FilamentTest\Testing;

use RuntimeException;
use Throwable;

final class BrowserPageActions
{
    private readonly string $script;

    public function __construct(public readonly mixed $page)
    {
        $this->script = file_get_contents(dirname(__DIR__, 2).'/resources/playwright/browser-actions.js')
            ?: throw new RuntimeException('Filament browser action script could not be loaded.');
    }

    public function execute(string $action, array $data = []): mixed
    {
        return $this->page->evaluate($this->script, ['action' => $action, ...$data]);
    }

    public function goto(string $url): void
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                $this->page->goto($url, ['timeout' => (int) config('filament-test.navigation_timeout_ms', 20000)]);
                $this->ready();

                return;
            } catch (Throwable $exception) {
                $this->ready();
                if ($attempt === 3) {
                    throw $exception;
                }
                usleep(500000);
            }
        }
    }

    public function fill(array $data): void
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                (new BrowserFormInteractor($this->page))->fill($data);

                return;
            } catch (Throwable $exception) {
                $this->ready();
                if ($attempt === 3) {
                    throw $exception;
                }
                usleep(500000);
            }
        }
    }

    public function submit(): void
    {
        try {
            if (! $this->execute('submit')) {
                throw new RuntimeException('Visible submit button not found.');
            }
        } catch (Throwable $exception) {
            if (! str_contains($exception->getMessage(), 'context was destroyed') && ! str_contains($exception->getMessage(), 'navigation')) {
                throw $exception;
            }
        }
        $this->ready();
    }

    public function ready(): void
    {
        try {
            $this->page->waitForLoadState('domcontentloaded', ['timeout' => (int) config('filament-test.navigation_timeout_ms', 20000)]);
        } catch (Throwable) {
        }
    }
}
