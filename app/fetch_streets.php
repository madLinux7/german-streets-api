<?php
require_once 'StreetsFetcher.php';

// Check for --hard flag
$hardMode = in_array('--hard', $argv);

if ($hardMode) {
    echo "Running in HARD mode - skipping CSV integrity check\n";
}

// Run the fetcher
$fetcher = new StreetsFetcher();
$fetcher->fetchAndProcess($hardMode);