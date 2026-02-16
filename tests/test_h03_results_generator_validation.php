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

function assertTrue($actual, $message)
{
    if (!$actual) {
        echo "FAIL: {$message}\n";
        echo "  expected truthy value\n";
        echo "  actual:   " . var_export($actual, true) . "\n";
        exit(1);
    }

    echo "PASS: {$message}\n";
}

$fixtureRoot = __DIR__ . '/.h03_test_workdir';
if (is_dir($fixtureRoot)) {
    removeDirRecursively($fixtureRoot);
}
mkdir($fixtureRoot, 0777, true);
mkdir($fixtureRoot . '/MasterDBs', 0777, true);

$fixtureCsvPath = $fixtureRoot . '/MasterDBs/MasterDB.csv';
$fixtureCsv = fopen($fixtureCsvPath, 'w');
fclose($fixtureCsv);

copy(__DIR__ . '/../ResultsGenerator.php', $fixtureRoot . '/ResultsGenerator.php');

chdir($fixtureRoot);
require_once $fixtureRoot . '/ResultsGenerator.php';
$generator = new ResultsGenerator();

$validate = new ReflectionMethod('ResultsGenerator', 'getValidationErrors');
if (version_compare(PHP_VERSION, '8.1', '<') && method_exists($validate, 'setAccessible')) {
    $validate->setAccessible(true);
}

$invalidCourseErrors = $validate->invoke($generator, 'CS', '111', '1');
assertEquals(1, count($invalidCourseErrors), 'invalid department returns one validation error');
assertEquals('course', $invalidCourseErrors[0]['field'], 'invalid department error is course');

$invalidNumberErrors = $validate->invoke($generator, 'CSCE', 'abc', '1');
assertEquals(1, count($invalidNumberErrors), 'invalid course number returns one validation error');
assertEquals('course_number', $invalidNumberErrors[0]['field'], 'invalid course number error is course_number');

$invalidSortErrors = $validate->invoke($generator, 'CSCE', '111', '3');
assertEquals(1, count($invalidSortErrors), 'invalid sort_by returns one validation error');
assertEquals('sort_by', $invalidSortErrors[0]['field'], 'invalid sort_by error is sort_by');

$invalidComboErrors = $validate->invoke($generator, 'C1', 'abc', '3');
assertEquals(3, count($invalidComboErrors), 'multiple invalid inputs return multiple validation errors');

$validErrors = $validate->invoke($generator, 'CSCE', '111', '1');
assertEquals(0, count($validErrors), 'valid form input returns no validation errors');

removeDirRecursively($fixtureRoot);
echo "All assertions passed.\n";
