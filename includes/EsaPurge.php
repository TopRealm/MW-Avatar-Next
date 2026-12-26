<?php
namespace Avatar;

/**
 * 头像上传/删除后主动刷新 ESA 边缘缓存（PurgeCaches）。
 *
 * 与 URL 版本化机制（getOssImgUrl 的 ?ver=对象 LastModified）配合：
 *   - ver 机制让页面上的头像 URL 随上传立即变化，绕过边缘与浏览器的旧缓存；
 *   - 本类清理边缘上旧 URL（无 ver / 旧 ver）的残留缓存，并让直接访问
 *     无 ver URL 的用户也能立即看到新头像。
 *
 * 配置项（extension.json 已声明，在 YsArchives-Settings/AvatarEsaSettings.php 中赋值）：
 *   $wgAvatarEsaPurgeEnabled    bool   是否启用主动刷新（默认 false）
 *   $wgAvatarEsaAccessKeyId     string ESA AccessKey ID
 *   $wgAvatarEsaAccessKeySecret string ESA AccessKey Secret
 *   $wgAvatarEsaSiteId          int    ESA 站点 ID
 *
 * 设计约束：
 *   - 未启用或未配置凭据时静默跳过（isEnabled() === false）；
 *   - 失败绝不阻断上传（头像已写入 COS），仅记录日志；
 *   - 超时短（8s），避免拖慢上传响应。
 */
class EsaPurge {

    private const HOST = 'esa.cn-hangzhou.aliyuncs.com';
    private const VERSION = '2024-09-10';
    private const ALGORITHM = 'ACS3-HMAC-SHA256';
    private const ACTION = 'PurgeCaches';

    /** @var \Config|null */
    private static $config = null;

    /**
     * @return \Config
     */
    private static function config() {
        if ( self::$config === null ) {
            self::$config = \MediaWiki\MediaWikiServices::getInstance()->getMainConfig();
        }
        return self::$config;
    }

    /** 是否已启用且凭据完整 */
    public static function isEnabled(): bool {
        $config = self::config();

        // 配置项未声明（未部署 extension.json 的 config 改动）时视为未启用。
        // 必须用 has() 先判断：GlobalVarConfig::get() 对未定义的配置项会抛
        // ConfigException，直接 get() 会导致全站 500。
        foreach ( [
            'AvatarEsaPurgeEnabled',
            'AvatarEsaAccessKeyId',
            'AvatarEsaAccessKeySecret',
            'AvatarEsaSiteId',
        ] as $key ) {
            if ( !$config->has( $key ) ) {
                return false;
            }
        }

        if ( !$config->get( 'AvatarEsaPurgeEnabled' ) ) {
            return false;
        }
        return $config->get( 'AvatarEsaAccessKeyId' ) !== ''
            && $config->get( 'AvatarEsaAccessKeySecret' ) !== ''
            && (int)$config->get( 'AvatarEsaSiteId' ) > 0;
    }

    /**
     * 刷新某用户头像在 ESA 边缘的缓存（original + 默认分辨率缩略图）。
     *
     * @param int $userID
     * @return bool 是否成功提交刷新任务
     */
    public static function purgeAvatar( int $userID ): bool {
        if ( !self::isEnabled() ) {
            return false;
        }
        $config = self::config();
        $base = rtrim( (string)$config->get( 'AvatarS3URL' ), '/' );
        $path = trim( (string)$config->get( 'AvatarS3Path' ), '/' );
        $res  = (string)$config->get( 'DefaultAvatarRes' );

        $files = [
            "{$base}/{$path}/{$userID}/original.png",
            "{$base}/{$path}/{$userID}/{$res}.png",
        ];
        return self::purgeFiles( $files );
    }

    /**
     * 提交文件刷新任务（Type=file）。
     *
     * @param string[] $files 完整 URL（含协议）
     * @return bool
     */
    public static function purgeFiles( array $files ): bool {
        if ( !$files || !self::isEnabled() ) {
            return false;
        }
        $query = [
            'SiteId'  => (string)(int)self::config()->get( 'AvatarEsaSiteId' ),
            'Type'    => 'file',
            'Content' => json_encode(
                [ 'Files' => array_values( $files ) ],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            ),
        ];
        return self::call( $query );
    }
    /**
     * 以 ACS3-HMAC-SHA256 签名调用 ESA OpenAPI（参数全部走 query，body 为空）。
     *
     * @param array<string,string> $query
     * @return bool
     */
    private static function call( array $query ): bool {
        $config = self::config();
        $accessKeyId = (string)$config->get( 'AvatarEsaAccessKeyId' );
        $accessKeySecret = (string)$config->get( 'AvatarEsaAccessKeySecret' );

        $method = 'POST';
        $body = '';
        $hashedPayload = hash( 'sha256', $body );

        $headers = [
            'host'                 => self::HOST,
            'x-acs-action'         => self::ACTION,
            'x-acs-version'        => self::VERSION,
            'x-acs-date'           => gmdate( 'Y-m-d\TH:i:s\Z' ),
            'x-acs-signature-nonce' => bin2hex( random_bytes( 16 ) ),
            'x-acs-content-sha256' => $hashedPayload,
        ];
        ksort( $headers );

        ksort( $query );
        $parts = [];
        foreach ( $query as $k => $v ) {
            $parts[] = self::percentCode( urlencode( $k ) ) . '='
                . self::percentCode( urlencode( (string)$v ) );
        }
        $canonicalQuery = implode( '&', $parts );

        $canonicalHeaders = '';
        foreach ( $headers as $k => $v ) {
            $canonicalHeaders .= "{$k}:{$v}\n";
        }
        $signedHeaders = implode( ';', array_keys( $headers ) );

        $canonicalRequest = $method . "\n/\n" . $canonicalQuery . "\n"
            . $canonicalHeaders . "\n" . $signedHeaders . "\n" . $hashedPayload;

        $stringToSign = self::ALGORITHM . "\n" . hash( 'sha256', $canonicalRequest );
        $signature = hash_hmac( 'sha256', $stringToSign, $accessKeySecret );

        $headers['Authorization'] = self::ALGORITHM
            . ' Credential=' . $accessKeyId
            . ',SignedHeaders=' . $signedHeaders
            . ',Signature=' . $signature;

        $httpHeaders = [];
        foreach ( $headers as $k => $v ) {
            $httpHeaders[] = "{$k}: {$v}";
        }

        $url = 'https://' . self::HOST . '/?' . $canonicalQuery;

        $ch = curl_init( $url );
        curl_setopt_array( $ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER     => $httpHeaders,
        ] );
        $resp = curl_exec( $ch );
        $code = (int)curl_getinfo( $ch, CURLINFO_HTTP_CODE );
        $err  = curl_error( $ch );
        curl_close( $ch );

        if ( $code !== 200 ) {
            wfLogWarning( 'EsaPurge: 刷新失败 HTTP ' . $code . ' ' . $err
                . ' resp=' . substr( (string)$resp, 0, 300 ) );
            return false;
        }
        return true;
    }

    /**
     * 阿里云 ACS3 规范：对 urlencode 结果做二次替换。
     *
     * @param string $s
     * @return string
     */
    private static function percentCode( string $s ): string {
        return str_replace( [ '+', '*', '%7E' ], [ '%20', '%2A', '~' ], $s );
    }
}
