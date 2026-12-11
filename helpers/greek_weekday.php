<?php
/**
 * Return the Greek weekday name for a Unix timestamp.
 */
if (!function_exists('getGreekWeekday')) {
    function getGreekWeekday(int $timestamp): string {
        static $days = [
            1 => 'Δευτέρα',
            2 => 'Τρίτη',
            3 => 'Τετάρτη',
            4 => 'Πέμπτη',
            5 => 'Παρασκευή',
            6 => 'Σάββατο',
            7 => 'Κυριακή',
        ];
        return $days[(int)date('N', $timestamp)] ?? '';
    }
}
