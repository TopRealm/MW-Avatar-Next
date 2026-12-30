<?php
namespace MWAvatarNext;

use MediaWiki\Html\Html;
use MediaWiki\Output\OutputPage;
use MediaWiki\SpecialPage\SpecialPage;
use MediaWiki\User\User;
use OOUI\ButtonWidget;

class Hooks {

	public static function onGetPreferences(User $user, &$preferences) {
		$link = new ButtonWidget([
			'label' => wfMessage('uploadavatar')->text(),
			'href' => SpecialPage::getTitleFor('UploadAvatar')->getLinkURL(),
		]);


		global $wgAvatarEnableS3;
		global $wgDefaultAvatar;
		if ($wgAvatarEnableS3) {
			$ImgWhItExists = OSSdispose::CheckFileExist($user->getId());
	        if ($ImgWhItExists['code'] !== 1) {
				$imgLink = $ImgWhItExists['code'] !== 2 ? Avatars::getLinkFor($user->getName()) : $wgDefaultAvatar;
			}
			else {
				$imgLink = $wgDefaultAvatar;
				printf("Error: %s", $ImgWhItExists['msg']);
			}
		}
		else {
			$imgLink = Avatars::getLinkFor($user->getName());
		}

		$preferences['editavatar'] = array(
			'type' => 'info',
			'raw' => true,
			'label-message' => 'prefs-editavatar',
			'default' => Html::element('img', [
				'src' => $imgLink,
				'width' => 32,
				'style' => 'vertical-align: middle; margin-right: 8px; border-radius: 5px;',
			]) . ' ' . $link,
			'section' => 'personal/info',
		);

		return true;
	}
	
	public static function onSidebarBeforeOutput($skin, &$sidebar) {
		$user = $skin->getRelevantUser();
		
		if ($user) {
			$sidebar['TOOLBOX'][] = [
				'text' => wfMessage('sidebar-viewavatar')->text(),
				'href' => SpecialPage::getTitleFor('ViewAvatar')->getLocalURL(array(
					'user' => $user->getName(),
				)),
			];
		}
	}

	public static function onSetup() {
		global $wgAvatarUploadPath, $wgAvatarUploadDirectory;

		if ($wgAvatarUploadPath === false) {
			global $wgUploadPath;
			$wgAvatarUploadPath = $wgUploadPath . '/avatars';
		}

		if ($wgAvatarUploadDirectory === false) {
			global $wgUploadDirectory;
			$wgAvatarUploadDirectory = $wgUploadDirectory . '/avatars';
		}
	}

		
	public static function onBeforePageDisplay( OutputPage $out ) {
		global $wgUserLinkAvatar, $wgShowAvatar, $wgUserPageTitleAvatar, $wgDefaultAvatar;
		$title = $out->getTitle();
		$showTitleAvatar = $wgUserPageTitleAvatar && $title?->inNamespaces( NS_USER, NS_USER_TALK );
		if ( $wgUserLinkAvatar || $wgShowAvatar || $showTitleAvatar ||
			$title?->isSpecial( 'UploadAvatar' ) || $title?->isSpecial( 'ViewAvatar' )
		) {
			$out->addJsConfigVars( 'wgMWAvatarNextUrl', Avatars::getEndpoint() );
		}
		if ( $wgUserLinkAvatar ) {
			$out->addModules( 'ext.mwAvatarNext.UserLinkAvatar' );
		}
		if ( $wgShowAvatar ) {
			$out->addJsConfigVars( 'wgDefaultAvatar', $wgDefaultAvatar );
			$out->addModules( 'ext.mwAvatarNext.ShowAvatar' );
		}
		if ( $showTitleAvatar ) {
			$out->addModules( 'ext.mwAvatarNext.UserPageTitleAvatar' );
		}
	}
}
