<?php

declare(strict_types=1);

use ADT\Utils\OutboundHttp;
use Tester\Assert;

require __DIR__ . '/../vendor/autoload.php';
Tester\Environment::setup();

// No network: only schemes, ports and addresses that are rejected before connecting or resolve locally.
$rejected = [
	'php://filter' => 'php://filter/convert.base64-encode/resource=/var/www/html/.env',
	'file://' => 'file:///etc/passwd',
	'file://localhost' => 'file://localhost/etc/passwd',
	'ftp' => 'ftp://example.com/style.css',
	'gopher' => 'gopher://127.0.0.1:6379/_INFO',
	'loopback' => 'http://127.0.0.1/',
	'localhost' => 'http://localhost/',
	'decimal loopback' => 'http://2130706433/',
	'private 10/8' => 'http://10.0.0.1/',
	'private 192.168/16' => 'https://192.168.1.1/',
	'cloud metadata' => 'http://169.254.169.254/latest/meta-data/',
	'0.0.0.0' => 'http://0.0.0.0/',
	'IPv6 loopback' => 'http://[::1]/',
	'other port' => 'https://example.com:8080/style.css',
	'no host' => 'https:///style.css',
	'not a URL' => 'style.css',
	'hex loopback' => 'http://0x7f000001/',
	'octal loopback' => 'http://0177.0.0.1/',
	'short loopback' => 'http://127.1/',
	'IPv4-mapped IPv6' => 'http://[::ffff:127.0.0.1]/',
	'carrier-grade NAT' => 'http://100.64.0.1/',
	'userinfo' => 'http://example.com@127.0.0.1/',
	'userinfo on a public host' => 'http://user:pass@1.1.1.1/',
	'backslash' => 'http://1.1.1.1\@127.0.0.1/',
	'whitespace' => "http://1.1.1.1 /",
	'port 0' => 'http://1.1.1.1:0/',
];

$http = new OutboundHttp();
foreach ($rejected as $name => $url) {
	Assert::null($http->get($url), $name);
}

$resolve = (new ReflectionMethod(OutboundHttp::class, 'resolve'))->getClosure($http);
Assert::same(['1.1.1.1', 443, '1.1.1.1'], $resolve('https://1.1.1.1/style.css'));
Assert::same(['1.1.1.1', 80, '1.1.1.1'], $resolve('HTTP://1.1.1.1:80/style.css?v=1#x'));
Assert::same(['1.1.1.1', 443, '1.1.1.1'], $resolve('http://1.1.1.1:443/'));
