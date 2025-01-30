<?php

declare(strict_types=1);

namespace BusinessReporting;

final class Layout
{
    public static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function url(string $page, array $parameters = []): string
    {
        return '/?' . http_build_query(['page' => $page] + $parameters, encoding_type: PHP_QUERY_RFC3986);
    }

    public static function open(string $title, string $page): void
    {
        $title = self::escape($title);
        echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . $title . '</title><link rel="stylesheet" href="/import-preview.css">'
            . '<link rel="stylesheet" href="/reporting.css"></head><body>'
            . '<header class="app-header"><nav aria-label="Main navigation">';
        foreach (['report' => 'Reports', 'reconciliation' => 'Reconciliation', 'import' => 'Import CSV'] as $route => $label) {
            $current = $route === $page ? ' aria-current="page"' : '';
            echo '<a href="' . self::escape(self::url($route)) . '"' . $current . '>' . $label . '</a>';
        }
        echo '</nav></header><main><h1>' . $title . '</h1>';
    }

    public static function close(): void
    {
        echo '</main></body></html>';
    }
}
