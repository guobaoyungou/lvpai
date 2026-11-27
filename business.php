<?php
define('MN','business');

$qs = isset($_SERVER['QUERY_STRING']) ? $_SERVER['QUERY_STRING'] : '';
if (strpos($qs, 's=/login/index') !== false) {
    header('Location: index.php?' . $qs);
    exit;
}

include 'index.php';
?>