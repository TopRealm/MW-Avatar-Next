<?php
namespace MWAvatarNext;

use MediaWiki\Html\Html;
use MediaWiki\MediaWikiServices;
use MediaWiki\Parser\Parser;

class AvatarHooks {

    public static function onParserFirstCallInit( Parser $parser ) {
        $parser->setFunctionHook( 'Avatar', [ self::class, 'renderAvatar' ] );
    }

    public static function renderAvatar( Parser $parser, ...$value) {
        global $wgAvatarEnableS3, $wgAvatarUploadPath, $wgDefaultAvatar;

        $user = MediaWikiServices::getInstance()->getUserFactory()->newFromName( $value[0] ?? '' );
        if ( !$user ) {
            return '';
        }
        if ( $wgAvatarEnableS3 ) {
            $hFile = OSSdispose::CheckFileExist( $user->getId(), 'original' );
            $ver = ( $hFile['code'] === 0 ) ? ( $hFile['ver'] ?? null ) : null;
            $src = OSSdispose::getOssImgUrl( $user->getId(), 'original', $ver );
        } else {
            $path = Avatars::getAvatar( $user, 256 );
            $src = $path !== null ? $wgAvatarUploadPath . $path : $wgDefaultAvatar;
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