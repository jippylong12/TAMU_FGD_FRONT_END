<?php

class ResultsGenerator
{
    function generate()
    {
        $postData = json_decode(file_get_contents("php://input"), true);
        if (!is_array($postData)) {
            $this->sendResponse([
                'success' => false,
                'error_code' => 'INVALID_REQUEST',
                'message' => 'Request body must be valid JSON.',
            ], 400);
        }

        $course = strtoupper(trim((string)$postData['course']));
        $courseNumber = trim((string)$postData['course_number']);
        $sortBy = isset($postData['sort_by']) ? (string)$postData['sort_by'] : '';

        $validationErrors = $this->getValidationErrors($course, $courseNumber, $sortBy);
        if (count($validationErrors) > 0) {
            $this->sendResponse([
                'success' => false,
                'error_code' => 'INVALID_REQUEST',
                'message' => 'Request contains validation errors.',
                'errors' => $validationErrors,
            ], 400);
        }

        $fullCourse = $course . '-' . $courseNumber;
        $data = $this->readDBData($fullCourse, $sortBy);
        if ($data['success']) {
            $this->sendResponse($data, 200);
        }

        $statusCode = $this->getResponseStatus($data);
        $this->sendResponse($data, $statusCode);
    }

    private function getValidationErrors($course, $courseNumber, $sortBy)
    {
        $errors = [];

        if (!preg_match('/^[A-Z]{4}$/', $course)) {
            $errors[] = [
                'field' => 'course',
                'code' => 'INVALID_COURSE',
                'message' => 'Department must be exactly 4 letters (A-Z).',
            ];
        }

        $courseNumberValue = (int)$courseNumber;
        if ($courseNumber === '' || !preg_match('/^\d+$/', $courseNumber) || $courseNumberValue < 100 || $courseNumberValue > 10000) {
            $errors[] = [
                'field' => 'course_number',
                'code' => 'INVALID_COURSE_NUMBER',
                'message' => 'Course number must be a number between 100 and 10000.',
            ];
        }

        if ($sortBy !== '1' && $sortBy !== '2') {
            $errors[] = [
                'field' => 'sort_by',
                'code' => 'INVALID_SORT_BY',
                'message' => 'Sort option must be 1 (GPA) or 2 (Professor Last Name).',
            ];
        }

        return $errors;
    }

    private function getResponseStatus($payload)
    {
        if (!isset($payload['error_code'])) {
            return 500;
        }

        if ($payload['error_code'] === 'NO_RESULTS') {
            return 404;
        }

        if ($payload['error_code'] === 'DB_FILE_NOT_FOUND' || $payload['error_code'] === 'DB_EMPTY') {
            return 500;
        }

        return 500;
    }

    private function sendResponse($payload, $statusCode = 200)
    {
        http_response_code($statusCode);
        header("Content-Type: application/json");
        echo json_encode($payload);
        exit();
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
                'error_code' => 'DB_FILE_NOT_FOUND',
                'message' => 'MasterDB.csv is missing or unreadable.',
            ];
        }

        $csv = array_map("str_getcsv", $rawRows);
        if (count($csv) == 0) {
            return [
                'success' => false,
                'error_code' => 'DB_EMPTY',
                'message' => 'MasterDB.csv is empty.',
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
                'error_code' => 'NO_RESULTS',
                'message' => 'No records found for this course.',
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
        return count($this->getValidationErrors($course, $courseNumber, '1')) > 0;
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
