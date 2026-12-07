<?php

// Builds the Unreleased block of CHANGELOG.md from the commit subjects after the base commit.
//   php scripts/changelog.php                  print the block, change nothing
//   php scripts/changelog.php --write          replace the block in CHANGELOG.md
//   php scripts/changelog.php --base=<commit>  use another base commit (to preview)
//   php scripts/changelog.php --next="<subject>"  also include a commit that is about to be made, so CHANGELOG.md can go in
//                                                 the same commit. Repeat it for several. Re-run with the final subject if it changes.
// The base commit is the `changelog-base` comment in CHANGELOG.md. Move it forward by hand when Unreleased becomes a release.

const START = '<!-- unreleased:start -->';
const END = '<!-- unreleased:end -->';

// Conventional Commit type => section. Types not listed here (docs, test, chore, style, build, ci) are left out.
const SECTIONS = [
    'feat' => 'Added',
    'refactor' => 'Changed',
    'perf' => 'Changed',
    'fix' => 'Fixed',
];

const ORDER = ['Added', 'Changed', 'Fixed', 'Other'];

const LEFT_OUT = ['docs', 'test', 'chore', 'style', 'build', 'ci'];

function fail(string $message): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}

function base_commit(string $changelog): string
{
    if (! preg_match('/<!-- changelog-base: ([0-9a-f]{7,40}) -->/', $changelog, $match)) {
        fail('CHANGELOG.md has no <!-- changelog-base: <commit> --> line.');
    }

    return $match[1];
}

/** @return list<string> */
function subjects_since(string $base): array
{
    $root = dirname(__DIR__);
    // exec(), not shell_exec(): shell_exec() returns null for empty output, which is the normal "no new commits" case.
    exec('git -C ' . escapeshellarg($root) . ' log --no-merges --reverse --format=%s ' . escapeshellarg($base . '..HEAD'), $lines, $code);
    if ($code !== 0) {
        fail('git log failed for base commit ' . $base);
    }

    return array_values(array_filter(array_map('trim', $lines), fn (string $line): bool => $line !== ''));
}

/** @return array{0: string, 1: string}|null [section, bullet text], or null when the subject is left out */
function entry(string $subject): ?array
{
    if (! preg_match('/^(\w+)(?:\(([^)]+)\))?!?: (.+)$/', $subject, $match)) {
        return ['Other', $subject];
    }

    [, $type, $scope, $text] = $match;
    if (in_array($type, LEFT_OUT, true)) {
        return null;
    }
    if (! isset(SECTIONS[$type])) {
        return ['Other', $subject];
    }

    return [SECTIONS[$type], $scope !== '' ? "**{$scope}:** {$text}" : $text];
}

/** @param list<string> $subjects */
function build_block(array $subjects): string
{
    /** @var array<string, list<string>> $grouped */
    $grouped = [];
    foreach ($subjects as $subject) {
        $entry = entry($subject);
        if ($entry !== null) {
            $grouped[$entry[0]][] = $entry[1];
        }
    }

    if ($grouped === []) {
        return '_No changes since the last release._';
    }

    $parts = [];
    foreach (ORDER as $section) {
        if (isset($grouped[$section])) {
            $parts[] = "### {$section}\n\n- " . implode("\n- ", $grouped[$section]);
        }
    }

    return implode("\n\n", $parts);
}

function replace_block(string $changelog, string $block): string
{
    $start = strpos($changelog, START);
    $end = strpos($changelog, END);
    if ($start === false || $end === false || $end < $start) {
        fail('CHANGELOG.md needs ' . START . ' and ' . END . ' lines, in that order.');
    }

    return substr($changelog, 0, $start + strlen(START)) . "\n\n" . $block . "\n\n" . substr($changelog, $end);
}

$path = dirname(__DIR__) . '/CHANGELOG.md';
$changelog = file_get_contents($path);
if ($changelog === false) {
    fail('Cannot read ' . $path);
}

$base = base_commit($changelog);
/** @var list<string> $next */
$next = [];
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--base=')) {
        $base = substr($argument, 7);
    }
    if (str_starts_with($argument, '--next=')) {
        $next[] = trim(substr($argument, 7));
    }
}

$block = build_block([...subjects_since($base), ...array_filter($next, fn (string $subject): bool => $subject !== '')]);

if (in_array('--write', $argv, true)) {
    file_put_contents($path, replace_block($changelog, $block));
    echo "CHANGELOG.md updated (base {$base}).\n";
} else {
    echo $block . "\n";
}
