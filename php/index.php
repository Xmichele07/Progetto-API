<?php
require __DIR__ . '/vendor/autoload.php';

use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Factory\AppFactory;

require_once __DIR__ . '/controllers/BankingController.php';
require_once __DIR__ . '/controllers/ConversionsController.php';

// create app
$app = AppFactory::create();
$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();
$errorMiddleware = $app->addErrorMiddleware(true, true, true);

// CORS + JSON default headers (development)
$app->add(function (Request $request, RequestHandlerInterface $handler) {
	$response = $handler->handle($request);
	return $response
		->withHeader('Content-Type', 'application/json; charset=utf-8')
		->withHeader('Access-Control-Allow-Origin', '*')
		->withHeader('Access-Control-Allow-Headers', 'Content-Type, Accept')
		->withHeader('Access-Control-Allow-Methods', 'GET,POST,PUT,DELETE,OPTIONS');
});

// respond to preflight
$app->options('/{routes:.+}', function (Request $request, Response $response) {
	return $response;
});

// DB connection (use env or defaults)
$dbHost = getenv('DB_HOST') ?: 'my_mariadb';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASS') ?: 'ciccio';
$dbName = getenv('DB_NAME') ?: 'banking';

$mysqli = new mysqli($dbHost, $dbUser, $dbPass, $dbName);
if ($mysqli->connect_errno) {
	http_response_code(500);
	echo json_encode(['error' => 'Database connection failed']);
	exit;
}

$controller = new BankingController($mysqli);

// routes
$app->get('/accounts/{id}/transactions', [$controller, 'getTransactions']);
$app->get('/accounts/{id}/transactions/{txId}', [$controller, 'getTransaction']);
$app->post('/accounts/{id}/deposits', [$controller, 'createDeposit']);
$app->post('/accounts/{id}/withdrawals', [$controller, 'createWithdrawal']);
$app->put('/accounts/{id}/transactions/{txId}', [$controller, 'updateTransaction']);
$app->delete('/accounts/{id}/transactions/{txId}', [$controller, 'deleteTransaction']);

$app->get('/accounts/{id}/balance', [$controller, 'getBalance']);
$app->get('/accounts/{id}/balance/convert/fiat', [$controller, 'convertFiat']);
$app->get('/accounts/{id}/balance/convert/crypto', [$controller, 'convertCrypto']);

$app->run();
