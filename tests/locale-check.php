<?php

declare(strict_types=1);

/*
 * Fails when code uses a translation key that locale/en.yml doesn't have, or en.yml has a key no code
 * uses. Keys written out are matched exactly; template keys (`type.${type}`) match as patterns; keys
 * built from a server value are listed in DYNAMIC with the place that builds them.
 *
 * Run: php tests/locale-check.php
 */

require __DIR__.'/../vendor/autoload.php';

use Symfony\Component\Yaml\Yaml;

const PREFIX = 'ernestdefoe-rosette';

/** Families whose last part comes from data, and where. */
const DYNAMIC = [
    'api.invalid.*' => 'ContestWriter::validate(), EntryWriter::fail(), Ballot::fail()',
    'api.refused.*' => 'Access\Gate refusals, sent through EntryWriter/Ballot/Teams fail()',
    'api.cover.*' => 'Covers::fail()',
    'email.place.*' => 'ResultsBlueprint::place()',
    'admin.badges.*' => 'Integration\Badges\Metric::getTranslationKey()',
    'forum.refused.*' => 'ui/bits.tsx refusal(): the same keys as api.refused',
    'forum.place.*' => 'extend.ts place(), Results.tsx, UserContests.tsx',
    'forum.settings.*' => 'index.tsx NotificationGrid: one per notification type',
    'forum.fair_play.reason.*' => 'IntegrityModal: Integrity::review() reasons',
    'forum.editor.scale_of.*' => 'EditorModal segment(): 5 and 10',
];

/** @param array<string, mixed> $tree */
function flatten(array $tree, string $path = ''): array
{
    $keys = [];
    foreach ($tree as $key => $value) {
        $full = $path === '' ? (string) $key : $path.'.'.$key;
        $keys = array_merge($keys, is_array($value) ? flatten($value, $full) : [$full]);
    }

    return $keys;
}

function files(string $dir, string $pattern): array
{
    $out = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir)) as $file) {
        if (preg_match($pattern, (string) $file)) {
            $out[] = (string) $file;
        }
    }

    return $out;
}

$root = dirname(__DIR__);
$defined = flatten(Yaml::parseFile("$root/locale/en.yml")[PREFIX] ?? []);
$used = [];
$conditional = [];
$patterns = array_keys(DYNAMIC);

foreach (['forum' => "$root/js/src/forum", 'admin' => "$root/js/src/admin"] as $area => $dir) {
    foreach (files($dir, '/\.tsx?$/') as $file) {
        $code = (string) file_get_contents($file);
        // t('a.b') / tx('a.b'), and every quoted literal inside a t(...) ternary.
        preg_match_all('/\btx?\(\s*\'([a-z0-9_.]+)\'/', $code, $m);
        foreach ($m[1] as $key) {
            $used[] = "$area.$key";
        }
        // Keys picked by a condition inside t(...) (ternaries, nested ones too): every dotted literal on the call's line
        // counts as used. They only count as used, never as missing: the line can hold other dotted strings.
        preg_match_all('/\btx?\((?!\s*`)([^\n]*)/', $code, $m);
        foreach ($m[1] as $line) {
            preg_match_all("/'([a-z0-9_]+\\.[a-z0-9_.]+)'/", $line, $literals);
            foreach ($literals[1] as $key) {
                $conditional[] = "$area.$key";
            }
        }
        // t(`a.${x}`): a pattern for whatever ${x} becomes.
        preg_match_all('/\btx?\(\s*`([a-z0-9_.]+)\$\{[^`]*\}([a-z0-9_.]*)`/', $code, $m, PREG_SET_ORDER);
        foreach ($m as [, $head, $tail]) {
            $patterns[] = "$area.$head*$tail";
        }
        preg_match_all('/'.PREFIX.'\.([a-z0-9_.]+[a-z0-9_])/', $code, $m);
        $used = array_merge($used, $m[1]);
    }
}
// Option groups in EditorModal: segment('key', ['a', 'b'], 'prefix').
foreach (files("$root/js/src/forum", '/\.tsx$/') as $file) {
    preg_match_all("/segment\('\w+', \[([^\]]*)\], '([a-z_.]+)'\)/", (string) file_get_contents($file), $m, PREG_SET_ORDER);
    foreach ($m as [, $list, $prefix]) {
        preg_match_all("/'([a-z0-9_]+)'/", $list, $items);
        foreach ($items[1] as $item) {
            $used[] = "forum.$prefix.$item";
        }
    }
}
foreach ([...files("$root/src", '/\.php$/'), ...files("$root/views", '/\.php$/')] as $file) {
    // Translation keys only: settings share the prefix (ernestdefoe-rosette.show_nav).
    preg_match_all('/'.PREFIX.'\.((?:api|email|admin|forum)\.[a-z0-9_.]+[a-z0-9_])\'/', (string) file_get_contents($file), $m);
    $used = array_merge($used, $m[1]);
}

$used = array_values(array_unique($used));
$toRegex = fn (string $p): string => '/^'.str_replace('\*', '[a-zA-Z0-9_.]+', preg_quote($p, '/')).'$/';
$matches = fn (string $key): bool => in_array($key, $used, true) || in_array($key, $conditional, true) || array_filter($patterns, fn (string $p): bool => preg_match($toRegex($p), $key) === 1) !== [];

$missing = array_filter($used, fn (string $key): bool => ! in_array($key, $defined, true)
    && ! array_filter($defined, fn (string $d): bool => str_starts_with($d, $key.'.')));
$unused = array_filter($defined, fn (string $key): bool => ! $matches($key));

foreach ($missing as $key) {
    echo 'Missing from en.yml: '.PREFIX.".$key\n";
}
foreach ($unused as $key) {
    echo 'Not used anywhere: '.PREFIX.".$key\n";
}
if ($missing || $unused) {
    exit(1);
}
echo 'Locale keys OK ('.count($defined)." keys)\n";
