<?php

declare(strict_types=1);

namespace Modules\FilamentTest\Testing;

use Throwable;

final class BrowserRecordInteractor
{
    private readonly BrowserPageActions $browser;

    public function __construct(mixed $page, private readonly TestOutput $output)
    {
        $this->browser = new BrowserPageActions($page);
    }

    public function create(string $url, array $data): void
    {
        $this->browser->goto($url);
        for ($attempt = 0; $attempt < 10 && ! $this->browser->execute('alpineReady'); $attempt++) {
            usleep(500000);
        }
        try {
            $this->browser->page->waitForSelector('button[type="submit"]', ['state' => 'visible', 'timeout' => 5000]);
        } catch (Throwable) {
        }
        $this->browser->fill($data);
        usleep(500000);
        $this->browser->submit();
        sleep(5);
        $errors = $this->browser->execute('validationErrors');
        if ($errors) {
            $path = base_path('storage/logs/create_error.png');
            $this->output->error('Validation failed: '.implode(', ', $errors));
            try {
                $this->browser->page->screenshot($path);
                $this->output->info("Screenshot saved to {$path}");
            } catch (Throwable) {
            }
        }
    }

    public function delete(string $url, string $query, array $labels): void
    {
        $this->browser->goto($url);
        sleep(2);
        $this->browser->execute('search', ['query' => $query]);
        sleep(3);
        $this->browser->execute('deleteRecord', [
            'query' => $query,
            'labels' => array_map('mb_strtolower', $labels),
        ]);
        sleep(2);
        $this->browser->execute('confirmDelete');
        sleep(3);
    }
}
