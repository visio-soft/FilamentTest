<?php

declare(strict_types=1);

namespace Modules\FilamentTest\Testing;

use Illuminate\Support\Facades\Route;
use Playwright\Configuration\PlaywrightConfig;
use Playwright\PlaywrightFactory;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Throwable;

class FilamentTestEngine
{
    public mixed $playwright = null;

    public mixed $browser = null;

    public mixed $context = null;

    public mixed $page = null;

    protected string $baseUrl;

    protected bool $headed;

    protected bool $fast;

    protected TestOutput $output;

    protected int $passed = 0;

    protected int $failed = 0;

    protected int $skipped = 0;

    private array $panels = [];

    public function __construct(
        bool $headed = false,
        ?callable $outputCallback = null,
        bool $fast = false,
        ?string $baseUrl = null,
    ) {
        $this->baseUrl = rtrim($baseUrl ?? config('filament-test.base_url', config('app.url')), '/');
        $this->headed = $headed;
        $this->fast = $fast;
        $this->output = new TestOutput($outputCallback ?? fn (string $line, bool $newLine = true) => $newLine ? print ($line."\n") : print $line);
    }

    public function registerPanel(
        string $name,
        string $path,
        string $email,
        string $password,
        array $routeParameters = [],
        array $excludedRoutes = ['login', 'logout'],
    ): void {
        $this->panels[$name] = compact('path', 'email', 'password', 'routeParameters', 'excludedRoutes');
    }

    public function boot(): void
    {
        $node = (new ExecutableFinder)->find('node');
        if (! $node) {
            throw new RuntimeException('Node.js not found. Install Node.js to run browser tests.');
        }

        $timeout = (int) config('filament-test.timeout_ms', 60000);
        $this->playwright = PlaywrightFactory::create(new PlaywrightConfig(nodePath: $node, timeoutMs: $timeout));
        $this->browser = $this->playwright->chromium()->withHeadless(! $this->headed)->launch();
        $this->newBrowserContext();
    }

    public function newBrowserContext(): void
    {
        $this->close($this->context);
        $this->context = $this->browser->newContext([
            'ignoreHTTPSErrors' => (bool) config('filament-test.ignore_https_errors', true),
        ]);
        $this->page = $this->context->newPage();
    }

    public function teardown(): void
    {
        $this->close($this->page);
        $this->close($this->context);
        $this->close($this->browser);
    }

    public function discoverPanelRoutes(string $panel, ?callable $filter = null): array
    {
        $config = $this->panel($panel);
        $prefix = trim($config['path'], '/');

        return collect(Route::getRoutes())
            ->filter(fn ($route) => in_array('GET', $route->methods(), true))
            ->filter(fn ($route) => $route->uri() === $prefix || str_starts_with($route->uri(), $prefix.'/'))
            ->reject(fn ($route) => collect($config['excludedRoutes'])->contains(fn (string $routePart) => str_contains($route->uri(), $routePart)))
            ->filter(fn ($route) => $filter ? $filter($route->uri(), $route) : true)
            ->map(fn ($route) => $this->routeUrl($route->uri(), $config['routeParameters']))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function loginPanel(string $panel, bool $newContext = false): void
    {
        $config = $this->panel($panel);
        if ($newContext) {
            $this->newBrowserContext();
        }

        $this->outInfo("Logging in to {$panel}");
        $this->page->goto($this->baseUrl.'/'.trim($config['path'], '/').'/login');
        if (str_contains($this->page->url(), '/login')) {
            $this->page->locator('input[type="email"]')->fill($config['email']);
            $this->page->locator('input[type="password"]')->fill($config['password']);
            (new BrowserPageActions($this->page))->submit();
            $this->page->waitForSelector(
                config('filament-test.authenticated_selector', '.fi-user-menu-trigger'),
                ['timeout' => (int) config('filament-test.navigation_timeout_ms', 20000)],
            );
        }
        $this->outSuccess("{$panel} login successful");
    }

    public function runPanel(string $panel, array $crudConfig = [], ?callable $filter = null): void
    {
        $routes = $this->discoverPanelRoutes($panel, $filter);
        $this->outSection("Testing {$panel} (".count($routes).' routes)');
        $this->outInfo("Target address: {$this->baseUrl}");
        $this->context->clearCookies();
        $this->loginPanel($panel);

        $this->outSection('Phase 1: Visiting and verifying pages');
        foreach ($routes as $url) {
            $this->testSingleRoute($panel, $url);
        }

        if ($this->fast) {
            $this->outWarning('Phase 2: CRUD operations skipped in fast mode');

            return;
        }

        $this->outSection('Phase 2: Testing CRUD operations');
        foreach ($routes as $url) {
            if (str_ends_with($url, '/create')) {
                $this->runCrudOnly($panel, $url, $crudConfig);
            }
        }
    }

    public function testSingleRoute(string $panel, string $url): void
    {
        $relativePath = ltrim(str_replace($this->baseUrl, '', $url), '/');
        $this->outInline("{$relativePath} ... ");
        $startedAt = microtime(true);

        try {
            $response = $this->page->goto($url, ['timeout' => (int) config('filament-test.navigation_timeout_ms', 20000)]);
            $status = $response->status();
            $content = $this->page->content();
            if ($status >= 400 || str_contains($content, 'Ignition') || str_contains($content, 'Server Error')) {
                $this->failed++;
                $this->outError("{$relativePath} failed (HTTP {$status})");

                return;
            }

            $this->passed++;
            $this->outSuccess('OK '.Duration::format(microtime(true) - $startedAt));
        } catch (Throwable $exception) {
            $this->failed++;
            $this->outError("{$relativePath} exception: {$exception->getMessage()}");
        }
    }

    public function ensureAuthenticated(string $panel, string $url): void
    {
        if (! str_contains($this->page->url(), '/login')) {
            return;
        }

        $this->outWarning("Session lost; re-authenticating to {$panel}");
        $this->loginPanel($panel);
        $this->safeGoto($url);
    }

    public function runCrudOnly(string $panel, string $url, array $crudConfig): void
    {
        try {
            $this->safeGoto($url);
            $this->ensureAuthenticated($panel, $url);
            $runner = new DynamicCrudRunner(
                $this->page,
                $this->output,
                fn (string $target) => $this->loginPanel($target),
            );
            $this->mergeStats($runner->run($panel, $url, $crudConfig));
        } catch (Throwable $exception) {
            $this->failed++;
            $this->outError("CRUD navigation error ({$this->page->url()}): {$exception->getMessage()}");
        }
    }

    public function fillForm(array $data): void
    {
        (new BrowserFormInteractor($this->page))->fill($data);
    }

    public function createRecord(string $url, array $data): void
    {
        (new BrowserRecordInteractor($this->page, $this->output))->create($url, $data);
    }

    public function deleteRecord(string $url, string $query, array $labels = ['delete']): void
    {
        (new BrowserRecordInteractor($this->page, $this->output))->delete($url, $query, $labels);
    }

    public function getStats(): array
    {
        return ['passed' => $this->passed, 'failed' => $this->failed, 'skipped' => $this->skipped];
    }

    protected function mergeStats(array $stats): void
    {
        $this->passed += $stats['passed'];
        $this->failed += $stats['failed'];
        $this->skipped += $stats['skipped'];
    }

    protected function outInline(string $message): void
    {
        $this->output->inline($message);
    }

    protected function outError(string $message): void
    {
        $this->output->error($message);
    }

    protected function outSuccess(string $message): void
    {
        $this->output->success($message);
    }

    protected function outWarning(string $message): void
    {
        $this->output->warning($message);
    }

    protected function outInfo(string $message): void
    {
        $this->output->info($message);
    }

    protected function outSection(string $message): void
    {
        $this->output->section($message);
    }

    private function panel(string $name): array
    {
        return $this->panels[$name] ?? throw new RuntimeException("Filament panel [{$name}] is not registered.");
    }

    private function routeUrl(string $uri, array $parameters): ?string
    {
        if (preg_match_all('/\{([^}?]+)\??}/', $uri, $matches)) {
            foreach ($matches[1] as $parameter) {
                if (! array_key_exists($parameter, $parameters)) {
                    return null;
                }
                $uri = preg_replace('/\{'.preg_quote($parameter, '/').'\??}/', (string) $parameters[$parameter], $uri);
            }
        }

        return $this->baseUrl.'/'.ltrim($uri, '/');
    }

    private function safeGoto(string $url): void
    {
        (new BrowserPageActions($this->page))->goto($url);
    }

    private function close(mixed $resource): void
    {
        try {
            $resource?->close();
        } catch (Throwable) {
        }
    }
}
