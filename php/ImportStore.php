<?php
/**
 * LIB-DataStorm · ImportStore
 *
 * Persists a lightweight list of completed conversions/imports to a JSON file
 * so the web UI can show them as a selectable table — with or without a database.
 */
declare(strict_types=1);

final class ImportStore
{
    public function __construct(private string $file) {}

    /** @return array<int,array<string,mixed>> newest first */
    public function all(): array
    {
        if (!is_file($this->file)) {
            return [];
        }
        $json = json_decode((string) file_get_contents($this->file), true);
        return is_array($json) ? array_values($json) : [];
    }

    public function get(string $id): ?array
    {
        foreach ($this->all() as $entry) {
            if (isset($entry['id']) && $entry['id'] === $id) {
                return $entry;
            }
        }
        return null;
    }

    public function add(array $entry): array
    {
        $all = $this->all();
        $entry['id'] = $entry['id'] ?? bin2hex(random_bytes(6));
        $entry['created_at'] = $entry['created_at'] ?? date('c');
        array_unshift($all, $entry);
        $all = array_slice($all, 0, 200); // keep the list bounded
        $this->save($all);
        return $entry;
    }

    public function delete(string $id): bool
    {
        $all = $this->all();
        $filtered = array_values(array_filter($all, static fn ($e) => ($e['id'] ?? null) !== $id));
        if (count($filtered) === count($all)) {
            return false;
        }
        $this->save($filtered);
        return true;
    }

    public function count(): int
    {
        return count($this->all());
    }

    private function save(array $all): void
    {
        $dir = dirname($this->file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $tmp = $this->file . '.tmp';
        $json = json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (file_put_contents($tmp, $json, LOCK_EX) === false) {
            throw new RuntimeException('Cannot write import registry: ' . $this->file);
        }
        @rename($tmp, $this->file);
    }
}