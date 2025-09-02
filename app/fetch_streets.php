<?php
require_once 'StreetsFetcher.php';

// Run the fetcher
$fetcher = new StreetsFetcher();
$fetcher->fetchAndProcess();