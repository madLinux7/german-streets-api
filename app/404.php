<?php
header('Content-Type: application/json');
http_response_code(404);

$response = [
    'success' => false,
    'error' => [
        'code' => 404,
        'message' => 'API endpoint not found',
        'details' => 'The requested API endpoint does not exist'
    ],
    'available_endpoints' => [
        '/api/search' => 'Search for streets with various operators',
        '/health' => 'Health check endpoint'
    ]
];

echo json_encode($response, JSON_PRETTY_PRINT);
?>