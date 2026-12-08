<?php
/**
 * @phpIni max_memory_limit=64M
 * @phpIni memory_limit=64M
 */
use ADT\Utils\Filters\Image;
use Tester\Assert;

require __DIR__ . '/../vendor/autoload.php';
Tester\Environment::setup();

if (PHP_VERSION_ID < 80500) {
	Tester\Environment::skip('max_memory_limit exists since PHP 8.5.');
}

if (!extension_loaded('gd')) {
	Tester\Environment::skip('GD extension is required.');
}

$base = sys_get_temp_dir() . '/adt-utils-image-' . uniqid();
mkdir($base);

// a small JPEG whose header declares 6000 x 4000 px - decoding would need about 96 MB
ob_start();
imagejpeg(imagecreatetruecolor(16, 16));
$jpeg = ob_get_clean();
$sof = strpos($jpeg, "\xFF\xC0");
file_put_contents($base . '/large.jpeg', substr_replace($jpeg, pack('nn', 4000, 6000), $sof + 5, 4));

// an original too large for a limit that cannot be raised is returned as it is, without the thumbnail
Assert::same('/large.jpeg', (new Image($base))->format('/large.jpeg', 100, 100));
Assert::false(is_file($base . '/thumbnails/large_200_200_' . Nette\Utils\Image::OrSmaller . '_jpeg.webp'));
Assert::same('64M', ini_get('memory_limit'));

Nette\Utils\FileSystem::delete($base);
