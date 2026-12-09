<?php

declare(strict_types=1);

use ADT\Utils\XAccelFileResponse;
use Tester\Assert;

require __DIR__ . '/../vendor/autoload.php';
Tester\Environment::setup();

// The layout of a deploy: current/ -> releases/1, data of the release -> shared/data
$root = sys_get_temp_dir() . '/adt-utils-xaccel-' . uniqid();
mkdir($root . '/releases/1/www', 0777, true);
mkdir($root . '/shared/data/sub', 0777, true);
symlink('../../shared/data', $root . '/releases/1/data');
symlink('releases/1', $root . '/current');
$name = 'dokument s mezerou č?#%.pdf';
file_put_contents($root . '/shared/data/sub/' . $name, 'pdf');
$outside = tempnam(sys_get_temp_dir(), 'adt-utils-xaccel-outside');

$server = ['X_ACCEL_LOCATION' => '/_x_accel/', 'X_ACCEL_ROOT' => $root . '/'];
$expected = '/_x_accel/shared/data/sub/dokument%20s%20mezerou%20%C4%8D%3F%23%25.pdf';

// symlinks resolved, every segment encoded, '/' kept
Assert::same($expected, XAccelFileResponse::internalUri($root . '/current/data/sub/' . $name, $server));

// .. cannot leave the root, inside the root it resolves
Assert::same($expected, XAccelFileResponse::internalUri($root . '/current/www/../data/sub/' . $name, $server));
Assert::null(XAccelFileResponse::internalUri($root . '/current/../../' . basename($outside), $server));

// a file outside the root goes through FileResponse
Assert::null(XAccelFileResponse::internalUri($outside, $server));

// a directory next to the root sharing its prefix (/var/www/html2 for /var/www/html) is outside
mkdir($root . '2');
file_put_contents($root . '2/file', 'x');
Assert::null(XAccelFileResponse::internalUri($root . '2/file', ['X_ACCEL_ROOT' => $root] + $server));

// trailing slashes are optional
Assert::same($expected, XAccelFileResponse::internalUri($root . '/current/data/sub/' . $name, ['X_ACCEL_LOCATION' => '/_x_accel', 'X_ACCEL_ROOT' => $root]));

// without the parameters of nginx (CLI, tests, a project without the recipe) and for a missing file
Assert::null(XAccelFileResponse::internalUri($root . '/current/data/sub/' . $name, []));
Assert::null(XAccelFileResponse::internalUri($root . '/current/data/sub/' . $name, ['X_ACCEL_LOCATION' => '/_x_accel/']));
Assert::null(XAccelFileResponse::internalUri($root . '/current/data/sub/' . $name, ['X_ACCEL_LOCATION' => '', 'X_ACCEL_ROOT' => $root]));
Assert::null(XAccelFileResponse::internalUri($root . '/current/data/missing.pdf', $server));

// like FileResponse, a missing file is a 404 already in the constructor
Assert::exception(
	fn() => new XAccelFileResponse($root . '/current/data/missing.pdf'),
	Nette\Application\BadRequestException::class,
);

// send(): nginx gets the file, PHP sends only the headers (Nette\Http\Response reads headers_list(), empty in CLI)
$_SERVER += $server;
$response = new class implements Nette\Http\IResponse {
	public array $headers = [];
	public function setCode(int $code, ?string $reason = null) { return $this; }
	public function getCode(): int { return 200; }
	public function setHeader(string $name, string $value) { $this->headers[$name] = $value; return $this; }
	public function addHeader(string $name, string $value) { $this->headers[$name] = $value; return $this; }
	public function setContentType(string $type, ?string $charset = null) { $this->headers['Content-Type'] = $type; return $this; }
	public function redirect(string $url, int $code = self::S302_Found): void {}
	public function setExpiration(?string $expire) { return $this; }
	public function isSent(): bool { return false; }
	public function getHeader(string $header): ?string { return $this->headers[$header] ?? null; }
	public function getHeaders(): array { return $this->headers; }
	public function setCookie(string $name, string $value, string|int|\DateTimeInterface|null $expire, ?string $path = null, ?string $domain = null, ?bool $secure = null, ?bool $httpOnly = null) { return $this; }
	public function deleteCookie(string $name, ?string $path = null, ?string $domain = null, ?bool $secure = null) {}
};
ob_start();
(new XAccelFileResponse($root . '/current/data/sub/' . $name, null, 'application/pdf', false))->send(new Nette\Http\Request(new Nette\Http\UrlScript('https://example.com/')), $response);
Assert::same('', ob_get_clean());
Assert::same($expected, $response->getHeader('X-Accel-Redirect'));
Assert::same('application/pdf', $response->getHeader('Content-Type'));
Assert::same("inline; filename=\"dokument s mezerou č?#%.pdf\"; filename*=utf-8''dokument%20s%20mezerou%20%C4%8D%3F%23%25.pdf", $response->getHeader('Content-Disposition'));
