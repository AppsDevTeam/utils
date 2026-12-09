<?php

declare(strict_types=1);

namespace ADT\Utils;

use Nette\Application\BadRequestException;
use Nette\Application\Response;
use Nette\Application\Responses\FileResponse;
use Nette\Http\IRequest;
use Nette\Http\IResponse;

/**
 * FileResponse that does not stream the file through PHP: after the access check the file is handed to nginx
 * (X-Accel-Redirect) and the FPM worker is free at once. With FileResponse every download holds a worker for the
 * whole transfer (a slow client = minutes, the pool runs out) and counts into max_execution_time.
 *
 * nginx has to pass X_ACCEL_LOCATION (an internal location aliased to X_ACCEL_ROOT) and X_ACCEL_ROOT (a directory
 * mounted to the same path in nginx and PHP) - recipe basic of adt/recipes. Without them (CLI, tests, a project
 * without the recipe) and for a file outside X_ACCEL_ROOT the file is sent by FileResponse.
 */
final class XAccelFileResponse implements Response
{
	private readonly string $name;

	public function __construct(
		private readonly string $file,
		?string $name = null,
		private readonly string $contentType = 'application/octet-stream',
		private readonly bool $forceDownload = true,
	) {
		if (!is_file($file) || !is_readable($file)) {
			throw new BadRequestException("File '$file' doesn't exist or is not readable.");
		}

		$this->name = $name ?? basename($file);
	}

	public function send(IRequest $httpRequest, IResponse $httpResponse): void
	{
		$uri = self::internalUri($this->file, $_SERVER);
		if ($uri === null) {
			(new FileResponse($this->file, $this->name, $this->contentType, $this->forceDownload))->send($httpRequest, $httpResponse);
			return;
		}

		// nginx keeps only Content-Type, Content-Disposition, Cache-Control, Expires and Set-Cookie of a response
		// with X-Accel-Redirect, other headers of PHP (e.g. Content-Security-Policy) are dropped
		$httpResponse->setContentType($this->contentType);
		$name = str_replace(["\r", "\n", "\0", '"', '\\'], '', $this->name);
		$httpResponse->setHeader(
			'Content-Disposition',
			($this->forceDownload ? 'attachment' : 'inline')
			. '; filename="' . $name . '"'
			. '; filename*=utf-8\'\'' . rawurlencode($this->name),
		);
		$httpResponse->setHeader('X-Accel-Redirect', $uri);
	}

	/**
	 * @param array<string, mixed> $server
	 */
	public static function internalUri(string $file, array $server): ?string
	{
		$location = $server['X_ACCEL_LOCATION'] ?? null;
		$root = $server['X_ACCEL_ROOT'] ?? null;
		if (!is_string($location) || $location === '' || !is_string($root) || $root === '') {
			return null;
		}

		// realpath: the symlinks of a release (current/, shared_dirs) may point elsewhere in nginx and .. would leave X_ACCEL_ROOT
		$path = realpath($file);
		$root = rtrim($root, '/') . '/';
		if ($path === false || !str_starts_with($path, $root)) {
			return null;
		}

		return rtrim($location, '/') . '/'
			. implode('/', array_map(rawurlencode(...), explode('/', substr($path, strlen($root)))));
	}
}
