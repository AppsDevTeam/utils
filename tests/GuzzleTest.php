<?php

declare(strict_types=1);

use ADT\Utils\Guzzle;
use GuzzleHttp\Exception\ServerException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Tester\Assert;

require __DIR__ . '/../vendor/autoload.php';
Tester\Environment::setup();

$request = new Request('POST', 'https://whisper.example.com/transcribe?api_key=QSECRET&lang=cs', [
	'Authorization' => 'Basic dmlhcGhvbmU6SEVTTE8=',
	'X-Api-Key' => 'HSECRET',
	'Cookie' => 'PHPSESSID=CSECRET',
	'Content-Type' => 'application/json',
], '{"a":1}');
$response = new Response(504, ['Set-Cookie' => 'sid=RSECRET', 'Content-Type' => 'text/html'], 'Gateway Time-out');

$message = Assert::exception(
	fn() => Guzzle::handleException(new ServerException('timeout', $request, $response)),
	Exception::class
)->getMessage();

foreach (['dmlhcGhvbmU6SEVTTE8=', 'HSECRET', 'CSECRET', 'QSECRET', 'RSECRET'] as $secret) {
	Assert::notContains($secret, $message);
}
Assert::contains('Authorization: Basic [redacted]', $message);
Assert::contains('X-Api-Key: [redacted]', $message);
Assert::contains('api_key=[redacted]&lang=cs', $message);
Assert::contains('Content-Type: application/json', $message);
Assert::contains('Gateway Time-out', $message);
