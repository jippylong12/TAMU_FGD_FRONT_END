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
        //load the csv for the correct course
        $resultsArray = [];
        $csvFileName = 'MasterDBs/MasterDB.csv';
        $csv = array_map("str_getcsv", file($csvFileName));
        for ($x = 0; $x < sizeof($csv); $x++) {
            if ($fullCourse == $csv[$x][0]) {
                $x++;
                while (True) {
                    $test = ($csv[$x + 1][0] != "") and ($csv[$x + 1][1] != "");
                    if ($test)
                        break;
                    array_push($resultsArray, $csv[$x]);
                    $x++;
                }
            }
        }
        # remove course header
        array_splice( $csv[0], 0, 1);

        if (count($resultsArray) == 0) {
            return [
                'success' => false,
            ];
        }

        if ($sortBy == 1)
            usort($resultsArray, "sortResultsByGPA");
        if ($sortBy == 2)
            usort($resultsArray, "sortResultsByLastName");

        function removeFirstIndex($array) {
            return array_slice($array, 1);
        }

        $results = array_map('removeFirstIndex', $resultsArray);



        return [
            'success' => true,
            'headers' => $csv[0],
            'results' => $results,
        ];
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

