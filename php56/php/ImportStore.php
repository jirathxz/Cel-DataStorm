<?php
/**
 * LIB-DataStorm · ImportStore
 *
 * Persists a lightweight list of completed conversions/imports to a JSON file
 * so the web UI can show them as a selectable table — with or without a database.
 */
require_once __DIR__ . '/compat56.php';

final class ImportStore
{
    private $file;

    public function __construct($file) {
        $this->file = $file;
    }

    /** @return array<int,array<string,mixed>> newest first */
    public function all() {
        if (!is_file($this->file)) {
            return [];
        }
        $json = json_decode((string) file_get_contents($this->file), true);
        return is_array($json) ? array_values($json) : [];
    }

    public function get($id) {
        foreach ($this->all() as $entry) {
            if (isset($entry['id']) && $entry['id'] === $id) {
                return $entry;
            }
        }
        return null;
    }

    public function add(array $entry) {
        $all = $this->all();
        $entry['id'] = (isset($entry['id']) ? $entry['id'] : bin2hex(random_bytes(6)));
        $entry['created_at'] = (isset($entry['created_at']) ? $entry['created_at'] : date('c'));
        array_unshift($all, $entry);
        $all = array_slice($all, 0, 200); // keep the list bounded
        $this->save($all);
        return $entry;
    }

    public function delete($id) {
        $all = $this->all();
        $filtered = array_values(array_filter($all, static function ($e) use ($id) { return ((isset($e['id']) ? $e['id'] : null)) !== $id; }));
        if (count($filtered) === count($all)) {
            return false;
        }
        $this->save($filtered);
        return true;
    }

    public function count() {
        return count($this->all());
    }

    private function save(array $all) {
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