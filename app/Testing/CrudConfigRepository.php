<?php

declare(strict_types=1);

namespace Modules\FilamentTest\Testing;

use JsonException;
use RuntimeException;

final class CrudConfigRepository
{
    public function __construct(private readonly string $path) {}

    public function resolve(array $context): array
    {
        $contents = file_get_contents($this->path) ?: throw new RuntimeException("CRUD config [{$this->path}] could not be loaded.");
        $config = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($config)) {
            throw new JsonException("CRUD config [{$this->path}] must contain a JSON object.");
        }

        return $this->interpolate($config, $context);
    }

    private function interpolate(mixed $value, array $context): mixed
    {
        if (is_array($value)) {
            $resolved = [];
            foreach ($value as $key => $item) {
                $resolved[$this->interpolate($key, $context)] = $this->interpolate($item, $context);
            }

            return $resolved;
        }

        if (! is_string($value)) {
            return $value;
        }

        if (preg_match('/^\{\{(\w+)\}\}$/', $value, $match)) {
            return $context[$match[1]] ?? $value;
        }

        return strtr($value, array_combine(
            array_map(fn (string $key): string => '{{'.$key.'}}', array_keys($context)),
            array_map(fn (mixed $item): string => (string) $item, array_values($context)),
        ));
    }
}
