<?php

declare(strict_types=1);

namespace Dandrum\PageBuilder\Support;

use Dandrum\PageBuilder\Contracts\InternalHostResolver;

/**
 * Display-time transformations of stored rich text HTML (never persisted).
 */
final class ContentHtml
{
    /**
     * `<h1>` is reserved for the page title: stored or pasted h1 headings render as h2. Attributes are kept.
     */
    public static function demoteH1(string $html): string
    {
        return preg_replace('~<(/?)h1\b~i', '<$1h2', $html) ?? $html;
    }

    /**
     * Prepares stored HTML for output: demotes h1 and, when `pagebuilder.links.external_attributes`
     * is configured, replaces rel/target (and the configured keys) on absolute http(s) links:
     * external hosts get the configured attributes, own hosts get none. Relative, `#` and `mailto:`
     * links are left untouched.
     */
    public static function forDisplay(string $html): string
    {
        $html = self::demoteH1($html);
        $external = self::externalAttributes();

        if ($external === [] || ! preg_match('~<a\b~i', $html)) {
            return $html;
        }

        $internal = self::internalHosts();
        $drop = array_merge(['rel', 'target'], array_keys($external));

        return preg_replace_callback('~<a\b([^>]*)>~i', static function (array $m) use ($external, $internal, $drop): string {
            preg_match_all('~([^\s=/>]+)\s*=\s*"([^"]*)"~', $m[1], $found, PREG_SET_ORDER);

            $attributes = [];

            foreach ($found as $pair) {
                $attributes[strtolower($pair[1])] = html_entity_decode($pair[2], ENT_QUOTES | ENT_HTML5);
            }

            $href = $attributes['href'] ?? null;

            if (! is_string($href)) {
                return $m[0];
            }

            $trimmed = trim($href);
            $parts = parse_url(str_starts_with($trimmed, '//') ? 'https:'.$trimmed : $trimmed);
            $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
            $host = is_array($parts) ? self::normalizeHost((string) ($parts['host'] ?? '')) : '';

            if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
                return $m[0];
            }

            $rebuilt = ['href' => $href];

            foreach ($attributes as $name => $value) {
                if ($name !== 'href' && ! in_array($name, $drop, true)) {
                    $rebuilt[$name] = $value;
                }
            }

            if (! in_array($host, $internal, true)) {
                foreach ($external as $name => $value) {
                    $rebuilt[$name] = $value;
                }
            }

            $out = '<a';

            foreach ($rebuilt as $name => $value) {
                $out .= ' '.$name.'="'.e($value).'"';
            }

            return $out.'>';
        }, $html) ?? $html;
    }

    /**
     * @return array<string, string>
     */
    private static function externalAttributes(): array
    {
        $attributes = [];

        foreach ((array) config('pagebuilder.links.external_attributes', []) as $name => $value) {
            if (is_string($name) && $name !== '' && is_scalar($value)) {
                $attributes[strtolower($name)] = (string) $value;
            }
        }

        return $attributes;
    }

    /**
     * @return list<string>
     */
    private static function internalHosts(): array
    {
        $hosts = [
            parse_url((string) config('app.url'), PHP_URL_HOST),
            request()->getHost(),
        ];

        if (app()->bound(InternalHostResolver::class)) {
            $hosts = array_merge($hosts, app(InternalHostResolver::class)->hosts());
        }

        $normalized = [];

        foreach ($hosts as $host) {
            if (is_string($host) && ($host = self::normalizeHost($host)) !== '') {
                $normalized[$host] = true;
            }
        }

        return array_keys($normalized);
    }

    private static function normalizeHost(string $host): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('~:\d+$~', '', $host) ?? $host;
        $host = rtrim($host, '.');

        return str_starts_with($host, 'www.') ? substr($host, 4) : $host;
    }
}
