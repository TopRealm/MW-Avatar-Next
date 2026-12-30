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
		if ($dimension > $this->width) {
			$dimension = $this->width;
		}

		$thumb = imagecreatetruecolor($dimension, $dimension);
		imagesavealpha($thumb, true);
		$transparent = imagecolorallocatealpha($thumb, 0, 0, 0, 127);
		imagefill($thumb, 0, 0, $transparent);
		imagecopyresampled($thumb, $this->image, 0, 0, 0, 0, $dimension, $dimension, $this->width, $this->height);
		ob_start();
		imagejpeg($thumb);
		return ob_get_clean();
	}

	public static function generateThumbnailFromBinary($binaryData, $targetWidth) {
		$sourceImage = imagecreatefromstring($binaryData);
		if (!$sourceImage) {
			throw new \Exception("无法识别图像格式或数据无效");
		}
		$originalWidth = imagesx($sourceImage);
		$originalHeight = imagesy($sourceImage);
		$ratio = min($targetWidth / $originalWidth, $targetWidth / $originalHeight);
		$newWidth = (int)($originalWidth * $ratio);
		$newHeight = (int)($originalHeight * $ratio);
		$thumbnail = imagecreatetruecolor($newWidth, $newHeight);
		imagecopyresampled($thumbnail, $sourceImage, 0, 0, 0, 0, $newWidth, $newHeight, $originalWidth, $originalHeight);
		ob_start();
		imagepng($thumbnail);
		return ob_get_clean();
	}
}
