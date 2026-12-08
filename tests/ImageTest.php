<?php
use ADT\Utils\Filters\Image;
use Tester\Assert;

require __DIR__ . '/../vendor/autoload.php';
Tester\Environment::setup();

$base = sys_get_temp_dir() . '/adt-utils-image-' . uniqid();
mkdir($base);
$filter = new Image($base);
$mode = Nette\Utils\Image::OrSmaller;

// without Imagick and GD the original is returned as it is
if (!extension_loaded('imagick') && !extension_loaded('gd')) {
	file_put_contents($base . '/photo.jpeg', 'jpeg');
	Assert::same('/photo.jpeg', $filter->format('/photo.jpeg', 50, 50));
	Assert::false(is_dir($base . '/thumbnails'));
	Assert::false($filter->createImageFromThumbnailUrl('photo_100_100_' . $mode . '_jpeg.webp'));
	Nette\Utils\FileSystem::delete($base);
	return;
}

function createJpeg(string $file, int $width, int $height): void
{
	if (extension_loaded('imagick')) {
		$image = new Imagick();
		$image->newImage($width, $height, 'orange', 'jpeg');
		$image->writeImage($file);
		return;
	}
	imagejpeg(imagecreatetruecolor($width, $height), $file);
}

// creates the thumbnail
createJpeg($base . '/photo.jpeg', 400, 300);
$thumbnail = $filter->format('/photo.jpeg', 50, 50);
Assert::same('/thumbnails/photo_100_100_' . $mode . '_jpeg.webp', $thumbnail);
Assert::same([100, 75, IMAGETYPE_WEBP], array_slice(getimagesize($base . $thumbnail), 0, 3));

// an existing thumbnail is returned without reading the original
chmod($base . '/photo.jpeg', 0);
Assert::same($thumbnail, $filter->format('/photo.jpeg', 50, 50));
chmod($base . '/photo.jpeg', 0644);

// Cover crops the image to the box
$thumbnail = $filter->format('/photo.jpeg', 50, 50, Nette\Utils\Image::Cover);
Assert::same([100, 100], array_slice(getimagesize($base . $thumbnail), 0, 2));

// a thumbnail requested by its URL
Assert::true($filter->createImageFromThumbnailUrl('photo_60_60_' . $mode . '_jpeg.webp'));
Assert::same([60, 45], array_slice(getimagesize($base . '/thumbnails/photo_60_60_' . $mode . '_jpeg.webp'), 0, 2));

// a missing original and an SVG are returned as they are
Assert::same('/missing.jpeg', $filter->format('/missing.jpeg', 50, 50));
file_put_contents($base . '/logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
Assert::same('/logo.svg', $filter->format('/logo.svg', 50, 50));
Assert::false(is_file($base . '/thumbnails/logo_100_100_' . $mode . '_svg.webp'));

// Imagick decodes a large JPEG reduced, GD would need about 96 MB of memory_limit for it
if (extension_loaded('imagick')) {
	createJpeg($base . '/large.jpeg', 6000, 4000);
	ini_set('memory_limit', '64M');
	$thumbnail = $filter->format('/large.jpeg', 100, 100);
	ini_set('memory_limit', '-1');
	Assert::same([200, 133], array_slice(getimagesize($base . $thumbnail), 0, 2));
}

Nette\Utils\FileSystem::delete($base);
