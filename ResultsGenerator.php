<?php

class ResultsGenerator
{
    function generate()
    {
        $postData = json_decode(file_get_contents("php://input"), true);
        $course = strtoupper(trim($postData['course']));
        $courseNumber = trim($postData['course_number']);
        $sortBy = $postData['sort_by'];

        $fullCourse = $course . '-' . $courseNumber;
        $errorBool = $this->hasErrors($course, $courseNumber);

        if (!$errorBool) {
            $data = $this->readDBData($fullCourse, $sortBy);
            header("Content-Type: application/json");
            echo json_encode($data);
            exit();
        } else {
            header("Content-Type: application/json");
            echo json_encode([
                'success' => false,
            ]);
            exit();
        }
    }

    private function readDBData($fullCourse, $sortBy) {
        // if we have something
        // load the csv for the correct course
        $resultsArray = [];
        $csvFileName = 'MasterDBs/MasterDB.csv';
        $rawRows = @file($csvFileName);
        if ($rawRows === false) {
            return [
                'success' => false,
            ];
        }

        $csv = array_map("str_getcsv", $rawRows);
        if (count($csv) == 0) {
            return [
                'success' => false,
            ];
        }

        $indexData = $this->loadCourseIndex($csvFileName);
        $indexedResults = null;
        if ($indexData !== null) {
            $indexedResults = $this->readDBDataByIndex($csv, $fullCourse, $indexData);
        }

        if ($indexedResults === null) {
            $resultsArray = $this->readDBDataByFullScan($csv, $fullCourse);
        } else {
            $resultsArray = $indexedResults;
        }

        # remove course header
        $headers = $csv[0];
        array_splice($headers, 0, 1);

        if (count($resultsArray) == 0) {
            return [
                'success' => false,
            ];
        }

        if ($sortBy == 1)
            usort($resultsArray, "sortResultsByGPA");
        if ($sortBy == 2)
            usort($resultsArray, "sortResultsByLastName");

        $removeFirstIndex = function($array) {
            return array_slice($array, 1);
        };

        $results = array_map($removeFirstIndex, $resultsArray);

        return [
            'success' => true,
            'headers' => $headers,
            'results' => $results,
        ];
    }

    private function loadCourseIndex($csvFileName) {
        $indexFileName = dirname($csvFileName) . '/MasterDB.index.json';
        if (!file_exists($indexFileName)) {
            return null;
        }

        $csvSize = @filesize($csvFileName);
        $csvMtime = @filemtime($csvFileName);
        if ($csvSize === false || $csvMtime === false) {
            return null;
        }

        $rawIndex = @file_get_contents($indexFileName);
        if ($rawIndex === false) {
            return null;
        }

        $indexData = json_decode($rawIndex, true);
        if (!is_array($indexData)) {
            return null;
        }
        if (!isset($indexData['source']) || !is_array($indexData['source'])) {
            return null;
        }
        if (!isset($indexData['courses']) || !is_array($indexData['courses'])) {
            return null;
        }
        if (!isset($indexData['source']['size']) || !isset($indexData['source']['mtime'])) {
            return null;
        }
        if ((int)$indexData['source']['size'] !== (int)$csvSize) {
            return null;
        }
        if ((int)$indexData['source']['mtime'] !== (int)$csvMtime) {
            return null;
        }

        return $indexData;
    }

    private function readDBDataByIndex($csv, $fullCourse, $indexData) {
        if (!isset($indexData['courses'][$fullCourse])) {
            return null;
        }

        $range = $indexData['courses'][$fullCourse];
        if (!is_array($range)) {
            return null;
        }
        if (!isset($range['start_line']) || !isset($range['end_line'])) {
            return null;
        }

        $startLine = (int)$range['start_line'];
        $endLine = (int)$range['end_line'];
        $maxLine = count($csv);
        if ($startLine < 1 || $endLine < $startLine || $endLine > $maxLine) {
            return null;
        }

        $resultsArray = [];
        for ($x = $startLine; $x <= $endLine; $x++) {
            if (!isset($csv[$x]) || !is_array($csv[$x])) {
                return null;
            }
            if (!isset($csv[$x][1]) || $csv[$x][1] === "") {
                return null;
            }
            if (isset($csv[$x][0]) && $csv[$x][0] !== "") {
                return null;
            }
            $resultsArray[] = $csv[$x];
        }

        return $resultsArray;
    }

    private function readDBDataByFullScan($csv, $fullCourse) {
        $resultsArray = [];
        $maxLine = count($csv);

        for ($x = 0; $x < $maxLine; $x++) {
            if (!isset($csv[$x][0])) {
                continue;
            }
            if ($fullCourse != $csv[$x][0]) {
                continue;
            }

            for ($nextLine = $x + 1; $nextLine < $maxLine; $nextLine++) {
                if (!isset($csv[$nextLine][0]) || !isset($csv[$nextLine][1])) {
                    break;
                }
                if (($csv[$nextLine][0] != "") && ($csv[$nextLine][1] != "")) {
                    break;
                }
                if ($csv[$nextLine][1] === "") {
                    break;
                }
                $resultsArray[] = $csv[$nextLine];
            }
            break;
        }

        return $resultsArray;
    }





    private function hasErrors($course, $courseNumber ) {
        if (strlen($course) != 4) {
            return True;
        }
        if ((floatval($courseNumber) < 100) or (floatval($courseNumber) > 10000) or ($courseNumber == '')) {
            return True;
        }
        return False;
    }

    //some of the value of the string are to a crazy decimal place and we need to round it.
    private function roundString($string)
    {

        str_replace('%','',$string);
        $float  = floatval($string);
        $float = round($float,2);
        return strval($float) . '%';
    }
}

// USED TO SORT THE RESULTS BY GPA
function sortResultsByGPA($a,$b)
{
    return strcmp($b[2],$a[2]);
}

function normalizeProfessor($name)
{
    $name = trim((string)$name);
    $name = preg_replace('/\*$/', '', $name);
    $name = preg_replace('/\s+/', ' ', $name);
    return trim($name);
}

function getLastName($name)
{
    $name = normalizeProfessor($name);
    if ($name === '') {
        return '';
    }

    $parts = explode(' ', $name);
    $lastToken = $parts[count($parts) - 1];

    if (strlen($lastToken) == 1) {
        array_pop($parts);
        return implode(' ', $parts);
    }

    return $name;
}

function sortResultsByLastName($a,$b)
{
    $aLastName = getLastName($a[1]);
    $bLastName = getLastName($b[1]);

    $result = strcasecmp($aLastName, $bLastName);
    if ($result != 0) {
        return $result;
    }

    $aFullName = normalizeProfessor($a[1]);
    $bFullName = normalizeProfessor($b[1]);
    $result = strcasecmp($aFullName, $bFullName);
    if ($result != 0) {
        return $result;
    }

    if ($a[2] == $b[2]) {
        return strcasecmp(serialize($a), serialize($b));
    }

    return ($a[2] < $b[2]) ? -1 : 1;
}
