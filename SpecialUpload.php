<?php
namespace MWAvatarNext;

use MediaWiki\SpecialPage\SpecialPage;

class SpecialUpload extends SpecialPage {

	public function __construct() {

		parent::__construct('UploadAvatar');
	}

	public function execute($par) {
		$this->requireLogin('prefsnologintext2');

		$this->setHeaders();
		$this->outputHeader();
		$request = $this->getRequest();

		if ($this->getUser()->getBlock()) {
			throw new \UserBlockedError($this->getUser()->getBlock());
		}

		if (!$this->getAuthority()->isAllowed('avatarupload')) {
			throw new \PermissionsError('avatarupload');
		}

		global $wgMaxAvatarResolution;
		$this->getOutput()->addJsConfigVars('wgMaxAvatarResolution', $wgMaxAvatarResolution);
		$this->getOutput()->addModules('ext.mwAvatarNext.upload');

		if ($request->wasPosted()) {
			$this->processUpload();
		}
		else {
			$this->displayForm();
		}
	}

	private function processUpload() {
		$request = $this->getRequest();
		$out = $this->getOutput();
		$out -> disable();
		header( 'Content-Type: application/json' );
		$dataurl = $request->getVal('avatar');
		if (!$dataurl || parse_url($dataurl, PHP_URL_SCHEME) !== 'data') {
			http_response_code(500);
			echo json_encode( [ 'msg' => $this->msg('avatar-notuploaded')-> text() ] );
			exit;
		}

		$img = Thumbnail::open($dataurl);

		global $wgMaxAvatarResolution;

		switch ($img->type) {
		case IMAGETYPE_GIF:
		case IMAGETYPE_PNG:
		case IMAGETYPE_JPEG:
			break;
		default:
			http_response_code(500);
			echo json_encode( [ 'msg' => $this->msg('avatar-invalid')-> text() ] );
			exit;
		}

		// Must be square
		if ($img->width !== $img->height) {
			http_response_code(500);
			echo json_encode( [ 'msg' => $this->msg('avatar-notsquare')-> text() ] );
			exit;
		}

		// Check if image is too small
		if ($img->width < 32 || $img->height < 32) {
			http_response_code(500);
			echo json_encode( [ 'msg' => $this->msg('avatar-toosmall')-> text() ] );
			exit;
		}

		// Check if image is too big
		if ($img->width > $wgMaxAvatarResolution || $img->height > $wgMaxAvatarResolution) {
			http_response_code(500);
			echo json_encode( [ 'msg' => $this->msg('avatar-toolarge')-> text() ] );
			exit;
		}

		$results = $this->fileUpload($img, $dataurl);

		global $wgAvatarLogInRC;

		$logEntry = new \ManualLogEntry('avatar', 'upload');
		$logEntry->setPerformer($this->getUser());
		$logEntry->setTarget($this->getUser()->getUserPage());
		$logId = $logEntry->insert();
		$logEntry->publish($logId, $wgAvatarLogInRC ? 'rcandudp' : 'udp');

		header( 'Content-Type: application/json' );
		!$results[0] && http_response_code(500);
		echo json_encode( [ 'msg' => $results[0] ? $this->msg('upload-avatar-success')->text() : $results[1] ] );
	}

	public function fileUpload($img, $dataurl) {
		// 判断进oss存储逻辑
		global $wgMaxAvatarResolution;
		global $wgDefaultAvatarRes;
		global $wgAvatarEnableS3;
		if (!$wgAvatarEnableS3) {
			$user = $this->getUser();
			Avatars::deleteAvatar($user);

			// Avatar directories
			global $wgAvatarUploadDirectory;
			$uploadDir = $wgAvatarUploadDirectory . '/' . $this->getUser()->getId() . '/';
			@mkdir($uploadDir, 0755, true);

			// We do this to convert format to png
			$img->createThumbnail($wgMaxAvatarResolution, $uploadDir . 'original.png');

			// We only create thumbnail with default resolution here. Others are generated on demand
			$img->createThumbnail($wgDefaultAvatarRes, $uploadDir . $wgDefaultAvatarRes . '.png');

			$img->cleanup();

			return [true, 'avatar_success'];

		} else { 
			// OSS
			if (strpos($dataurl, 'data:image/') !== 0) {
				return [false, 'avatar_invalid'];
			}
			
			// 3. 去除 data:image/png;base64, 前缀
			OSSdispose::deleteOSS($this -> getUser()->getId());
			$base64Data = explode(',', $dataurl, 2)[1];
			$imgBinaryData = base64_decode($base64Data);
			$UpResultsA = OSSdispose::submitOSS($imgBinaryData, $this -> getUser()->getId());
			if ($UpResultsA['code']) {
				return [false, $UpResultsA['msg']];
			}
			foreach (Avatars::getThumbnailSizes() as $res) {
				$thumbnail = $img->getThumbnailImageBinaryData($res);
				$result = OSSdispose::submitOSS($thumbnail, $this->getUser()->getId(), $res);
				// Non-default sizes can be regenerated on first access.
				if ($result['code'] !== 0 && $res === $wgDefaultAvatarRes) {
					return [false, $result['msg']];
				}
			}

			// 上传成功后主动刷新 ESA 边缘缓存（失败仅记日志，不影响上传结果）。
			// 与 getOssImgUrl 的 ?ver=LastModified 版本化配合：新 URL 绕过旧缓存，
			// 此处清理边缘上无 ver / 旧 ver 的残留。
			// class_exists 保护：未部署 EsaPurge.php 时自动跳过，仅 URL 版本化仍生效。
			if ( class_exists( EsaPurge::class ) ) {
				EsaPurge::purgeAvatar( (int)$this->getUser()->getId() );
			}

			return [true, 'avatar_success'];
		}
	}

	public function displayForm() {
		$this->getOutput()->addHTML('<div id="msg"></div>');

		$this->getOutput()->addHTML('<div id="tips">' . $this->msg('uploadavatar-notice')->parseAsBlock() . '</div>');

		$this->getOutput()->addHTML('<div id="SpecialUploadApp"></div>');
	}

	public function isListed() {
		return false;
	}
}
