<?php

declare(strict_types=1);

use App\Controllers\AmenityController;
use App\Controllers\AuthController;
use App\Controllers\AvailabilityController;
use App\Controllers\BookingController;
use App\Controllers\DashboardController;
use App\Controllers\HotelController;
use App\Controllers\RoomController;
use App\Controllers\UserController;
use App\Core\AppException;
use App\Core\Request;
use App\Core\Router;
use App\Helpers\FileUploader;
use App\Helpers\Response;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\RoleMiddleware;
use App\Models\Amenity;
use App\Models\Booking;
use App\Models\Dashboard;
use App\Models\Hotel;
use App\Models\Room;
use App\Models\User;
use App\Services\AmenityService;
use App\Services\AuthService;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\DashboardService;
use App\Services\HotelService;
use App\Services\RoomService;
use App\Services\UserService;
use Config\Database;

require_once dirname(__DIR__) . '/app/autoload.php';
$config = require dirname(__DIR__) . '/config/config.php';

date_default_timezone_set($config['app']['timezone']);
ini_set('display_errors', '0');

// ---------------------------------------------------------------------------
// Security Headers & CORS
// ---------------------------------------------------------------------------
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = $config['cors']['allowed_origins'] ?? [];
if ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token, Accept, Authorization');
    header('Access-Control-Expose-Headers: X-CSRF-Token');
}

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ---------------------------------------------------------------------------
// Global Error & Exception Handling (never leak credentials/traces in prod)
// ---------------------------------------------------------------------------
$debug = (bool) ($config['app']['debug'] ?? false);

set_exception_handler(static function (\Throwable $e) use ($debug): void {
    if ($e instanceof AppException) {
        Response::error($e->getMessage(), $e->getStatusCode(), $e->getErrorData());
    }

    if ($e instanceof \PDOException) {
        error_log('PDOException: ' . $e->getMessage());
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        if ($sqlState === '23000' && $driverCode === 1062) {
            Response::error('A record with the same unique value already exists.', 409);
        }
        if ($sqlState === '23000' && in_array($driverCode, [1451, 1452], true)) {
            Response::error('Operation violates a related record constraint.', 409);
        }

        $msg = $debug ? 'Database error: ' . $e->getMessage() : 'A database error occurred.';
        Response::error($msg, 500);
    }

    error_log('Unhandled exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    $msg = $debug ? $e->getMessage() : 'An unexpected server error occurred.';
    Response::error($msg, 500);
});

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new \ErrorException($message, 0, $severity, $file, $line);
});

// ---------------------------------------------------------------------------
// Hardened Native PHP Session
// ---------------------------------------------------------------------------
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name($config['session']['name']);
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => (bool) $config['session']['secure'],
    'httponly' => true,
    'samesite' => $config['session']['samesite'],
]);
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ---------------------------------------------------------------------------
// Dependency Wiring
// ---------------------------------------------------------------------------
$request = Request::capture();
$router = new Router();

$database = new Database($config['db']);
$pdo = $database->getConnection();

$uploader = new FileUploader($config['uploads']);

// Models
$userModel = new User($pdo);
$hotelModel = new Hotel($pdo);
$roomModel = new Room($pdo);
$amenityModel = new Amenity($pdo);
$bookingModel = new Booking($pdo);
$dashboardModel = new Dashboard($pdo);

// Middleware
$authMiddleware = new AuthMiddleware($userModel, $config['session']['lifetime']);
$requireAuth = $authMiddleware->requireAuth();
$optionalAuth = $authMiddleware->optionalAuth();
$verifyCsrf = CsrfMiddleware::verify();

$adminOnly = RoleMiddleware::allow(['admin']);
$adminOrManager = RoleMiddleware::allow(['admin', 'manager']);
$managerOrAdmin = RoleMiddleware::allow(['manager', 'admin']);
$customerOnly = RoleMiddleware::allow(['customer']);

// Services
$authService = new AuthService($userModel);
$userService = new UserService($userModel, $hotelModel);
$hotelService = new HotelService($hotelModel, $amenityModel, $userModel, $uploader);
$roomService = new RoomService($roomModel, $hotelModel, $userModel);
$amenityService = new AmenityService($amenityModel, $hotelModel, $userModel);
$availabilityService = new AvailabilityService($roomModel, $hotelModel, $bookingModel);
$bookingService = new BookingService($pdo, $bookingModel, $roomModel, $userModel, $availabilityService);
$dashboardService = new DashboardService($dashboardModel, $userModel);

// Controllers
$authController = new AuthController($authService);
$userController = new UserController($userService, $authService);
$hotelController = new HotelController($hotelService);
$roomController = new RoomController($roomService);
$amenityController = new AmenityController($amenityService);
$availabilityController = new AvailabilityController($availabilityService);
$bookingController = new BookingController($bookingService);
$dashboardController = new DashboardController($dashboardService);

// ---------------------------------------------------------------------------
// Route Definitions
// ---------------------------------------------------------------------------

// Health check
$router->get('/api/health', static function () use ($pdo): void {
    $pdo->query('SELECT 1');
    Response::success('Hotel Management API is healthy.', [
        'status' => 'ok',
        'database' => 'connected',
        'timestamp' => gmdate('c'),
    ]);
});

// Serve validated hotel image uploads safely
$router->get('/api/uploads/hotels/{filename}', static function (Request $req) use ($uploader): void {
    $filename = (string) $req->param('filename');
    $path = $uploader->resolveHotelImagePath($filename);
    if ($path === null) {
        throw AppException::notFound('Image not found.');
    }

    $finfo = new \finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($path) ?: 'application/octet-stream';

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: public, max-age=86400');
    readfile($path);
    exit;
});

// A. Authentication & Profile API
$router->post('/api/auth/register', [$authController, 'register']);
$router->post('/api/auth/login', [$authController, 'login']);
$router->post('/api/auth/logout', [$authController, 'logout'], [$requireAuth, $verifyCsrf]);
$router->get('/api/auth/me', [$authController, 'me'], [$requireAuth]);
$router->get('/api/auth/csrf', [$authController, 'csrf']);

$router->get('/api/users/profile', [$userController, 'getProfile'], [$requireAuth]);
$router->put('/api/users/profile', [$userController, 'updateProfile'], [$requireAuth, $verifyCsrf]);
$router->put('/api/users/password', [$userController, 'changePassword'], [$requireAuth, $verifyCsrf]);

// Admin User Management API
$router->get('/api/users', [$userController, 'index'], [$requireAuth, $adminOnly]);
$router->get('/api/users/{id}', [$userController, 'show'], [$requireAuth, $adminOnly]);
$router->post('/api/users', [$userController, 'store'], [$requireAuth, $adminOnly, $verifyCsrf]);
$router->put('/api/users/{id}', [$userController, 'update'], [$requireAuth, $adminOnly, $verifyCsrf]);
$router->delete('/api/users/{id}', [$userController, 'destroy'], [$requireAuth, $adminOnly, $verifyCsrf]);
$router->get('/api/users/{id}/hotels', [$userController, 'assignedHotels'], [$requireAuth, $adminOnly]);
$router->put('/api/users/{id}/hotels', [$userController, 'syncAssignedHotels'], [$requireAuth, $adminOnly, $verifyCsrf]);

// B. Hotel API
$router->get('/api/hotels', [$hotelController, 'index'], [$optionalAuth]);
$router->get('/api/hotels/{id}', [$hotelController, 'show'], [$optionalAuth]);
$router->post('/api/hotels', [$hotelController, 'store'], [$requireAuth, $adminOnly, $verifyCsrf]);
$router->put('/api/hotels/{id}', [$hotelController, 'update'], [$requireAuth, $adminOrManager, $verifyCsrf]);
$router->post('/api/hotels/{id}/image', [$hotelController, 'uploadImage'], [$requireAuth, $adminOrManager, $verifyCsrf]);
$router->delete('/api/hotels/{id}', [$hotelController, 'destroy'], [$requireAuth, $adminOnly, $verifyCsrf]);
$router->get('/api/hotels/{id}/managers', [$hotelController, 'managers'], [$requireAuth, $adminOnly]);
$router->put('/api/hotels/{id}/managers', [$hotelController, 'syncManagers'], [$requireAuth, $adminOnly, $verifyCsrf]);

// C. Room API
$router->get('/api/rooms', [$roomController, 'index'], [$optionalAuth]);
$router->get('/api/rooms/{id}', [$roomController, 'show'], [$optionalAuth]);
$router->post('/api/rooms', [$roomController, 'store'], [$requireAuth, $adminOrManager, $verifyCsrf]);
$router->put('/api/rooms/{id}', [$roomController, 'update'], [$requireAuth, $adminOrManager, $verifyCsrf]);
$router->delete('/api/rooms/{id}', [$roomController, 'destroy'], [$requireAuth, $adminOrManager, $verifyCsrf]);
$router->get('/api/hotels/{id}/rooms', [$roomController, 'byHotel'], [$optionalAuth]);

// D. Availability API
$router->get('/api/availability', [$availabilityController, 'check']);
$router->get('/api/hotels/{id}/available-rooms', [$availabilityController, 'availableRoomsByHotel']);

// E. Amenities API
$router->get('/api/amenities', [$amenityController, 'index']);
$router->get('/api/amenities/{id}', [$amenityController, 'show']);
$router->post('/api/amenities', [$amenityController, 'store'], [$requireAuth, $adminOrManager, $verifyCsrf]);
$router->put('/api/amenities/{id}', [$amenityController, 'update'], [$requireAuth, $adminOrManager, $verifyCsrf]);
$router->delete('/api/amenities/{id}', [$amenityController, 'destroy'], [$requireAuth, $adminOnly, $verifyCsrf]);
$router->get('/api/hotels/{id}/amenities', [$amenityController, 'byHotel'], [$optionalAuth]);
$router->post('/api/hotels/{id}/amenities', [$amenityController, 'attachToHotel'], [$requireAuth, $adminOrManager, $verifyCsrf]);
$router->put('/api/hotels/{id}/amenities', [$amenityController, 'syncForHotel'], [$requireAuth, $adminOrManager, $verifyCsrf]);
$router->delete('/api/hotels/{id}/amenities/{amenityId}', [$amenityController, 'detachFromHotel'], [$requireAuth, $adminOrManager, $verifyCsrf]);

// F. Booking API
$router->get('/api/bookings', [$bookingController, 'index'], [$requireAuth]);
$router->get('/api/bookings/{id}', [$bookingController, 'show'], [$requireAuth]);
$router->post('/api/bookings', [$bookingController, 'store'], [$requireAuth, $verifyCsrf]);
$router->put('/api/bookings/{id}', [$bookingController, 'update'], [$requireAuth, $verifyCsrf]);
$router->patch('/api/bookings/{id}/status', [$bookingController, 'updateStatus'], [$requireAuth, $verifyCsrf]);
$router->delete('/api/bookings/{id}', [$bookingController, 'destroy'], [$requireAuth, $verifyCsrf]);

// G. Dashboard & Statistics API
$router->get('/api/dashboard', [$dashboardController, 'index'], [$requireAuth]);
$router->get('/api/dashboard/admin', [$dashboardController, 'admin'], [$requireAuth, $adminOnly]);
$router->get('/api/dashboard/manager', [$dashboardController, 'manager'], [$requireAuth, $managerOrAdmin]);
$router->get('/api/dashboard/customer', [$dashboardController, 'customer'], [$requireAuth, $customerOnly]);

// Dispatch!
$router->dispatch($request);
