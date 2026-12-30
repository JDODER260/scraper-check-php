<?php

declare(strict_types=1);

namespace ScraperCheck;

/**
 * For tests, yours too: made-up visitors who are in the small lists file of these tests, and a provider that needs no internet.
 */
final class Testing
{
    public const LISTS = __DIR__ . '/../data/test-lists.bin';
    public const HOME = '8.20.30.40';
    public const CLOUD = '3.10.20.30';
    public const GOOGLE = '66.249.64.5';
    public const BROWSER = [
        'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/143.0.0.0 Safari/537.36',
        'Accept-Language' => 'en-US,en;q=0.9',
        'Sec-Fetch-Mode' => 'navigate',
    ];

    /**
     * Settings that switch the check on. Send the visitor's address in X-Real-IP.
     *
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        return ['site_key' => 'site-key', 'secret_key' => 'secret-key', 'lists_file' => self::LISTS, 'address_header' => 'X-Real-IP', 'store' => new FileStore(self::folder())];
    }

    /**
     * The token "good" passes, and no other.
     */
    public static function provider(): \Closure
    {
        return static fn (string $url, array $fields): array => ['success' => $fields['response'] === 'good'];
    }

    /**
     * An empty folder that goes when PHP ends.
     */
    public static function folder(): string
    {
        $folder = sys_get_temp_dir() . '/scraper-check-' . bin2hex(random_bytes(6));
        mkdir($folder);
        register_shutdown_function(static function () use ($folder): void {
            array_map(unlink(...), array_filter(glob("$folder/*") ?: [], is_file(...)));
            @rmdir($folder);
        });

        return $folder;
    }
}
