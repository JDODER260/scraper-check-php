<?php

declare(strict_types=1);

namespace ScraperCheck;

/**
 * The page as it looks when you have no template of your own.
 */
final class StandardPage
{
    public static function of(Page $page): string
    {
        $e = static fn (mixed $text): string => htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        $w = array_map($e, $page->words);
        $nonce = $page->nonce !== '' ? " nonce=\"{$e($page->nonce)}\"" : '';
        $failed = $page->failed ? "\n  <p class=\"error\" role=\"alert\">{$w['failed']}</p>" : '';
        $contact = '';
        if ($page->contact !== null) {
            $contact = "\n  <p>{$w['cant']} <a href=\"{$e($page->contact['href'])}\">" . ($e($page->contact['text']) ?: $w['contact']) . '</a></p>';
        }

        return implode("\n", [
            '<!doctype html>',
            "<html lang=\"{$e($page->lang)}\">",
            '<head>',
            '  <meta charset="utf-8">',
            '  <meta name="viewport" content="width=device-width, initial-scale=1">',
            "  <title>{$w['title']}</title>",
            "  <link rel=\"stylesheet\" href=\"{$e($page->style)}\">",
            "  <script src=\"{$e($page->provider['script'])}\"$nonce async defer></script>",
            '</head>',
            '<body>',
            '<main>',
            "  <h1>{$w['title']}</h1>",
            "  <p>{$w['intro']}</p>$failed",
            "  <form method=\"post\" action=\"{$e($page->action)}\">",
            "    <input type=\"hidden\" name=\"next\" value=\"{$e($page->next)}\">",
            "    <input type=\"hidden\" name=\"why\" value=\"{$e($page->why)}\">",
            "    <div class=\"{$e($page->provider['css_class'])}\" data-sitekey=\"{$e($page->siteKey)}\"></div>",
            "    <button type=\"submit\">{$w['continue']}</button>",
            '  </form>',
            "  <noscript><p>{$w['noscript']}</p></noscript>",
            "  <p class=\"small\">{$w['cookies']}</p>$contact",
            '</main>',
            '</body>',
            '</html>',
            '',
        ]);
    }
}
