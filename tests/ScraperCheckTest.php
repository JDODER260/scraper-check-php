<?php

declare(strict_types=1);

namespace ScraperCheck\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ScraperCheck\Answer;
use ScraperCheck\FileStore;
use ScraperCheck\Lists\Both;
use ScraperCheck\Lists\ListsWriter;
use ScraperCheck\Lists\Refused;
use ScraperCheck\Middleware;
use ScraperCheck\Page;
use ScraperCheck\Request;
use ScraperCheck\ScraperCheck;
use ScraperCheck\SettingsError;
use ScraperCheck\Store;
use ScraperCheck\Testing;

final class ScraperCheckTest extends TestCase
{
    /** @var list<string> */
    private array $said = [];

    private function make(array $settings = [], ?\Closure $ask = null, ?\Closure $clock = null): ScraperCheck
    {
        $log = function (string $level, string $text): void {
            $this->said[] = "$level $text";
        };

        return new ScraperCheck([...Testing::settings(), 'log' => $log, ...$settings], $clock, $ask ?? Testing::provider());
    }

    private static function visit(string $address = Testing::HOME, string $target = '/some-page/', string $method = 'GET', array $headers = [], ?string $body = null, string $prefix = ''): Request
    {
        if ($body !== null) {
            [$method, $headers['Content-Type']] = ['POST', 'application/x-www-form-urlencoded'];
        }

        return new Request($method, $target, true, '127.0.0.1', [...Testing::BROWSER, 'X-Real-IP' => $address, ...$headers], $prefix, body: static fn (int $most): string => substr((string) $body, 0, $most));
    }

    private static function header(Answer $answer, string $name): ?string
    {
        foreach ($answer->headers as [$one, $value]) {
            if ($one === $name) {
                return $value;
            }
        }

        return null;
    }

    public function testAskedPassedAndNotAskedAgain(): void
    {
        $passed = [];
        $check = $this->make(['on_passed' => static function ($native, string $why) use (&$passed): void {
            $passed[] = $why;
        }]);
        self::assertNull($check->check(self::visit()));
        $asked = $check->check(self::visit(Testing::CLOUD, '/a?b=1&c=<x>'));
        self::assertSame([403, true], [$asked->status, $asked->asking]);
        self::assertStringContainsString('name="next" value="/a?b=1&amp;c=&lt;x&gt;"', $asked->body);
        self::assertStringContainsString('name="why" value="cloud"', $asked->body);
        self::assertStringContainsString('no-store', (string) self::header($asked, 'Cache-Control'));
        self::assertSame((string) strlen($asked->body), self::header($asked, 'Content-Length'));
        foreach (['bad', ''] as $token) {
            self::assertSame(403, $check->check(self::visit(Testing::CLOUD, '/are-you-human/', body: "cf-turnstile-response=$token&next=/a"))->status);
        }
        $good = $check->check(self::visit(Testing::CLOUD, '/are-you-human/', body: 'cf-turnstile-response=good&next=/caf%C3%A9?x=1&why=cloud'));
        self::assertSame([303, '/caf%C3%A9?x=1', ['cloud']], [$good->status, self::header($good, 'Location'), $passed]);
        self::assertMatchesRegularExpression('/^scraper_check_pass=v1\.[0-9a-f]{16}\.\d+\.[0-9a-f]{64}; Path=\/; Max-Age=43200; HttpOnly; SameSite=Lax; Secure$/', (string) self::header($good, 'Set-Cookie'));
        self::assertNull($check->check(self::visit(Testing::CLOUD, headers: ['Cookie' => explode(';', (string) self::header($good, 'Set-Cookie'))[0]])));
        self::assertSame([['cloud' => 1, 'passed' => 1, 'ok-cloud' => 1]], array_values($check->watcher->totals(1)));
    }

    public function testTheChecksOwnPage(): void
    {
        $check = $this->make(['contact' => 'help@example.com']);
        $page = $check->check(self::visit(target: '/are-you-human/?next=/x', headers: ['Accept-Language' => 'de']));
        self::assertSame(200, $page->status);
        self::assertStringContainsString('<html lang="de">', $page->body);
        self::assertStringContainsString('href="mailto:help@example.com"', $page->body);
        self::assertStringStartsWith("<!doctype html>\n<html", $page->body);
        self::assertSame('text/css; charset=utf-8', self::header($check->check(self::visit(target: '/are-you-human/style.css')), 'Content-Type'));
        self::assertSame(['', 405], [$check->check(self::visit(target: '/are-you-human', method: 'HEAD'))->body, $check->check(self::visit(target: '/are-you-human', method: 'PUT'))->status]);
        self::assertSame('/', self::header($check->check(self::visit(target: '/are-you-human/', body: 'cf-turnstile-response=good&next=//evil.example')), 'Location'));
        self::assertStringContainsString('action="/shop/are-you-human/"', $check->check(self::visit(Testing::CLOUD, '/shop/x', prefix: '/shop'))->body);
        $own = $this->make(['template' => static fn (Page $page): string => "mine $page->siteKey"]);
        self::assertSame('mine site-key', $own->check(self::visit(Testing::CLOUD))->body);
        $off = $this->make(['enabled' => false]);
        self::assertSame('/x', self::header($off->check(self::visit(target: '/are-you-human/?next=/x')), 'Location'));
    }

    public function testAPersonCanAlwaysGoOn(): void
    {
        $form = 'cf-turnstile-response=x&next=/a';
        foreach ([static fn () => throw new \RuntimeException('down'), static fn (): array => ['success' => false, 'error-codes' => ['invalid-input-secret']]] as $ask) {
            self::assertSame(303, $this->make([], $ask)->check(self::visit(Testing::CLOUD, '/are-you-human/', body: $form))->status);
        }
        $broken = $this->createStub(Store::class);
        foreach (['add', 'incr', 'get', 'set'] as $method) {
            $broken->method($method)->willThrowException(new \RuntimeException('no store'));
        }
        $check = $this->make(['store' => $broken]);
        self::assertNull($check->check(self::visit(Testing::CLOUD)));
        self::assertNotNull(self::header($check->check(self::visit(Testing::CLOUD, '/are-you-human/', body: 'cf-turnstile-response=good')), 'Set-Cookie'));
        self::assertNull($this->make(['signed_in' => static fn () => throw new \RuntimeException('broken')])->check(self::visit(Testing::CLOUD)));
        self::assertStringNotContainsString('secret-key', implode($this->said));
        self::assertCount(5, $this->said, implode("\n", $this->said));
    }

    public function testFileStore(): void
    {
        $now = 1000.0;
        $folder = Testing::folder();
        $clock = static function () use (&$now): float {
            return $now;
        };
        $store = new FileStore($folder, 256, $clock);
        self::assertSame([true, false, 'a'], [$store->add('k', 'a', 10), $store->add('k', 'b', 10), $store->get('k')]);
        self::assertSame([1, 2, 3], [$store->incr('n', 10), $store->incr('n', 10), (new FileStore($folder, 256, $clock))->incr('n', 10)]);
        $now = 1010.0;
        self::assertSame([null, 1, true], [$store->get('k'), $store->incr('n', 10), $store->add('k', 'c', 10)]);
        $store->set('scraper_check:watched:1.2.3.4', 'w', 99);
        for ($i = 0; $i < 2000; $i++) {
            $store->set("page$i", 'x', 99);
        }
        self::assertSame(['w', 'x', null], [$store->get('scraper_check:watched:1.2.3.4'), $store->get('page1999'), $store->get('page0')]);
        $store->delete('page1999');
        self::assertNull($store->get('page1999'));
        self::assertLessThanOrEqual(129, count(glob("$folder/*") ?: []));
        self::assertStringStartsWith('<?php exit; ?>', (string) file_get_contents((glob("$folder/kept-*") ?: [])[0]));
        file_put_contents((glob("$folder/kept-*") ?: [])[0], 'rubbish');
        self::assertNull($store->get('scraper_check:watched:1.2.3.4'));
    }

    public function testCountingFromManyProcesses(): void
    {
        $folder = Testing::folder();
        $code = 'require $argv[1]; $s = new ScraperCheck\FileStore($argv[2]); for ($i = 0; $i < 200; $i++) $s->incr("n", 60);';
        $running = [];
        for ($i = 0; $i < 4; $i++) {
            $running[] = proc_open([PHP_BINARY, '-r', $code, dirname(__DIR__) . '/autoload.php', $folder], [], $pipes);
        }
        foreach ($running as $process) {
            self::assertSame(0, proc_close($process));
        }
        self::assertSame('800', (new FileStore($folder))->get('n'));
    }

    public function testUpdatingTheLists(): void
    {
        $file = Testing::folder() . '/addresses.bin';
        $owners = static fn (): string => "16909056,16909311,64500,\"Hetzner Online GmbH\"\n16909312,16909567,64501,\"Mullvad VPN AB\"";
        $lists = [
            'home' => static function (): string {
                $rows = ['0,1300000000,US'];
                for ($i = 0; $i < 10_100; $i++) {
                    $first = bcmul((string) (0x2600 * 2 ** 48 + $i * 2), bcpow('2', '64'));
                    $rows[] = "$first," . bcadd($first, '5') . ',US';
                }

                return implode("\n", $rows);
            },
            'lines' => static fn (): string => implode("\n", array_map(static fn (int $i): string => '3.' . ($i >> 8) . '.' . ($i & 255) . '.0/25', range(0, 1100))),
            'prefixes' => static fn (): string => '{"prefixes": [{"ipv4Prefix": "66.249.64.0/27"}]}',
            'aws' => static fn (): string => '{"prefixes": [{"ip_prefix": "3.4.0.0/16"}], "ipv6_prefixes": []}',
            'oracle' => static fn (): string => '{"regions": [{"cidrs": [{"cidr": "9.9.9.0/24"}]}]}',
            'hosting' => $owners,
            'vpn' => $owners,
        ];
        $formats = array_column(\ScraperCheck\Data::read('sources'), 'format', 'url');
        $broken = '';
        $fetch = static function (string $url) use ($lists, $formats, &$broken) {
            if ($broken !== '' && str_contains($url, $broken)) {
                throw new \RuntimeException('the server said 500');
            }
            $into = fopen('php://temp', 'w+b');
            fwrite($into, $lists[$formats[$url]]());

            return $into;
        };
        $check = new ScraperCheck([...Testing::settings(), 'lists_file' => $file], fetch: $fetch);
        self::assertFalse($check->isOn());
        self::assertGreaterThan(20, count($check->updateLists()));
        self::assertTrue($check->isOn());
        self::assertNotNull($check->check(self::visit('1.2.3.4')));
        $before = md5_file($file);
        $broken = 'googlebot';
        try {
            $check->updateLists();
            self::fail('it was taken');
        } catch (Refused $e) {
            self::assertStringContainsString('the old file is kept', $e->getMessage());
        }
        self::assertSame($before, md5_file($file));
        self::assertSame([], array_filter(glob(dirname($file) . '/*.part') ?: []));
        $check->lists->close();       // Windows replaces no file that is open
        ListsWriter::save($file, ['search' => Both::of(['1.1.1.1'])], [], time() - 40 * 86400);
        self::assertStringContainsString('over 30 days old', implode($check->worries()));
    }

    public function testMistakesInTheSettings(): void
    {
        try {
            $this->make(['siteKey' => 'x', 'pages_a_minute' => 0, 'exempt_paths' => 'x', 'enabled' => 1]);
            self::fail('it was taken');
        } catch (SettingsError $e) {
            self::assertSame(4, substr_count($e->getMessage(), "\n") + 1, $e->getMessage());
            self::assertStringContainsString("It is called 'site_key'", $e->getMessage());
        }
        try {
            $this->make(['exempt_paths' => ['api/'], 'allow_ips' => ['1.2.3'], 'provider' => 'x', 'address_header' => 'HTTP_X_REAL_IP', 'human_path' => 'x', 'lists_off' => ['Googlebot']]);
            self::fail('it was taken');
        } catch (SettingsError $e) {
            self::assertSame(6, substr_count($e->getMessage(), "\n") + 1, $e->getMessage());
            self::assertStringContainsString("'X-Real-Ip'", $e->getMessage());
        }
    }

    public function testPsr15(): void
    {
        $psr = new Psr17Factory();
        $middleware = new Middleware($this->make(), $psr, $psr);
        $pages = new class ($psr) implements RequestHandlerInterface {
            public function __construct(private Psr17Factory $psr)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->psr->createResponse()->withBody($this->psr->createStream('the page'));
            }
        };
        $ask = static fn (string $address, string $target = '/x?a=1', string $body = ''): ResponseInterface => $middleware->process(new ServerRequest(
            $body === '' ? 'GET' : 'POST', "https://shop.example$target",
            [...Testing::BROWSER, 'X-Real-IP' => $address, 'Content-Type' => 'application/x-www-form-urlencoded'], $body, '1.1', ['REMOTE_ADDR' => '127.0.0.1']
        ), $pages);
        self::assertSame('the page', (string) $ask(Testing::HOME)->getBody());
        self::assertStringContainsString('value="/x?a=1"', (string) $ask(Testing::CLOUD)->getBody());
        self::assertSame(303, $ask(Testing::CLOUD, '/are-you-human/', 'cf-turnstile-response=good')->getStatusCode());
    }

    public function testInFrontOfAPlainSite(): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $where = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        $server = proc_open([PHP_BINARY, '-S', $where, __DIR__ . '/site.php'], [2 => ['file', DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null', 'w']], $pipes);
        try {
            $get = static function (string $address, string $target, string $body = '', string $cookie = '') use ($where): array {
                $headers = [...Testing::BROWSER, 'X-Real-IP' => $address, 'Cookie' => $cookie, 'Content-Type' => 'application/x-www-form-urlencoded'];
                $context = stream_context_create(['http' => [
                    'method' => $body === '' ? 'GET' : 'POST', 'content' => $body, 'ignore_errors' => true, 'follow_location' => 0,
                    'header' => array_map(static fn (string $name, string $value): string => "$name: $value", array_keys($headers), $headers),
                ]]);
                for ($try = 0; !($file = @fopen("http://$where$target", 'rb', false, $context)) && $try < 50; $try++) {
                    usleep(100_000);
                }

                return [implode("\n", stream_get_meta_data($file)['wrapper_data']), (string) stream_get_contents($file)];
            };
            self::assertSame('the page', $get(Testing::HOME, '/x')[1]);
            [$headers, $page] = $get(Testing::CLOUD, '/x?a=1');
            self::assertStringContainsString(' 403 ', $headers);
            self::assertStringContainsString("frame-src 'self' https://challenges.cloudflare.com", $headers);
            self::assertStringContainsString('value="/x?a=1"', $page);
            [$headers] = $get(Testing::CLOUD, '/are-you-human/', 'cf-turnstile-response=good&next=/x');
            self::assertMatchesRegularExpression('~ 303 [\s\S]*Set-Cookie: (scraper_check_pass=[^;]+)~', $headers);
            preg_match('/scraper_check_pass=[^;]+/', $headers, $cookie);
            self::assertSame('the page', $get(Testing::CLOUD, '/x', cookie: $cookie[0])[1]);
        } finally {
            proc_terminate($server);
            proc_close($server);
        }
    }
}
