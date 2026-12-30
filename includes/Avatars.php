<?php
namespace MWAvatarNext;

use MediaWiki\MediaWikiServices;
use MediaWiki\User\User;

class Avatars {

	public static function getEndpoint(): string {
		global $wgScriptPath;
		return $wgScriptPath . '/extensions/MW-Avatar-Next/avatar.php';
	}

	public static function getLinkFor($username, $res = false) {
		global $wgAvatarEnableS3, $wgDefaultAvatar;
		if ($wgAvatarEnableS3) {
			$user = MediaWikiServices::getInstance()->getUserFactory()->newFromName($username);
			if (!$user) {
				return $wgDefaultAvatar;
			}
			$name = $res ?: 'original';
			$hFile = OSSdispose::CheckFileExist($user->getId(), $name);
			$ver = ($hFile['code'] === 0) ? ($hFile['ver'] ?? null) : null;
			return OSSdispose::getOssImgUrl($user->getId(), $name, $ver);
		}
		$path = self::getEndpoint() . '?user=' . rawurlencode($username);
		return $res !== false ? $path . '&res=' . rawurlencode($res) : $path;
	}

	public static function normalizeResolution($res) {
		if ($res === 'original') {
			return 'original';
		}
		$res = intval($res);

		global $wgAllowedAvatarRes;
		foreach ($wgAllowedAvatarRes as $r) {
			if ($res <= $r) {
				return $r;
			}
		}

		return 'original';
	}

	public static function getAvatar(User $user, $res) {
		global $wgDefaultAvatarRes;
		global $wgAvatarEnableS3;
		$path = null;

		// If user exists
		if ($user && $user->getId()) {
			global $wgAvatarUploadDirectory;
			$avatarPath = "/{$user->getId()}/$res.png";

			if (!$wgAvatarEnableS3) {
				// Check if requested avatar thumbnail exists
				if (file_exists($wgAvatarUploadDirectory . $avatarPath)) {
					$path = $avatarPath;
				} else if ($res !== 'original') {
					// Dynamically generate upon request
					$originalAvatarPath = "/{$user->getId()}/original.png";
					if (file_exists($wgAvatarUploadDirectory . $originalAvatarPath)) {
						$image = Thumbnail::open($wgAvatarUploadDirectory . $originalAvatarPath);
						$image->createThumbnail($res, $wgAvatarUploadDirectory . $avatarPath);
						$image->cleanup();
						$path = $avatarPath;
					}
				}
			} else {
				// OSS
				$hFile = OSSdispose::CheckFileExist($user->getId(), $res);
				if (!$hFile['code']) {
					$path = OSSdispose::getOssImgUrl($user->getId(), $res, $hFile['ver'] ?? null);
				} else if ($hFile['code'] === 1 && $res !== 'original') {
					$BinData = OSSdispose::getImgBinData($user->getId(), $res);
					if (!$BinData['code']) {
					    return false;
					}
					$thumbnail = Thumbnail::generateThumbnailFromBinary($BinData['data'], $res);
					OSSdispose::submitOSS($thumbnail, $user->getId(), $res);
					// 缩略图刚写入，重新取版本号
					$hNew = OSSdispose::CheckFileExist($user->getId(), $res);
					$path = OSSdispose::getOssImgUrl($user->getId(), $res, $hNew['ver'] ?? null);
				}
			}
		}
		return $path;
	}

	public static function hasAvatar(User $user) {
		global $wgDefaultAvatar;
		global $wgAvatarEnableS3;

		if (!$wgAvatarEnableS3) {
			return self::getAvatar($user, 'original') !== null;
		}

		return OSSdispose::CheckFileExist($user->getId(), 'original')['code'] === 0;
		
	}

	public static function deleteAvatar(User $user) {
		global $wgAvatarUploadDirectory;
		global $wgAvatarEnableS3;

		if ($wgAvatarEnableS3) {
			$delResults = OSSdispose::deleteOSS($user->getId(), true);
			if (!$delResults['code']) {
				// 删除成功后刷新 ESA 边缘缓存（失败仅记日志）
				// class_exists 保护：未部署 EsaPurge.php 时自动跳过。
				if ( class_exists( EsaPurge::class ) ) {
					EsaPurge::purgeAvatar( (int)$user->getId() );
				}
				return [true, ''];
			}
			return [false, $delResults['msg']];
		}
		$dirPath = $wgAvatarUploadDirectory . "/{$user->getId()}/";
		if (!is_dir($dirPath)) {
			return [false, 'no_avatar_dir'];
		}
		$files = glob($dirPath . '*', GLOB_MARK);
		foreach ($files as $file) {
			unlink($file);
		}
		rmdir($dirPath);
		return [true, ''];
	}

}
