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

$fixtureRoot = __DIR__ . '/.h01_test_workdir';
if (is_dir($fixtureRoot)) {
    removeDirRecursively($fixtureRoot);
}
mkdir($fixtureRoot, 0777, true);
mkdir($fixtureRoot . '/MasterDBs', 0777, true);

$csvPath = $fixtureRoot . '/MasterDBs/MasterDB.csv';
$rows = [
    ['course', 'professor', 'gpa', 'a', 'b', 'c', 'd', 'f', 'q', 'w', 'count'],
    ['CSCI-101', '', '', '', '', '', '', '', '', '', ''],
    ['', 'SMITH A*', '3.20', '20%', '25%', '15%', '20%', '10%', '5%', '10%', '1'],
    ['', 'adams b*', '3.80', '12%', '20%', '18%', '25%', '9%', '11%', '16%', '1'],
    ['', 'BROWN C', '3.40', '16%', '22%', '14%', '18%', '8%', '12%', '20%', '1'],
    ['', 'MILLER B', '3.10', '14%', '23%', '17%', '19%', '10%', '12%', '15%', '1'],
    ['', 'SMITH B', '3.90', '18%', '20%', '12%', '25%', '9%', '11%', '15%', '1'],
    ['', 'DE LA CRUZ M', '3.50', '19%', '21%', '11%', '24%', '8%', '9%', '17%', '1'],
    ['', '', '', '', '', '', '', '', '', '', ''],
    ['CSCI-999', '__STOP__', '', '', '', '', '', '', '', '', ''],
];

$csv = fopen($csvPath, 'w');
foreach ($rows as $row) {
    fputcsv($csv, $row, ',', '"', '\\');
}
fclose($csv);

copy(__DIR__ . '/../ResultsGenerator.php', $fixtureRoot . '/ResultsGenerator.php');

chdir($fixtureRoot);
require_once $fixtureRoot . '/ResultsGenerator.php';
$generator = new ResultsGenerator();
$readDbData = new ReflectionMethod('ResultsGenerator', 'readDBData');
if (version_compare(PHP_VERSION, '8.1', '<') && method_exists($readDbData, 'setAccessible')) {
    $readDbData->setAccessible(true);
}

$lastNameResponse = $readDbData->invoke($generator, 'CSCI-101', 2);
assertEquals(true, $lastNameResponse['success'], 'sort_by=2 read path is successful');
assertEquals([
    'professor',
    'gpa',
    'a',
    'b',
    'c',
    'd',
    'f',
    'q',
    'w',
    'count',
], $lastNameResponse['headers'], 'sort_by=2 strips course column from response headers');

$lastNameOrder = array_map(function($row) {
    return $row[0];
}, $lastNameResponse['results']);
assertEquals([
    'adams b*',
    'BROWN C',
    'DE LA CRUZ M',
    'MILLER B',
    'SMITH A*',
    'SMITH B',
], $lastNameOrder, 'sort_by=2 sorts professors by case-insensitive last name');

$rawDataRows = array_slice($rows, 2, 6);
usort($rawDataRows, 'sortResultsByGPA');
$gpaOrder = array_map(function($row) {
    return $row[1];
}, $rawDataRows);
assertEquals([
    'SMITH B',
    'adams b*',
    'DE LA CRUZ M',
    'BROWN C',
    'SMITH A*',
    'MILLER B',
], $gpaOrder, 'sort_by=1 preserves existing GPA sort behavior');

assertEquals(
    'adams b*',
    $lastNameOrder[0],
    'sort_by=2 keeps honors marker out of ordering logic'
);

removeDirRecursively($fixtureRoot);
echo "All assertions passed.\n";
