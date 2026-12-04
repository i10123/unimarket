<?php
declare(strict_types=1);

const LOGIN_PAGE = '/pages/auth/login.html';
const CATALOG_PAGE = '/pages/catalog.html';
const GUEST_PAGES = [
    '/index.html', 
    LOGIN_PAGE, 
    '/pages/auth/register.html', 
    '/pages/auth/recovery.html'
];
const USER_PAGES = [
    CATALOG_PAGE,
    '/pages/material.html',
    '/pages/publish.html',
    '/pages/favorites.html',
    '/pages/author.html',
    '/pages/account.html',
    '/pages/purchases.html',
    '/pages/sales.html',
    '/pages/settings.html',
];
const API = ['auth', 'market', 'deals', 'account', 'download'];

// работа с адресом (удаление параметров)
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
$path = $path === '/' ? '/index.html' : $path;

// правила безопасности для браузера
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; "
    . "img-src 'self'; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; "
    . "base-uri 'none'; form-action 'self'");

// решает, какой PHP-файл обработает запрос к API
if (preg_match('#^/api/([a-z]+)$#D', $path, $match) && in_array($match[1], API, true)) {
    require __DIR__ . "/backend/api/$match[1].php";
    exit;
}

if (in_array($path, [...GUEST_PAGES, ...USER_PAGES], true)) {
    servePage($path);
    exit;
}

http_response_code(404);
echo 'Страница не найдена.';

// Проверяет доступ к известной HTML-странице и отдаёт её содержимое
function servePage(string $path): void
{
    // GET запрашивает страницу целиком, HEAD — только её заголовки
    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
        http_response_code(405);
        header('Allow: GET, HEAD');
        exit;
    }

    require __DIR__ . '/backend/bootstrap.php';
    startSession();
    header('Cache-Control: no-store');

    $loggedIn = isset($_SESSION['user_id']);
    $isGuestPage = in_array($path, GUEST_PAGES, true);
    if ($isGuestPage && $loggedIn) {
        redirect(CATALOG_PAGE);
    }
    if (!$isGuestPage && !$loggedIn) {
        redirect(LOGIN_PAGE);
    }

    // отдаёт браузеру HTML-страницу
    header('Content-Type: text/html; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        readfile(__DIR__ . $path);
    }
}

function redirect(string $location): never
{
    header('Location: ' . $location);
    exit;
}