<?php
namespace Avatar;

use MediaWiki\Parser\Parser;
use MediaWiki\Html\Html;
use MediaWiki\User\User;

class AvatarHooks {

    public static function onParserFirstCallInit( Parser $parser ) {
        $parser->setFunctionHook( 'Avatar', 'Avatar\AvatarHooks::renderAvatar' );
    }

    public static function renderAvatar( Parser $parser, ...$value) {
		global $wgAvatarEnableS3;

        $user = User::newFromName($value[0]);
        if ( $wgAvatarEnableS3 ) {
            $hFile = OSSdispose::CheckFileExist( $user->getId(), 'original' );
            $ver = ( $hFile['code'] === 0 ) ? ( $hFile['ver'] ?? null ) : null;
            $src = OSSdispose::getOssImgUrl( $user->getId(), 'original', $ver );
        } else {
            $src = '/images/avatars' . Avatars::getAvatar( $user, 256 );
        }
        $html = Html::element( 'img', [
            'src' => $src,
            'alt' => 'Avatar',
            'width' => isset($value[1]) ? $value[1] : '',
            'height' => isset($value[2]) ? $value[2] : '',
        ]);

        return [ $html, 'noparse' => true, 'isHTML' => true ];
    }
}