<?php

/**
 * Unit tests for Opencontent\Installer\PolicyLimitationFilter.
 *
 * Pure logic, no eZ Publish bootstrap needed.
 *
 * Usage:
 *   php tests/PolicyLimitationFilterTest.php
 */

require_once __DIR__ . '/../src/Opencontent/Installer/PolicyLimitationFilter.php';

use Opencontent\Installer\PolicyLimitationFilter;

$PASSED = 0;
$FAILED = 0;

function ok(string $name): void    { global $PASSED; $PASSED++; echo "\033[32m[PASS]\033[0m $name\n"; }
function fail(string $name, string $r = ''): void { global $FAILED; $FAILED++; echo "\033[31m[FAIL]\033[0m $name" . ($r ? " — $r" : '') . "\n"; }
function assert_same($expected, $actual, string $t): void
{
    $expected === $actual ? ok($t) : fail($t, 'atteso ' . json_encode($expected) . ' ottenuto ' . json_encode($actual));
}

$f = [PolicyLimitationFilter::class, 'filter'];

assert_same([], $f([]), 'nessuna limitazione: invariata');

assert_same(
    ['Class' => [60, 25], 'Subtree' => ['/1/2/3/']],
    $f(['Class' => [60, 25], 'Subtree' => ['/1/2/3/']]),
    'valori tutti risolti: invariati'
);

assert_same(
    ['Subtree' => ['/1/2/3/', '/1/2/5/']],
    $f(['Subtree' => ['/1/2/3/', null, '/1/2/5/', false, '']]),
    'valori null/false/vuoti scartati, gli altri restano nell\'ordine'
);

assert_same(
    null,
    $f(['Class' => [25], 'Subtree' => [null, null]]),
    'una limitazione senza nessun valore risolto: policy saltata'
);

assert_same(
    null,
    $f(['Subtree' => [false]]),
    'false unico valore: policy saltata'
);

assert_same(
    ['Class' => [0, 25]],
    $f(['Class' => [0, 25]]),
    'lo zero è un valore valido e non viene scartato'
);

assert_same(
    ['ParentDepth' => '4', 'Class' => [25]],
    $f(['ParentDepth' => '4', 'Class' => [25]]),
    'limitazione scalare invariata'
);

assert_same(
    ['Class' => []],
    $f(['Class' => []]),
    'lista vuota già nella definizione: invariata (comportamento di prima)'
);

assert_same(
    ['Subtree' => ['/1/2/3/'], 'Class' => [25]],
    $f(['Subtree' => [null, '/1/2/3/'], 'Class' => [25]]),
    'una sola foglia sopravvive tra molte mancanti: la policy resta'
);

echo "\n" . str_repeat('─', 50) . "\n";
echo "Passati: $PASSED, falliti: $FAILED\n";
exit($FAILED > 0 ? 1 : 0);
