<?php

declare(strict_types=1);

namespace Modules\FilamentTest\Testing;

use RuntimeException;

final class BrowserFormInteractor
{
    private readonly string $script;

    public function __construct(private readonly mixed $page)
    {
        $this->script = file_get_contents(dirname(__DIR__, 2).'/resources/playwright/fill-form.js')
            ?: throw new RuntimeException('Filament form script could not be loaded.');
    }

    public function fill(array $data): void
    {
        $this->page->evaluate($this->script, $data);
    }
}
