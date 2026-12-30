<?php

declare(strict_types=1);

namespace ScraperCheck;

/**
 * bin/scraper-check: reads the command line and writes the answers.
 */
final class Program
{
    /**
     * @param list<string> $args without the program's own name
     */
    public static function main(array $args): int
    {
        ini_set('memory_limit', '256M');
        $settings = $words = [];
        $delete = false;
        try {
            foreach ($args as $arg) {
                if (str_starts_with($arg, '--config=')) {
                    $settings = [...Settings::fromFile(substr($arg, 9)), ...$settings];
                } elseif (str_starts_with($arg, '--lists-file=')) {
                    $settings['lists_file'] = substr($arg, 13);
                } elseif ($arg === '--delete') {
                    $delete = true;
                } else {
                    $words[] = $arg;
                }
            }
            $say = static function (string $text): void {
                echo $text, PHP_EOL;
            };
            $check = new ScraperCheck($settings);

            return Cli::run($check, $words[0] ?? '', $words[1] ?? '', $words[2] ?? '', $delete, $say);
        } catch (SettingsError $e) {
            fwrite(STDERR, $e->getMessage() . PHP_EOL);

            return 2;
        }
    }
}
