<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

final readonly class Config
{
    /**
     * @param array<string, array<string, mixed>> $items
     */
    public function __construct(
        private array $items,
    ) {
    }

    public static function fromDirectory(string $directory): self
    {
        if (!is_dir($directory) || !is_readable($directory)) {
            throw new RuntimeException('Configuration directory does not exist or is not readable.');
        }

        $entries = scandir($directory);
        if ($entries === false) {
            throw new RuntimeException('Unable to read configuration directory.');
        }

        $baseDir = rtrim($directory, DIRECTORY_SEPARATOR);
        $items = [];
        foreach ($entries as $entry) {
            $loaded = self::loadEntry($baseDir, $entry);
            if ($loaded !== null) {
                $items[$loaded[0]] = $loaded[1];
            }
        }

        return new self($items);
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}|null
     */
    private static function loadEntry(string $baseDir, string $entry): ?array
    {
        $file = $baseDir . DIRECTORY_SEPARATOR . $entry;
        if (!str_ends_with($entry, '.php') || !is_file($file)) {
            return null;
        }

        $name = basename($entry, '.php');
        $loaded = self::requireFile($file);
        if (!is_array($loaded)) {
            throw new RuntimeException(sprintf('Config file "%s.php" must return an array.', $name));
        }

        /** @var array<string, mixed> $loaded */
        return [$name, $loaded];
    }

    private static function requireFile(string $filePath): mixed
    {
        return require $filePath;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $current = $this->items;

        foreach ($segments as $segment) {
            if (!is_array($current) || !array_key_exists($segment, $current)) {
                return $default;
            }
            $current = $current[$segment];
        }

        return $current;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->get($key, $default);

        return is_string($value) ? $value : $default;
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->get($key, $default);

        return is_int($value) ? $value : $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key, $default);

        return is_bool($value) ? $value : $default;
    }

    /**
     * @param array<mixed> $default
     * @return array<mixed>
     */
    public function array(string $key, array $default = []): array
    {
        $value = $this->get($key, $default);

        return is_array($value) ? $value : $default;
    }
}
