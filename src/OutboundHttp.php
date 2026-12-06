<?php

declare(strict_types=1);

namespace ADT\Utils;

/**
 * GET of a URL supplied by a user (images, CSS, webhooks) without SSRF: only http/https on ports 80/443 and only
 * public IPv4 addresses. The checked address is pinned for the connection (otherwise DNS rebinding between the check
 * and the connection could return an internal address), every redirect is checked again, short timeout, size limit.
 * Never file_get_contents() for such URLs - it opens php://, file:// and internal services as well.
 */
class OutboundHttp
{
	public const DEFAULT_TIMEOUT = 5;
	public const DEFAULT_MAX_BYTES = 1048576;
	public const DEFAULT_MAX_REDIRECTS = 3;
	public const DEFAULT_USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64; rv:43.0) Gecko/20100101 Firefox/43.0';

	/**
	 * IPv4 special-purpose ranges (IANA registry), checked also where FILTER_FLAG_GLOBAL_RANGE (PHP 8.2+) is missing.
	 */
	private const NON_GLOBAL_RANGES = [
		'0.0.0.0/8',
		'10.0.0.0/8',
		'100.64.0.0/10',
		'127.0.0.0/8',
		'169.254.0.0/16',
		'172.16.0.0/12',
		'192.0.0.0/24',
		'192.0.2.0/24',
		'192.31.196.0/24',
		'192.52.193.0/24',
		'192.88.99.0/24',
		'192.168.0.0/16',
		'192.175.48.0/24',
		'198.18.0.0/15',
		'198.51.100.0/24',
		'203.0.113.0/24',
		'224.0.0.0/4',
		'240.0.0.0/4',
	];

	private int $timeout;
	private int $maxBytes;
	private int $maxRedirects;
	/** @var non-empty-string */
	private string $userAgent;

	/**
	 * @param non-empty-string $userAgent
	 */
	public function __construct(
		int $timeout = self::DEFAULT_TIMEOUT,
		int $maxBytes = self::DEFAULT_MAX_BYTES,
		int $maxRedirects = self::DEFAULT_MAX_REDIRECTS,
		string $userAgent = self::DEFAULT_USER_AGENT
	) {
		$this->timeout = $timeout;
		$this->maxBytes = $maxBytes;
		$this->maxRedirects = $maxRedirects;
		$this->userAgent = $userAgent;
	}

	/**
	 * @return string|null body of a 2xx response; null = address not allowed, error, other status or a limit exceeded
	 */
	public function get(string $url): ?string
	{
		for ($redirects = 0; $redirects <= $this->maxRedirects; $redirects++) {
			$target = $this->resolve($url);
			if ($target === null) {
				return null;
			}

			[$host, $port, $ip] = $target;
			$body = '';
			$tooLarge = false;
			$maxBytes = $this->maxBytes;

			$ch = curl_init($url);
			curl_setopt_array($ch, [
				CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
				CURLOPT_FOLLOWLOCATION => false,
				// a proxy from the environment (http_proxy, https_proxy) would make the pinned address useless
				CURLOPT_PROXY => '',
				CURLOPT_RESOLVE => ["$host:$port:$ip"],
				// any host on any port goes to the checked address, even if curl parsed another host from the URL than parse_url()
				CURLOPT_CONNECT_TO => ["::$ip:$port"],
				CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
				CURLOPT_CONNECTTIMEOUT => $this->timeout,
				CURLOPT_TIMEOUT => $this->timeout,
				CURLOPT_USERAGENT => $this->userAgent,
				CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body, &$tooLarge, $maxBytes): int {
					$body .= $chunk;
					if (strlen($body) > $maxBytes) {
						$tooLarge = true;
						return 0;
					}
					return strlen($chunk);
				},
			]);

			$ok = curl_exec($ch);
			$status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
			$location = curl_getinfo($ch, CURLINFO_REDIRECT_URL);

			if ($ok === false || $tooLarge) {
				return null;
			}

			if ($status >= 300 && $status < 400 && is_string($location) && $location !== '') {
				$url = $location;
				continue;
			}

			return $status >= 200 && $status < 300 ? $body : null;
		}

		return null;
	}

	/**
	 * @return array{string, int, string}|null host, port and the checked IP; null = address not allowed
	 */
	private function resolve(string $url): ?array
	{
		// whitespace, control characters and backslashes are parsed differently by parse_url() and curl
		if (preg_match('~[\x00-\x20\x7F\\\\]~', $url)) {
			return null;
		}

		$parts = parse_url($url);
		if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
			return null;
		}

		// userinfo: "http://public.example@127.0.0.1/" tricks humans and parsers alike, nobody needs it here
		if (isset($parts['user']) || isset($parts['pass'])) {
			return null;
		}

		$scheme = strtolower($parts['scheme']);
		if (!in_array($scheme, ['http', 'https'], true)) {
			return null;
		}

		$port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
		if (!in_array($port, [80, 443], true)) {
			return null;
		}

		$host = $this->normalizeHost($parts['host']);
		if ($host === null) {
			return null;
		}

		$ips = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ? [$host] : (gethostbynamel($host) ?: []);
		if (!$ips) {
			return null;
		}

		foreach ($ips as $ip) {
			if (!self::isPublicIpv4($ip)) {
				return null;
			}
		}

		return [$host, $port, $ips[0]];
	}

	/**
	 * Dotted-quad IPv4 or a DNS name. IPv6 literals and numeric forms that inet_aton() would accept
	 * (2130706433, 0x7f.1, 127.1, 0177.0.0.1) are rejected.
	 */
	private function normalizeHost(string $host): ?string
	{
		$host = strtolower(rtrim($host, '.'));

		if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
			return $host;
		}

		if (preg_match('~[^\x21-\x7E]~', $host) && function_exists('idn_to_ascii')) {
			$host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
			if ($host === false) {
				return null;
			}
		}

		$label = '[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?';
		// the last label must start with a letter, so no numeric form of an IP address passes as a hostname
		$tld = '[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?';
		if (strlen($host) > 253 || !preg_match("~^(?:$label\\.)*$tld\$~D", $host)) {
			return null;
		}

		return $host;
	}

	private static function isPublicIpv4(string $ip): bool
	{
		if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
			return false;
		}

		if (defined('FILTER_FLAG_GLOBAL_RANGE') && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
			return false;
		}

		$long = ip2long($ip);
		foreach (self::NON_GLOBAL_RANGES as $range) {
			[$subnet, $bits] = explode('/', $range);
			$mask = -1 << (32 - (int) $bits);
			if (($long & $mask) === (ip2long($subnet) & $mask)) {
				return false;
			}
		}

		return true;
	}
}
