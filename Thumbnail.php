<?php
namespace MWAvatarNext;

class Thumbnail {

	private $image;
	public $width;
	public $height;
	public $type;

	private function __construct($url) {
		$imageInfo = getimagesize($url);
		list($this->width, $this->height, $this->type) = $imageInfo;

		switch ($this->type) {
		case IMAGETYPE_GIF:
			$this->image = imagecreatefromgif($url);
			break;
		case IMAGETYPE_PNG:
			$this->image = imagecreatefrompng($url);
			break;
		case IMAGETYPE_JPEG:
			$this->image = imagecreatefromjpeg($url);
			break;
		}
	}

	public static function open($url) {
		return new self($url);
	}

	public function cleanup() {
		$this->image = null;
	}

	public function createThumbnail($dimension, $file) {
		if ($dimension > $this->width) {
			$dimension = $this->width;
		}

		$thumb = imagecreatetruecolor($dimension, $dimension);
		imagesavealpha($thumb, true);
		$transparent = imagecolorallocatealpha($thumb, 0, 0, 0, 127);
		imagefill($thumb, 0, 0, $transparent);
		imagecopyresampled($thumb, $this->image, 0, 0, 0, 0, $dimension, $dimension, $this->width, $this->height);

		if (!imagepng($thumb, $file)) {
			throw new \Exception('Failed to save image ' . $file);
		}
	}

	public function getThumbnailImageBinaryData($dimension) {
		return self::encodeThumbnail($this->image, $dimension);
	}

	public static function generateThumbnailFromBinary($binaryData, $targetWidth) {
		$source = @imagecreatefromstring($binaryData);
		return $source ? self::encodeThumbnail($source, $targetWidth) : null;
	}

	private static function encodeThumbnail(\GdImage $source, int $size): ?string {
		$width = imagesx($source);
		$height = imagesy($source);
		$scale = min(1, $size / max($width, $height));
		$w = max(1, (int)round($width * $scale));
		$h = max(1, (int)round($height * $scale));
		$thumb = imagecreatetruecolor($w, $h);
		imagealphablending($thumb, false);
		imagesavealpha($thumb, true);
		imagecopyresampled($thumb, $source, 0, 0, 0, 0, $w, $h, $width, $height);
		ob_start();
		try {
			return imagepng($thumb) ? ob_get_contents() : null;
		} finally {
			ob_end_clean();
		}
	}
}
