<?php

namespace App\Domain\Contract;

use DateTimeInterface;
use RuntimeException;
use stdClass;
use Symfony\Component\Yaml\Yaml;

/**
 * The shared API contract (OpenAPI 3.1), copied into resources/contract/ by "npm run contract".
 */
class Contract
{
    private ?string $json = null;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $document = null;

    public function __construct(private readonly ?string $cachePath = null) {}

    /**
     * Absolute path of a file of the contract package, e.g. "api/openapi.yaml".
     */
    public static function path(string $relative): string
    {
        $path = resource_path('contract/'.ltrim(str_replace('\\', '/', $relative), '/'));

        if (! file_exists($path)) {
            throw new RuntimeException("Contract file [{$relative}] is missing from resources/contract. Run npm run build (or npm install && npm run contract).");
        }

        return $path;
    }

    /**
     * The OpenAPI document as an array.
     *
     * @return array<string, mixed>
     */
    public function document(): array
    {
        return $this->document ??= json_decode($this->json(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * The OpenAPI document as decoded JSON objects, keeping empty objects distinct from empty arrays.
     */
    public function documentObject(): stdClass
    {
        return json_decode($this->json(), false, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * The OpenAPI document as JSON, cached in bootstrap/cache and keyed by the hash of the YAML file.
     */
    public function json(): string
    {
        if ($this->json !== null) {
            return $this->json;
        }

        $source = self::path('api/openapi.yaml');
        $hash = hash_file('sha256', $source);
        $cache = $this->cachePath ?? app()->bootstrapPath('cache/comelo-contract.php');

        if (is_file($cache)) {
            $cached = require $cache;

            if (is_array($cached) && ($cached['hash'] ?? null) === $hash && is_string($cached['json'] ?? null)) {
                return $this->json = $cached['json'];
            }
        }

        $parsed = Yaml::parseFile($source, Yaml::PARSE_OBJECT_FOR_MAP | Yaml::PARSE_DATETIME | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE);
        $json = json_encode(self::normalize($parsed), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);

        $this->write($cache, $hash, $json);

        return $this->json = $json;
    }

    /**
     * Turns YAML timestamps back into the strings they were written as.
     */
    private static function normalize(mixed $value): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('His') === '000000' ? $value->format('Y-m-d') : $value->format(DATE_RFC3339);
        }

        if ($value instanceof stdClass) {
            foreach (get_object_vars($value) as $key => $item) {
                $value->{$key} = self::normalize($item);
            }

            return $value;
        }

        if (is_array($value)) {
            return array_map(self::normalize(...), $value);
        }

        return $value;
    }

    private function write(string $cache, string $hash, string $json): void
    {
        $contents = '<?php return '.var_export(['hash' => $hash, 'json' => $json], true).';'.PHP_EOL;
        $temporary = $cache.'.'.bin2hex(random_bytes(4)).'.tmp';

        if (@file_put_contents($temporary, $contents) !== false) {
            @rename($temporary, $cache);
            @unlink($temporary);
        }
    }
}
