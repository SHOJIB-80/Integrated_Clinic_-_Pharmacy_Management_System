<?php

// Bangladesh time zone (used by date(), strtotime(), DateTime)
date_default_timezone_set('Asia/Dhaka');

// Application Base URL
// Detected automatically from the folder the project is installed in, so the
// project folder under C:\xampp\htdocs\ can have any name.
// To force a value, replace the block below with:
//   define('BASE_URL', '/your_folder_name');
if (!defined('BASE_URL')) {

    $docRoot = isset($_SERVER['DOCUMENT_ROOT'])
        ? realpath($_SERVER['DOCUMENT_ROOT'])
        : false;
    $projectRoot = realpath(__DIR__ . '/..');
    $baseUrl = '';

    if ($docRoot !== false && $projectRoot !== false) {

        $docRoot = rtrim(str_replace('\\', '/', $docRoot), '/');
        $projectRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');

        if (stripos($projectRoot, $docRoot . '/') === 0) {
            $baseUrl = substr($projectRoot, strlen($docRoot));
        }
    }

    // Fallback: original project folder name
    if ($baseUrl === '') {
        $baseUrl = '/Integrated_Pharmacy_and_Clinic_management_system';
    }

    define('BASE_URL', $baseUrl);
}

?>
