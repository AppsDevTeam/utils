<?php
use ADT\Utils\Filters\Image;
use Tester\Assert;

require __DIR__ . '/../vendor/autoload.php';
Tester\Environment::setup();

if (!extension_loaded('gd')) {
	Tester\Environment::skip('GD extension is required.');
}

$base = sys_get_temp_dir() . '/adt-utils-image-' . uniqid();
mkdir($base);

function createJpeg(string $file, int $width, int $height): void
{
	$image = imagecreatetruecolor($width, $height);
	imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, imagecolorallocate($image, 200, 100, 50));
	imagejpeg($image, $file);
}

$filter = new Image($base);

// creates the thumbnail
createJpeg($base . '/photo.jpeg', 400, 300);
$thumbnail = $filter->format('/photo.jpeg', 50, 50);
Assert::same('/thumbnails/photo_100_100_' . Nette\Utils\Image::OrSmaller . '_jpeg.webp', $thumbnail);
Assert::true(is_file($base . $thumbnail));
Assert::same([100, 75], array_slice(getimagesize($base . $thumbnail), 0, 2));

// an existing thumbnail is returned without reading the original
chmod($base . '/photo.jpeg', 0);
Assert::same($thumbnail, $filter->format('/photo.jpeg', 50, 50));
chmod($base . '/photo.jpeg', 0644);

// a missing original and an SVG are returned as they are
Assert::same('/missing.jpeg', $filter->format('/missing.jpeg', 50, 50));
file_put_contents($base . '/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
Assert::same('/logo.svg', $filter->format('/logo.svg', 50, 50));
Assert::false(is_dir($base . '/thumbnails/logo_100_100_' . Nette\Utils\Image::OrSmaller . '_svg.webp'));

// an original too large for memory_limit is decoded with a temporarily raised limit, which is restored afterwards
createJpeg($base . '/large.jpeg', 4000, 3000);
$limit = (int) ceil((memory_get_usage(true) + 30 * 1024 * 1024) / 1024 / 1024) . 'M';
ini_set('memory_limit', $limit);
$thumbnail = $filter->format('/large.jpeg', 100, 100);
Assert::same('/thumbnails/large_200_200_' . Nette\Utils\Image::OrSmaller . '_jpeg.webp', $thumbnail);
Assert::true(is_file($base . $thumbnail));
Assert::same($limit, ini_get('memory_limit'));
ini_set('memory_limit', '-1');

Nette\Utils\FileSystem::delete($base);
