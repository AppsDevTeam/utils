<?php
declare(strict_types=1);

namespace ADT\Utils\Filters;

use ADT\Utils\FileSystem;
use Exception;
use Imagick;
use ImagickException;
use Nette\Utils\ImageException;

class Image
{
	private string $path;
	private string $dir;
	private int $multiplier;

	public function __construct(string $path, string $dir = 'thumbnails', int $multiplier = 2)
	{
		$this->path = $path;
		$this->dir = $dir;
		$this->multiplier = $multiplier;
	}

	const FormatToExtensions = [
		IMAGETYPE_WEBP => 'webp'
	];

	const ExtensionsToFormat = [
		'webp' => IMAGETYPE_WEBP
	];

	/**
	 * @throws Exception
	 */
	public function format(string $url, int $width, int $height, int $mode = \Nette\Utils\Image::OrSmaller, int $format = IMAGETYPE_WEBP): string
	{
		$originalUrl = $url;

		$isRemoteUrl = $this->isRemoteUrl($url);
		if (!$isRemoteUrl) {
			$url = trim($url, '/');
			if (!file_exists($this->path . '/' . $url)) {
				return $originalUrl;
			}
		}

		$ext = pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION);
		if ($ext === 'svg') {
			return $originalUrl;
		}

		list($urlWithoutExtension,) = $this->splitUrlOnLastDot($isRemoteUrl ? $this->removeProtocol($url) : $url);
		$width = $width * $this->multiplier;
		$height = $height * $this->multiplier;
		$newFile = $this->dir . '/' . $urlWithoutExtension . '_' . $width . '_' . $height . '_' . $mode . '_' . $ext . '.' . self::FormatToExtensions[$format];

		// the filter runs on every render and an original may have megabytes, so it is read only when the thumbnail is missing
		if (file_exists($this->path . '/' . $newFile)) {
			return '/' . $newFile;
		}

		if (!$this->canResize()) {
			return $originalUrl;
		}

		$contents = $isRemoteUrl ? @file_get_contents($url) : file_get_contents($this->path . '/' . $url);
		if (!$contents || $this->isAnimatedGif($contents)) {
			return $originalUrl;
		}

		$this->createImage($contents, $width, $height, $mode, $format, $this->path . '/' . $newFile);

		return '/' . $newFile;
	}

	private function isRemoteUrl(string $url): bool
	{
		$parsedUrl = parse_url($url);

		if (isset($parsedUrl['scheme'])) {
			return in_array($parsedUrl['scheme'], ['http', 'https']);
		}

		return false;
	}

	/**
	 * Thanks to ZeBadger for original example, and Davide Gualano for pointing me to it
	 * Original at http://it.php.net/manual/en/function.imagecreatefromgif.php#59787
	 **/
	private function isAnimatedGif($fileContents): bool
	{
		$raw = $fileContents;

		$offset = 0;
		$frames = 0;
		while ($frames < 2)
		{
			$where1 = strpos($raw, "\x00\x21\xF9\x04", $offset);
			if ( $where1 === false )
			{
				break;
			}
			else
			{
				$offset = $where1 + 1;
				$where2 = strpos( $raw, "\x00\x2C", $offset );
				if ( $where2 === false )
				{
					break;
				}
				else
				{
					if ( $where1 + 8 == $where2 )
					{
						$frames ++;
					}
					$offset = $where2 + 1;
				}
			}
		}

		return $frames > 1;
	}

	private function splitUrlOnLastDot(string $url): array
	{
		$lastDotPos = strrpos($url, '.');

		if ($lastDotPos !== false) {
			$part1 = substr($url, 0, $lastDotPos);
			$part2 = substr($url, $lastDotPos + 1);
			return [$part1, $part2];
		}

		return [$url, ''];
	}

	private function removeProtocol(string $url): string
	{
		return preg_replace("/^https?:\/\//", "", $url);
	}

	/**
	 * @throws ImageException
	 */
	public function createImageFromThumbnailUrl(string $url): bool
	{
		$info = pathinfo($url);
		if (empty($info['extension'])) {
			return false;
		}
		$format = $info['extension'];
		if (!array_key_exists($format, static::ExtensionsToFormat)) {
			return false;
		}

		if (empty($info['filename'])) {
			return false;
		}
		$fileInfo = pathinfo($info['filename']);

		if (empty($fileInfo['filename'])) {
			return false;
		}
		$segments = explode('_', $fileInfo['filename']);

		$extension = array_pop($segments);
		$mode = (int)array_pop($segments);
		$height = (int)array_pop($segments);
		$width = (int)array_pop($segments);
		$originalFile = $info['dirname'] . '/' . implode('_', $segments) . '.' . $extension;
		if (!file_exists($this->path . '/' . $originalFile) || !$this->canResize()) {
			return false;
		}
		$this->createImage(file_get_contents($this->path . '/' . $originalFile), $width, $height, $mode, static::ExtensionsToFormat[$format], $this->path . '/' . $this->dir . '/' . $url);

		return true;
	}

	/**
	 * @throws ImageException
	 * @throws Exception
	 */
	protected function createImage(string $contents, int $width, int $height, int $mode, int $format, string $newFile): void
	{
		// thumbnail already exists
		if (file_exists($newFile)) {
			return;
		}

		FileSystem::createDirAtomically(dirname($newFile));

		if (extension_loaded('imagick')) {
			$this->createImageWithImagick($contents, $width, $height, $mode, $format, $newFile);
			return;
		}

		$prevErrorHandler = set_error_handler(function ($errno, $errstr) use (&$prevErrorHandler) {
			if ($errno === E_USER_WARNING && $errstr === 'Nette\Utils\Image::fromString(): gd-png: libpng warning: iCCP: known incorrect sRGB profile') {
				return true;
			}
			return $prevErrorHandler ? $prevErrorHandler(...func_get_args()) : false;
		});
		$image = \Nette\Utils\Image::fromString($contents);
		set_error_handler($prevErrorHandler);
		$image->resize($width, $height, $mode);
		$image->save($newFile, 100, $format);
	}

	/**
	 * Imagick decodes a JPEG already reduced to the thumbnail size and outside memory_limit,
	 * GD always decodes the whole original into PHP memory at about 4 B per pixel.
	 *
	 * @throws ImagickException
	 */
	private function createImageWithImagick(string $contents, int $width, int $height, int $mode, int $format, string $newFile): void
	{
		// Cover is resized to cover the box and cropped to it in the middle, the same as Nette\Utils\Image::resize()
		$cover = (bool) ($mode & \Nette\Utils\Image::Cover);
		$resizeMode = $cover ? \Nette\Utils\Image::OrBigger : $mode;

		$image = new Imagick();
		$size = @getimagesizefromstring($contents);
		if ($size) {
			$newSize = \Nette\Utils\Image::calculateSize($size[0], $size[1], $width, $height, $resizeMode);
			$image->setOption('jpeg:size', $newSize[0] . 'x' . $newSize[1]);
		}
		$image->readImageBlob($contents);
		$newSize ??= \Nette\Utils\Image::calculateSize($image->getImageWidth(), $image->getImageHeight(), $width, $height, $resizeMode);

		if ($image->getImageColorspace() === Imagick::COLORSPACE_CMYK) {
			$image->transformImageColorspace(Imagick::COLORSPACE_SRGB);
		}
		$image->thumbnailImage($newSize[0], $newSize[1]);
		if ($cover) {
			$image->cropImage($width, $height, (int) round(($newSize[0] - $width) / 2), (int) round(($newSize[1] - $height) / 2));
			$image->setImagePage(0, 0, 0, 0);
		}
		$image->setImageFormat(self::FormatToExtensions[$format]);
		$image->setImageCompressionQuality(100);
		$image->writeImage($newFile);
		$image->clear();
	}

	private function canResize(): bool
	{
		return extension_loaded('imagick') || extension_loaded('gd');
	}

	public function getPath(): string
	{
		return $this->path;
	}

	public function getDir(): string
	{
		return $this->dir;
	}
}
