<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_lang = $_SESSION['lang'] ?? 'en';

include __DIR__ . "/../language/" . $current_lang . ".php";

?>