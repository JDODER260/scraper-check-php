<?php

declare(strict_types=1);

namespace ScraperCheck\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ScraperCheck\Csp;
use ScraperCheck\FileStore;
use ScraperCheck\Lists\Address;
use ScraperCheck\Lists\Lists;
use ScraperCheck\Lists\Number;
use ScraperCheck\Lists\Sources;
use ScraperCheck\Names;
use ScraperCheck\Page;
use ScraperCheck\Passes;
use ScraperCheck\Request;
use ScraperCheck\ScraperCheck;
use ScraperCheck\Testing;
use ScraperCheck\Watcher;

/**
 * The cases every language's version answers alike. django-scraper-check gave the answers.
 */
final class ConformanceTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function cases(): array
    {
        static $cases;

        return $cases ??= json_decode((string) file_get_contents(__DIR__ . '/conformance.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function visits(): iterable
    {
        foreach (self::cases()['why'] as $i => $case) {
            yield "$i {$case['name']}" => [$case];
        }
    }

    private static function make(array $case, array $more = []): ScraperCheck
    {
        $settings = [...self::cases()['base_settings'], ...$case['settings']];
        if ($settings['lists_file'] !== '') {
            $settings['lists_file'] = Testing::LISTS;
        }

        return new ScraperCheck([...$settings, 'store' => new FileStore(Testing::folder()), 'log' => static fn () => null, ...$more]);
    }

    #[DataProvider('visits')]
    public function testWhoIsAsked(array $case): void
    {
        $asked = [];
        $check = self::make($case, [
            'signed_in' => static fn (array $step): bool => $step['signed_in'],
            'on_asked' => static function (array $step, string $why) use (&$asked): void {
                $asked[] = $why;
            },
        ]);
        foreach ($case['steps'] as $i => $step) {
            $cookies = $step['cookies'];
            if ($step['pass']) {
                $text = 'v1.' . substr(hash('sha256', $step['pass']), 0, 16) . '.99999999999';
                $cookies[Passes::COOKIE] = "$text." . Passes::signature('secret-key', $text);
            }
            $cookie = implode('; ', array_map(static fn (string $name, string $value): string => "$name=$value", array_map(strval(...), array_keys($cookies)), $cookies));
            $asked = [];
            $answer = $check->check(new Request($step['method'], $step['path'], $step['https'], $step['remote'], [...$step['headers'], 'cookie' => $cookie], native: $step));
            self::assertSame($step['why'], $asked[0] ?? null, "visit $i");
            self::assertSame($step['why'] !== null, $answer !== null, "visit $i");
        }
    }

    public function testWhoseAddress(): void
    {
        foreach (self::cases()['visitor'] as $case) {
            $check = self::make($case, ['address_header' => $case['address_header']]);
            [$found] = $check->trace(new Request('GET', '/', remote: $case['remote'], headers: $case['headers']));
            self::assertSame($case['visitor'], $found?->text(), (string) json_encode($case));
        }
    }

    public function testReadingTheLists(): void
    {
        foreach (self::cases()['reading'] as $case) {
            $file = fopen('php://memory', 'w+b');
            fwrite($file, $case['text']);
            $both = Sources::read($case['format'], $file, ['US'], new Names());
            $found = ['4' => [], '6' => []];
            foreach ($both->four->rows() as $first => $last) {
                $found['4'][] = [(string) $first, (string) $last];
            }
            foreach ($both->six->rows() as $first => $last) {
                $found['6'][] = [sprintf('%u', Number::sixFromBits($first)), sprintf('%u', Number::sixFromBits($last))];
            }
            self::assertSame($case['spans'], $found, $case['format']);
        }
    }

    public function testTheSmallOnes(): void
    {
        $cases = self::cases();
        $all = [
            'hidden' => Watcher::isHidden(...),
            'local' => static fn (string $text): bool => Lists::isLocal(Address::parse($text)),
            'parse' => static fn (string $text): ?string => Address::parse($text)?->text(),
            'contact' => Page::contactLink(...),
            'next' => Page::nextPath(...),
            'language' => Page::language(...),
        ];
        foreach ($all as $part => $answer) {
            self::assertNotEmpty($cases[$part]);
            foreach ($cases[$part] as $text => $said) {
                self::assertSame($said, $answer((string) $text), "$part: $text");
            }
        }
        foreach ($cases['mostly_without'] as $case) {
            self::assertSame($case['program'], Watcher::mostlyWithout($case['without'], $case['kept'], $case['seconds']));
        }
        foreach ($cases['csp'] as $case) {
            self::assertSame($case['after'], Csp::withCheck(Csp::read($case['before'])));
        }
        foreach ($cases['pass'] as $case) {
            self::assertSame($case['id'], Passes::read($case['secret'], $case['cookie'], $case['now']), $case['cookie']);
        }
    }

    public function testNames(): void
    {
        foreach (self::cases()['names'] as $case) {
            try {
                Names::checked($case['names'] ?? \ScraperCheck\Data::read('names'));
                $ok = true;
            } catch (\UnexpectedValueException) {
                $ok = false;
            }
            self::assertSame($case['ok'], $ok, $case['what']);
        }
    }

    public function testNothingWasForgotten(): void
    {
        $done = ['about', 'base_settings', 'why', 'visitor', 'reading', 'hidden', 'local', 'parse', 'contact', 'next', 'language', 'mostly_without', 'csp', 'pass', 'names'];
        self::assertSame([], array_diff(array_keys(self::cases()), $done));
    }
}
