<?php
// Run in a standalone CLI process with GD; no MediaWiki installation or S3 access required.
namespace MediaWiki\User {
	if ( PHP_SAPI !== 'cli' ) {
		exit;
	}
	class User {
		public function getId() { return 7; }
	}
}

namespace MediaWiki\SpecialPage {
	class SpecialPage {
		public function __construct( $name ) {}
		public function getUser() { return new \MediaWiki\User\User(); }
	}
}

namespace MediaWiki {
	class MediaWikiServices {
		public static function getInstance() { return new self(); }
		public function getMainConfig() { return $this; }
		public function get( $key ) {
			return match ( $key ) {
				'AvatarS3URL' => 'https://images.example.test',
				'AvatarS3Path' => 'avatars',
				'AvatarS3Config' => [
					'region' => 'test', 'endpoint' => 'test', 'bucket' => 'test',
					'credentials' => [ 'key' => 'test', 'secret' => 'test' ],
				],
			};
		}
	}
}

namespace Aws\S3\Exception {
	class S3Exception extends \Exception {
		public function getStatusCode() { return $this->getCode(); }
	}
}

namespace MWAvatarNext {
	use Aws\S3\Exception\S3Exception;

	require __DIR__ . '/../includes/Avatars.php';
	require __DIR__ . '/../includes/OSSDispose.php';
	require __DIR__ . '/../Thumbnail.php';
	require __DIR__ . '/../SpecialUpload.php';

	function check( bool $ok, string $description ): void {
		if ( !$ok ) {
			throw new \RuntimeException( $description );
		}
	}

	$wgAvatarEnableS3 = true;
	$wgDefaultAvatarRes = 256;
	$wgAllowedAvatarRes = [ 64, 128, 256 ];
	$user = new \MediaWiki\User\User();
	$store = OSSdispose::$s3 = new class {
		public array $objects = [];
		public int $writes = 0;
		public int $missingStatus = 404;
		public bool $readOnly = false;
		public function getPaginator() { return []; }
		public function headObject( $args ) {
			if ( !isset( $this->objects[$args['Key']] ) ) {
				throw new S3Exception( 'Unavailable', $this->missingStatus );
			}
			return [ 'ETag' => 'v' . $this->writes ];
		}
		public function getObject( $args ) {
			$this->headObject( $args );
			return [ 'Body' => new class( $this->objects[$args['Key']] ) {
				public function __construct( private string $bytes ) {}
				public function getContents() { return $this->bytes; }
			} ];
		}
		public function putObject( $args ) {
			if ( $this->readOnly ) {
				throw new S3Exception( 'Read only', 403 );
			}
			$this->objects[$args['Key']] = $args['Body'];
			$this->writes++;
		}
	};

	check( Avatars::getAvatar( $user, 64 ) === null, 'Missing original should use the default avatar' );
	ob_start();
	imagepng( imagecreatetruecolor( 256, 256 ) );
	$png = ob_get_clean();
	$store->objects['avatars/7/original.png'] = $png;
	$base = 'https://images.example.test/avatars/7/';
	$original = $base . 'original.png?ver=v0';
	$store->missingStatus = 503;
	check( Avatars::getAvatar( $user, 64 ) === $original && !$store->writes, 'Do not write on storage errors' );
	$store->missingStatus = 404;
	$store->readOnly = true;
	check( Avatars::getAvatar( $user, 64 ) === $original, 'Failed write should return the original' );
	$store->readOnly = false;
	check( Avatars::getAvatar( $user, 64 ) === $base . '64.png?ver=v1', 'Regenerate from the original on 404' );
	check( getimagesizefromstring( $store->objects['avatars/7/64.png'] )[0] === 64, 'Generated width' );
	check( Avatars::getAvatar( $user, 64 ) === $base . '64.png?ver=v1', 'Reuse existing thumbnail' );

	$store->objects = [];
	$uri = 'data:image/png;base64,' . base64_encode( $png );
	$result = ( new SpecialUpload() )->fileUpload( Thumbnail::open( $uri ), $uri );
	check( $result[0] && $store->writes === 5, 'Upload original and each unique size once' );
	foreach ( [ 64, 128, 256 ] as $size ) {
		$info = getimagesizefromstring( $store->objects["avatars/7/$size.png"] );
		check( $info[0] === $size && $info[2] === IMAGETYPE_PNG, "Upload PNG at $size px" );
	}
	echo "S3 avatar checks passed\n";
}
