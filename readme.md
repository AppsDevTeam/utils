## Installation

```composer require adt/utils```
 
## Dependencies

- ADT\Utils\Guzzle => guzzlehttp/guzzle:^6.3
- ADT\Utils\ResultSet => kdyby/doctrine:^3.2
- ADT\Utils\ErrorPresenter, TErrorPresenter => nette/application:^3.2, adt/routing (RouteList)
- ADT\Utils\OutboundHttp => ext-curl (ext-intl for internationalized domain names)
- ADT\Utils\XAccelFileResponse => nette/application:^3.2, nginx of the recipe basic (adt/recipes)

## Error page

`ADT\Utils\ErrorPresenter` renders the error page of production (`Debugger::$errorTemplate`, i.e.
`error.phtml` of adt/configurator or `app/error.phtml` of the project), logs 500 to `exception.log`
and 404 of real visitors (bot detection) to `404.log`. The project extends it in the module of its routes
and sets it as the error presenter:

```php
namespace App\UI\Web\Presenters\Error;

class ErrorPresenter extends \ADT\Utils\ErrorPresenter
{
}
```

```neon
application:
	errorPresenter: Web:Error
```

## Sending a file through nginx

`ADT\Utils\XAccelFileResponse` replaces `Nette\Application\Responses\FileResponse` (same arguments). PHP checks the
access and sends only the headers, nginx sends the file (`X-Accel-Redirect`) - the FPM worker is free at once instead
of streaming the file to the client for the whole download (a slow client holds it for minutes and the pool runs out,
the transfer counts into `max_execution_time`). nginx handles `Range`, `ETag` and `Last-Modified`.

```php
$this->sendResponse(new \ADT\Utils\XAccelFileResponse($file->getPath(), $file->getName(), 'application/pdf', forceDownload: false));
```

nginx passes `X_ACCEL_LOCATION` (an internal location aliased to `X_ACCEL_ROOT`) and `X_ACCEL_ROOT` to PHP - the
recipe `basic` of adt/recipes does it (`/_x_accel/` -> `/var/www/html/`). Without them (CLI, tests, a project
without the recipe) and for a file outside `X_ACCEL_ROOT` (after `realpath()`) the file goes through `FileResponse`.

- The directory of the file has to be mounted in the nginx container to the same path as in PHP. A directory that only
  PHP mounts (e.g. `shared/temp` in a stage compose) ends with a 404 from nginx - use `FileResponse` there.
- nginx keeps only `Content-Type`, `Content-Disposition`, `Cache-Control`, `Expires` and `Set-Cookie` of the response
  of PHP. Other headers (`Content-Security-Policy: sandbox` for HTML and SVG shown inline) are dropped, such files
  need `FileResponse`.

## Fetching a URL supplied by a user

`ADT\Utils\OutboundHttp` downloads a URL that comes from a user, a partner or another system (images, CSS,
webhooks) without SSRF - the request can reach only public web servers, never the server itself or the internal
network. Never use `file_get_contents()`, `fopen()` or a plain HTTP client for such URLs.

```php
$http = new \ADT\Utils\OutboundHttp(); // timeout 5 s, 1 MiB, 3 redirects
$body = $http->get($url); // body of a 2xx response, null otherwise

$http = new \ADT\Utils\OutboundHttp(timeout: 10, maxBytes: 5 * 1024 * 1024, maxRedirects: 0);
```

```neon
services:
	- ADT\Utils\OutboundHttp
```

`get()` returns `null` (without an exception) for a URL that is not allowed, a network error, a timeout, a status
other than 2xx, too many redirects or a body over `maxBytes`. What it protects against:

- **other schemes** - only `http` and `https`; `php://filter`, `file://`, `ftp://`, `gopher://` (requests to Redis,
  memcached ...) are rejected
- **internal addresses** - every address of the host must be a public IPv4 (`FILTER_FLAG_GLOBAL_RANGE` and the IANA
  special-purpose ranges: loopback, private, link-local incl. cloud metadata `169.254.169.254`, CGNAT, `0.0.0.0`,
  multicast, documentation ranges); IPv6 is not supported (IPv6 literals are rejected, only A records are used)
- **other ports** - only 80 and 443
- **obfuscated addresses** - numeric forms of an IP that the resolver would accept (`http://2130706433/`,
  `http://0x7f000001/`, `http://0177.0.0.1/`, `http://127.1/`), `user@host` URLs, backslashes, whitespace and
  control characters (parsed differently by `parse_url()` and curl)
- **DNS rebinding** - the checked IP is pinned for the connection (`CURLOPT_RESOLVE`, `CURLOPT_CONNECT_TO`), so DNS
  cannot return another address between the check and the connection; proxies from the environment are ignored
- **redirects to internal addresses** - redirects are followed by the class, every target is checked again
- **slow or huge responses** blocking a PHP worker or filling the memory - connect and total timeout, the download
  stops at `maxBytes`

Internationalized domain names are converted to punycode when ext-intl is installed, otherwise rejected. The
response body is untrusted content: validate it (image, CSS) before storing or serving it.
