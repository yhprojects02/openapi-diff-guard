<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/DiffEngine.php';
require_once __DIR__ . '/../src/Presets.php';

use OpenApiDiffGuard\DiffEngine;
use OpenApiDiffGuard\Presets;

$engine = new DiffEngine();
$presets = Presets::all();
$passed = 0;
$failed = 0;

function assertTrue(bool $cond, string $label, int &$passed, int &$failed): void
{
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
}

assertTrue(count($presets) === 4, 'Presets::all() returns 4 realistic API scenarios', $passed, $failed);

$p0 = $engine->compare($presets[0]['baseline'], $presets[0]['candidate']);
assertTrue($p0['verdict'] === 'BLOCK_MERGE', 'Payment Checkout v1.4 -> v2.0 blocks merge', $passed, $failed);
assertTrue($p0['semverBump'] === 'MAJOR', 'Payment Checkout recommends MAJOR bump', $passed, $failed);
assertTrue($p0['counts']['breaking'] >= 4, 'Payment Checkout catches >= 4 breaking changes', $passed, $failed);
assertTrue(str_contains($p0['prMarkdown'], '| Severity | Location | Finding |'), 'PR Markdown contains diff table', $passed, $failed);

$p1 = $engine->compare($presets[1]['baseline'], $presets[1]['candidate']);
assertTrue($p1['verdict'] === 'PASS_WITH_WARNINGS', 'MyInvois e-Invoice deprecations trigger PASS_WITH_WARNINGS', $passed, $failed);
assertTrue($p1['semverBump'] === 'MINOR', 'MyInvois e-Invoice recommends MINOR bump', $passed, $failed);
assertTrue($p1['counts']['breaking'] === 0, 'MyInvois e-Invoice has 0 breaking changes', $passed, $failed);
assertTrue($p1['counts']['caution'] >= 1, 'MyInvois e-Invoice reports >= 1 caution notice', $passed, $failed);

$p2 = $engine->compare($presets[2]['baseline'], $presets[2]['candidate']);
assertTrue($p2['verdict'] === 'SAFE_TO_SHIP', 'Catalog expansion is SAFE_TO_SHIP', $passed, $failed);
assertTrue($p2['semverBump'] === 'MINOR', 'Catalog expansion recommends MINOR bump', $passed, $failed);
assertTrue($p2['counts']['breaking'] === 0, 'Catalog expansion has 0 breaking changes', $passed, $failed);
assertTrue($p2['counts']['safe'] >= 3, 'Catalog expansion reports >= 3 safe additions', $passed, $failed);

$p3 = $engine->compare($presets[3]['baseline'], $presets[3]['candidate']);
assertTrue($p3['verdict'] === 'BLOCK_MERGE', 'Auth session removal triggers BLOCK_MERGE', $passed, $failed);
assertTrue($p3['semverBump'] === 'MAJOR', 'Auth session removal recommends MAJOR bump', $passed, $failed);
assertTrue($p3['counts']['breaking'] >= 3, 'Auth session removal catches >= 3 breaking changes', $passed, $failed);

$same = $engine->compare($presets[2]['baseline'], $presets[2]['baseline']);
assertTrue($same['verdict'] === 'SAFE_TO_SHIP', 'Identical contracts return SAFE_TO_SHIP', $passed, $failed);
assertTrue($same['semverBump'] === 'PATCH', 'Identical contracts recommend PATCH bump', $passed, $failed);
assertTrue($same['totalChanges'] === 0, 'Identical contracts report 0 total changes', $passed, $failed);

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
