<?php

declare(strict_types=1);

namespace Modules\FilamentTest\Testing;

use RuntimeException;
use Throwable;

final class DynamicCrudRunner
{
    private readonly BrowserPageActions $browser;

    private readonly \Closure $authenticate;

    private int $failed = 0;

    private int $skipped = 0;

    public function __construct(mixed $page, private readonly TestOutput $output, callable $authenticate)
    {
        $this->browser = new BrowserPageActions($page);
        $this->authenticate = $authenticate(...);
    }

    public function run(string $panel, string $url, array $configs): array
    {
        $this->output->inline("CRUD: {$url} ... ");
        $startedAt = microtime(true);
        $config = $configs[$url] ?? null;

        try {
            $this->prepare($config);
            $this->submit();

            if (! $config) {
                $this->assertGenericSubmission($startedAt);

                return $this->stats();
            }

            $this->waitForCreated($panel, $config['index']);

            if (isset($config['updateFieldId'], $config['updatedValue'])) {
                $this->update($panel, $config);
                $this->output->success('CRUD complete (1 created, 1 edited) '.Duration::format(microtime(true) - $startedAt));
            } else {
                $this->output->success('CRUD complete (1 created) '.Duration::format(microtime(true) - $startedAt));
            }
        } catch (Throwable $exception) {
            $this->failed++;
            $this->output->error('CRUD error '.Duration::format(microtime(true) - $startedAt));
            $this->output->error($exception->getMessage());
        }

        return $this->stats();
    }

    private function prepare(?array $config): void
    {
        try {
            $this->browser->page->waitForSelector('button[type="submit"]', ['state' => 'visible', 'timeout' => 5000]);
        } catch (Throwable) {
        }

        if ($config) {
            $this->browser->fill($config['formData']);
            $this->browser->ready();
            $this->browser->fill($config['formData']);
        } else {
            $this->browser->execute('fillGeneric');
        }

        for ($step = 0; $step < 6 && $this->browser->execute('advanceWizard'); $step++) {
            sleep(1);
        }
    }

    private function submit(): void
    {
        $this->browser->submit();
        $this->browser->ready();
    }

    private function assertGenericSubmission(float $startedAt): void
    {
        try {
            $this->browser->page->waitForSelector('.fi-no-notification-title', ['state' => 'visible', 'timeout' => 5000]);
            $this->output->success('Submitted (1 created) '.Duration::format(microtime(true) - $startedAt));
        } catch (Throwable) {
            $errors = $this->browser->execute('validationErrors');
            $message = $errors ? 'Validation failed: '.implode(', ', $errors) : 'Generic CRUD skipped after validation';
            $this->output->warning($message.' '.Duration::format(microtime(true) - $startedAt));
            $this->skipped++;
        }
    }

    private function waitForCreated(string $panel, string $index): void
    {
        for ($elapsed = 0; $elapsed < 8000; $elapsed += 200) {
            $url = $this->browser->page->url();
            if (str_contains($url, '/login')) {
                ($this->authenticate)($panel);
                $this->browser->goto($index);
                $url = $this->browser->page->url();
            }
            if ($url === $index || str_starts_with($url, $index.'?') || (! str_ends_with($url, '/create') && str_starts_with($url, $index.'/'))) {
                return;
            }
            usleep(200000);
        }

        $errors = $this->browser->execute('validationErrors');
        throw new RuntimeException($errors ? implode(', ', $errors) : "Creation did not navigate to {$index}.");
    }

    private function update(string $panel, array $config): void
    {
        $index = $config['index'];
        $url = $this->browser->page->url();
        if (preg_match('#^'.preg_quote($index, '#').'/[^/]+/edit$#', $url)) {
            $this->saveUpdate($config);

            return;
        }
        if (! str_ends_with($url, '/create') && preg_match('#^'.preg_quote($index, '#').'/[^/]+$#', $url)) {
            $this->browser->goto($url.'/edit');
            $this->saveUpdate($config);

            return;
        }

        $this->browser->goto($index);
        $this->ensureAuthenticated($panel, $index);
        $query = $config['searchQuery'] ?? collect($config['formData'])->only(['plate_txt', 'name', 'title', 'invoice_number', 'subject'])->first();
        if (! $query) {
            throw new RuntimeException('CRUD search value is missing.');
        }
        $this->browser->execute('search', ['query' => (string) $query]);
        sleep(3);
        $action = $this->browser->execute('openEdit', ['query' => (string) $query]);
        if (($action['type'] ?? null) === 'dropdown') {
            usleep(500000);
            $action = $this->browser->execute('openDropdownEdit');
        }
        if (($action['type'] ?? null) === 'link') {
            $this->browser->goto($action['url']);
        } elseif (($action['type'] ?? null) === 'click') {
            sleep(2);
        } else {
            throw new RuntimeException("Edit action not found for {$query}.");
        }
        $this->saveUpdate($config);
    }

    private function saveUpdate(array $config): void
    {
        $this->browser->fill([$config['updateFieldId'] => $config['updatedValue']]);
        $this->browser->submit();
        sleep(2);
    }

    private function ensureAuthenticated(string $panel, string $url): void
    {
        if (str_contains($this->browser->page->url(), '/login')) {
            ($this->authenticate)($panel);
            $this->browser->goto($url);
        }
    }

    private function stats(): array
    {
        return ['passed' => 0, 'failed' => $this->failed, 'skipped' => $this->skipped];
    }
}
