# scraper-check for PHP

An **"Are you human?" page for the visitors of your site who look like scrapers and AI crawlers**, and only for them.

Most people never see it. A visitor who does ticks a box once and isn't asked again for 12 hours. **No address is ever blocked**:
everybody gets the check instead, so a real person behind a VPN can go on.

**Take the one for your framework**, if there is one. It brings this along:
[WordPress](https://github.com/JDODER260/wordpress-scraper-check), [Laravel](https://github.com/JDODER260/laravel-scraper-check),
[Symfony](https://github.com/JDODER260/symfony-scraper-check), [Drupal](https://github.com/JDODER260/drupal-scraper-check).

Other languages: [Python](https://github.com/JDODER260/scraper-check-python), [JavaScript](https://github.com/JDODER260/scraper-check-js),
[C# / .NET](https://github.com/JDODER260/scraper-check-dotnet).

## Set it up

```
composer require jdoder260/scraper-check
```

PHP 8.1 or newer, and nothing else. (No Composer? Copy the folder and `require 'scraper-check-php/autoload.php';`)

1. Make two free keys for your site at [Cloudflare Turnstile](https://www.cloudflare.com/products/turnstile/) (or hCaptcha, or reCAPTCHA v2).
   Your site doesn't have to be behind Cloudflare.
2. Put your settings in a file outside the folder your web server shows, `scraper-check.php`:

```php
<?php

return [
    'site_key' => '...',                                 // or SCRAPER_CHECK_SITE_KEY and
    'secret_key' => '...',                               // SCRAPER_CHECK_SECRET_KEY in the environment
    'lists_file' => __DIR__ . '/addresses.bin',          // where the address lists are kept
    'exempt_paths' => ['/api/', '/webhooks/'],           // what programs are meant to use
    'contact' => 'help@example.com',                     // for who can't do the check
];
```

3. At the top of your site's `index.php`, before anything is shown:

```php
require __DIR__ . '/../vendor/autoload.php';

$check = new ScraperCheck\ScraperCheck(require __DIR__ . '/../scraper-check.php');
$check->guard();
```

4. Download the address lists, now and every week (cron). It takes about half a minute and 90 MB of memory:

```
vendor/bin/scraper-check --config=scraper-check.php update-lists
```

Until there are keys and lists, nobody is asked anything. To see who would be asked first, set `only_watch` to `true`.

The check has an address of its own, `/are-you-human/`. If your web server only sends some addresses to `index.php`, let it send that one too.

**Something that speaks PSR-15** (Slim, Mezzio): `new ScraperCheck\Middleware($check, $responseFactory, $streamFactory)`, right before your pages.
**Anything else:** `$answer = $check->check(new ScraperCheck\Request(...))` gives what to send instead of the page, or `null` for "go on".

## Who is asked

Programs that say they are scrapers, addresses of known scrapers, rented servers, VPNs and Tor, browsers that don't send what a real one always
sends, whoever asks for hidden files like `/.env`, and anybody who opens more than 60 different pages in a minute.

**Never asked:** people who are signed in (tell it how, with `signed_in`), whoever passed, the real crawlers of Google, Bing, Apple and DuckDuckGo,
uptime monitors, your own server, and anything but opening a page. When something breaks (the store, the lists, the provider), the visitor gets through.

## Good to know

* **Behind a proxy** (nginx in front of Apache, a load balancer): set `address_header` to the header your proxy writes the visitor's address in, like `X-Real-IP`.
* **Counting** is done in files beside `lists_file`, shared by all of PHP's processes. With several servers: `'store' => new ScraperCheck\RedisStore($redis)`.
* **Content-Security-Policy:** one that was set with `header()` before `guard()` gets the check's box let in, on the check page and only there.
* **A cache in front** (Varnish, a CDN) answers for the pages it kept, and those never reach the check.
* **robots.txt:** `implode("\n", $check->robotsLines())` asks the AI crawlers to stay out.

```
vendor/bin/scraper-check --config=scraper-check.php explain 203.0.113.9       would this address be asked, and why?
vendor/bin/scraper-check --config=scraper-check.php report                    who was asked, day by day
vendor/bin/scraper-check --config=scraper-check.php kept-about 203.0.113.9    what is kept about somebody, --delete takes it away
```

## Settings

```php
'enabled' => true,
// Who draws the check: "turnstile", "hcaptcha" or "recaptcha". The two keys come from them. Without both keys nobody
// is ever asked. Left out: SCRAPER_CHECK_SITE_KEY and SCRAPER_CHECK_SECRET_KEY in the environment.
'provider' => 'turnstile',
'site_key' => '',
'secret_key' => '',
// Where the address lists are saved, outside the folder your web server shows. Without that file nobody is ever asked.
'lists_file' => '',
// true = the update also downloads the newest names of scrapers from django-scraper-check's page on GitHub.
'update_names' => false,
// Lists (by the names in data/sources.json) to leave out, or to add from the ones that are off.
'lists_off' => [],
'lists_on' => [],
// Lists of your own: ['The office VPN' => ['group' => 'vpn', 'url' => 'https://...']]
'extra_lists' => [],
// The header your own proxy writes the visitor's address in: "X-Real-IP", or "X-Forwarded-For", which is read from the
// right. Empty when there is no proxy.
'address_header' => '',
// Proxies of yours with public addresses (a load balancer, a CDN). Private ones needn't be here.
'trusted_proxies' => [],
// false = Cloudflare isn't in front of this site, so whoever comes from there is a program on its servers.
'behind_cloudflare' => true,
// true = count who would be asked, but show the check to nobody.
'only_watch' => false,
// true = also ask everybody from outside home_countries. Update the lists after changing those.
'ask_abroad' => false,
'home_countries' => ['US'],
// Addresses or networks: never asked (your own server's, the office's), and always asked.
'allow_ips' => [],
'ask_ips' => [],
// Parts of a browser's name (User-Agent): always asked, and never asked. Anybody can type a name.
'ask_names' => [],
'allow_names' => [],
// Beginnings of addresses that aren't pages: an API, webhooks, downloads. Never asked.
'exempt_paths' => [],
// The same, for the folders your files (pictures, scripts, styles) are in.
'static_paths' => [],
// Beginnings of addresses that are never taken for hidden files.
'not_hidden' => [],
// A cookie EVERY visitor gets on their first page, if your site has one: who never keeps it is a program.
'visitor_cookie' => '',
// Beginnings of addresses where a visitor with no cookie and no page before it is asked at once. It can ask real people
// who open a link from an email or a message.
'ask_straight_to' => [],
// Different pages one visitor may open before being asked (again).
'pages_a_minute' => 60,
'pages_an_hour' => 600,
'pass_hours' => 12,
// Days an address the traffic watcher caught is kept after it was last seen.
'keep_days' => 30,
// For who can't do the check: an email address, a phone number, or a page ("/contact/", never asked).
'contact' => '',
// The check's own address. The check answers it itself.
'human_path' => '/are-you-human/',
// Where things are counted: a Store. null = in files, in a folder beside lists_file.
'store' => null,
// Called with the framework's request: true for people who are never asked.
'signed_in' => null,
// Called with the framework's request and the reason, when somebody is asked and when somebody passed.
'on_asked' => null,
'on_passed' => null,
// Called with a Page, gives the HTML: your own page in place of the built-in one.
'template' => null,
// Called with "warning" or "error" and a text, or a PSR-3 logger. null = PHP's own error log.
'log' => null,
```

* Your server sends nothing about your visitors to anybody. Only who is asked meets the provider, who then sees their address and browser.
  [Words for your privacy policy](https://jdoder260.github.io/django-scraper-check/legal/).
* **Not in this version**, but in [the one for Django](https://github.com/JDODER260/django-scraper-check): learning from your own visits, and admin pages.
* A scraper that runs a real browser on a home connection and reads slowly gets in. This makes copying a whole site slow and dear, not impossible.

## Use at your own risk

This comes as it is, with no warranty. You are responsible for your own site and for keeping to the laws that apply to it. As far as the law allows, the
authors aren't liable for anything that comes from using it. [The whole notice](https://github.com/JDODER260/scraper-check-php/blob/main/DISCLAIMER.md).

[MIT](https://github.com/JDODER260/scraper-check-php/blob/main/LICENSE). This project has nothing to do with Cloudflare, hCaptcha, Google or any other company named here.
