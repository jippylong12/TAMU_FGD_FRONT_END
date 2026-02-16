<?php
error_reporting(E_ALL & ~E_DEPRECATED);

function removeDirRecursively($path)
{
    if (!is_dir($path)) {
        return;
    }

    $entries = array_diff(scandir($path), ['.', '..']);
    foreach ($entries as $entry) {
        $entryPath = $path . '/' . $entry;
        if (!file_exists($entryPath)) {
            continue;
        }

        if (is_dir($entryPath)) {
            removeDirRecursively($entryPath);
            if (is_dir($entryPath)) {
                rmdir($entryPath);
            }
        } else {
            unlink($entryPath);
        }
    }

    rmdir($path);
}

function assertEquals($expected, $actual, $message)
{
    if ($expected !== $actual) {
        echo "FAIL: {$message}\n";
        echo "  expected: " . var_export($expected, true) . "\n";
        echo "  actual:   " . var_export($actual, true) . "\n";
        exit(1);
    }

    echo "PASS: {$message}\n";
}

function writeIndexFile($path, $sourceSize, $sourceMtime, $courses)
{
    $payload = [
        'version' => 1,
        'generated_at' => '2026-02-16T00:00:00Z',
        'source' => [
            'filename' => 'MasterDB.csv',
            'size' => $sourceSize,
            'mtime' => $sourceMtime,
        ],
        'courses' => $courses,
    ];

    file_put_contents($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

$fixtureRoot = __DIR__ . '/.h02_test_workdir';
if (is_dir($fixtureRoot)) {
    removeDirRecursively($fixtureRoot);
}
mkdir($fixtureRoot, 0777, true);
mkdir($fixtureRoot . '/MasterDBs', 0777, true);

$csvPath = $fixtureRoot . '/MasterDBs/MasterDB.csv';
$rows = [
    ['Course', 'Professor', 'GPA', "% of A's", "% of B's", "% of C's", "% of D's", "% of F's", "% of Q Drop's", '% of Semesters'],
    ['CSCI-101', '', '', '', '', '', '', '', '', ''],
    ['', 'ADAMS A*', '3.20', '20%', '30%', '10%', '20%', '10%', '5%', '10'],
    ['', 'BROWN C', '3.50', '25%', '20%', '15%', '20%', '10%', '5%', '11'],
    ['', 'SMITH B', '3.40', '24%', '18%', '17%', '22%', '9%', '10%', '12'],
    ['', '', '', '', '', '', '', '', '', ''],
    ['MATH-202', '', '', '', '', '', '', '', '', ''],
    ['', 'ZETA A', '3.20', '15%', '30%', '10%', '20%', '15%', '10%', '12'],
    ['', '', '', '', '', '', '', '', '', ''],
];

$csv = fopen($csvPath, 'w');
foreach ($rows as $row) {
    fputcsv($csv, $row, ',', '"', '\\');
}
fclose($csv);

$size = filesize($csvPath);
$mtime = filemtime($csvPath);
$indexPath = $fixtureRoot . '/MasterDBs/MasterDB.index.json';
writeIndexFile(
    $indexPath,
    $size,
    $mtime,
    [
        'CSCI-101' => ['start_line' => 2, 'end_line' => 4],
        'MATH-202' => ['start_line' => 6, 'end_line' => 7],
    ]
);

copy(__DIR__ . '/../ResultsGenerator.php', $fixtureRoot . '/ResultsGenerator.php');

chdir($fixtureRoot);
require_once $fixtureRoot . '/ResultsGenerator.php';
$generator = new ResultsGenerator();
$readDbData = new ReflectionMethod('ResultsGenerator', 'readDBData');
if (version_compare(PHP_VERSION, '8.1', '<') && method_exists($readDbData, 'setAccessible')) {
    $readDbData->setAccessible(true);
}

$indexedResponse = $readDbData->invoke($generator, 'CSCI-101', 2);
assertEquals(true, $indexedResponse['success'], 'sort_by=2 uses fast sidecar and returns success');
$indexedOrder = array_map(function($row) {
    return $row[0];
}, $indexedResponse['results']);
assertEquals(
    ['ADAMS A*', 'BROWN C', 'SMITH B'],
    $indexedOrder,
    'indexed lookup preserves existing professor sort behavior'
);

unlink($indexPath);
$fallbackResponse = $readDbData->invoke($generator, 'CSCI-101', 2);
assertEquals(true, $fallbackResponse['success'], 'scan fallback succeeds without a sidecar');
assertEquals(
    ['ADAMS A*', 'BROWN C', 'SMITH B'],
    array_map(function($row) {
        return $row[0];
    }, $fallbackResponse['results']),
    'scan fallback preserves same order as sidecar path'
);

$staleIndex = $indexPath;
writeIndexFile(
    $staleIndex,
    $size,
    $mtime,
    [
        'CSCI-101' => ['start_line' => 99, 'end_line' => 120],
    ]
);
$staleResponse = $readDbData->invoke($generator, 'CSCI-101', 2);
assertEquals(true, $staleResponse['success'], 'scan fallback succeeds with stale sidecar data');
assertEquals(
    ['ADAMS A*', 'BROWN C', 'SMITH B'],
    array_map(function($row) {
        return $row[0];
    }, $staleResponse['results']),
    'stale sidecar does not change returned results'
);

removeDirRecursively($fixtureRoot);
echo "All assertions passed.\n";
