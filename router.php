<?php
// Serve the static frontend and API on the same origin.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/api' || str_starts_with($path, '/api/')) {
    require __DIR__ . '/Backend/api/index.php';
    return true;
}
return false;
