<?php

namespace WishKnish\KnishIO\Client\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use WishKnish\KnishIO\Client\Exception\CryptoException;
use WishKnish\KnishIO\Client\Libraries\Kcore;
use WishKnish\KnishIO\Client\Libraries\MlDsa87;
use WishKnish\KnishIO\Client\Libraries\NobleMLKEMBridge;
use WishKnish\KnishIO\Client\Wallet;

/**
 * ML-DSA-87 (docs/ML_DSA_SPECIFICATION.md) against the shared vectors vendored from the monorepo
 * master into tests/fixtures/mldsa-vectors.json (scripts/sync-cross-sdk-fixtures.sh); a missing or
 * unparsable file fails the test.
 *
 * Deterministic signatures (including the context cases) must equal the vectors byte for byte
 * through MlDsa87::signDeterministic; the fixed-randomness cases go through libkcore when it
 * exports ML-DSA and through the Noble helper otherwise.
 */
class MlDsaVectorsTest extends TestCase {

  private const NAMES = [
    'keygen' => [ 'seed_counting', 'seed_zero', 'seed_ff' ],
    'sign_deterministic' => [ 'empty_message', 'ascii_probe', 'kilobyte' ],
    'sign_rnd' => [ 'ascii_probe_rnd07', 'kilobyte_rnd_counting' ],
    'verify' => [
      'valid', 'message_changed', 'signature_first_byte', 'signature_middle_byte', 'signature_last_byte',
      'signature_truncated', 'signature_extended', 'signature_empty', 'wrong_public_key', 'public_key_truncated',
    ],
    'wallet_identity' => [
      'hex_secret_user_v1', 'hex_secret_user_v2', 'nonhex_secret_test_v1', 'nonhex_secret_test_v2',
      'hex_secret_empty_token_v1', 'hex_secret_empty_token_v2',
    ],
    'sign_context' => [ 'context_ascii', 'context_255', 'context_one_byte_empty_message' ],
    'verify_context' => [ 'valid', 'context_missing', 'context_changed', 'context_too_long', 'empty_context_signature_with_context' ],
    'acvp_keygen' => [
      'tc51', 'tc52', 'tc53', 'tc54', 'tc55', 'tc56', 'tc57', 'tc58', 'tc59', 'tc60', 'tc61', 'tc62', 'tc63',
      'tc64', 'tc65', 'tc66', 'tc67', 'tc68', 'tc69', 'tc70', 'tc71', 'tc72', 'tc73', 'tc74', 'tc75',
    ],
    'acvp_sigver' => [
      'tc61', 'tc62', 'tc63', 'tc64', 'tc65', 'tc66', 'tc67', 'tc68', 'tc69', 'tc70', 'tc71', 'tc72', 'tc73',
      'tc74', 'tc75',
    ],
  ];

  private static ?array $vectors = null;

  protected function setUp (): void {
    Kcore::reset();
  }

  private static function section ( string $name ): array {
    self::$vectors ??= json_decode( file_get_contents( __DIR__ . '/fixtures/mldsa-vectors.json' ), true, 512, JSON_THROW_ON_ERROR )[ 'vectors' ];
    return self::$vectors[ $name ][ 'tests' ];
  }

  private function assertNames ( string $section ): array {
    $tests = self::section( $section );
    $this->assertSame( self::NAMES[ $section ], array_column( $tests, 'name' ), "$section case names" );
    return $tests;
  }

  /**
   * The signature of $message under the key of $seed with the given randomness and context, from
   * the backend that MlDsa87 would use.
   */
  private static function signWithRnd ( string $seed, string $message, string $rnd, string $context = '' ): string {
    if ( Kcore::hasMlDsa() ) {
      $pair = Kcore::mldsa87Keypair( $seed );
      return Kcore::mldsa87Sign( $pair[ 'secretKey' ], $message, $rnd, $context );
    }
    return base64_decode( NobleMLKEMBridge::mldsaSign( bin2hex( $seed ), base64_encode( $message ), bin2hex( $rnd ), base64_encode( $context ) ) );
  }

  public function testCaseNames (): void {
    foreach ( array_keys( self::NAMES ) as $section ) {
      $this->assertNames( $section );
    }
    $this->assertSame( array_keys( self::NAMES ), array_keys( self::$vectors ), 'sections' );
  }

  public function testKeygen (): void {
    foreach ( [ 'keygen', 'acvp_keygen' ] as $section ) {
      foreach ( $this->assertNames( $section ) as $v ) {
        $seed = hex2bin( $v[ 'seed' ] );
        $this->assertSame( $v[ 'expectedPublicKey' ], bin2hex( MlDsa87::publicKeyFromSeed( $seed ) ), "$section {$v[ 'name' ]}" );
        if ( isset( $v[ 'expectedSecretKey' ] ) && Kcore::hasMlDsa() ) {
          $this->assertSame( $v[ 'expectedSecretKey' ], bin2hex( Kcore::mldsa87Keypair( $seed )[ 'secretKey' ] ), $v[ 'name' ] . ' sk' );
        }
      }
    }
  }

  public function testDeterministicSignatures (): void {
    foreach ( [ 'sign_deterministic', 'sign_context' ] as $section ) {
      foreach ( $this->assertNames( $section ) as $v ) {
        $seed = hex2bin( $v[ 'seed' ] );
        $message = (string) hex2bin( $v[ 'message' ] );
        $context = (string) hex2bin( $v[ 'context' ] ?? '' );
        $this->assertSame( $v[ 'expectedSignature' ], bin2hex( MlDsa87::signDeterministic( $seed, $message, $context ) ), "$section {$v[ 'name' ]}" );
      }
    }
  }

  public function testFixedRndSignatures (): void {
    foreach ( $this->assertNames( 'sign_rnd' ) as $v ) {
      $seed = hex2bin( $v[ 'seed' ] );
      $message = (string) hex2bin( $v[ 'message' ] );
      $this->assertSame( $v[ 'expectedSignature' ], bin2hex( self::signWithRnd( $seed, $message, hex2bin( $v[ 'rnd' ] ) ) ), $v[ 'name' ] );
    }
  }

  public function testHedgedSignatures (): void {
    $seed = hex2bin( self::section( 'keygen' )[ 0 ][ 'seed' ] );
    $publicKey = MlDsa87::publicKeyFromSeed( $seed );
    $message = 'KnishIO ML-DSA hedged';
    foreach ( [ '', 'KnishIO-ctx' ] as $context ) {
      $signature = MlDsa87::sign( $seed, $message, $context );
      $this->assertTrue( MlDsa87::verify( $publicKey, $message, $signature, $context ), "verifies under '$context'" );
      $this->assertFalse( MlDsa87::verify( $publicKey, $message, $signature, $context . 'x' ), "rejected under another context than '$context'" );
      $this->assertNotSame( MlDsa87::signDeterministic( $seed, $message, $context ), $signature, "hedged differs from deterministic under '$context'" );
    }
  }

  public function testContextLimit (): void {
    $seed = hex2bin( self::section( 'keygen' )[ 0 ][ 'seed' ] );
    $tooLong = str_repeat( "\0", MlDsa87::CONTEXT_MAX_BYTES + 1 );
    $publicKey = MlDsa87::publicKeyFromSeed( $seed );
    $signature = MlDsa87::signDeterministic( $seed, 'm' );
    $this->assertFalse( MlDsa87::verify( $publicKey, 'm', $signature, $tooLong ) );
    foreach ( [ 'sign', 'signDeterministic' ] as $method ) {
      try {
        MlDsa87::$method( $seed, 'm', $tooLong );
        $this->fail( "$method accepted a 256-byte context" );
      }
      catch ( CryptoException ) {
        $this->addToAssertionCount( 1 );
      }
    }
  }

  public function testVerify (): void {
    foreach ( [ 'verify', 'verify_context', 'acvp_sigver' ] as $section ) {
      foreach ( $this->assertNames( $section ) as $v ) {
        $valid = MlDsa87::verify( (string) hex2bin( $v[ 'publicKey' ] ), (string) hex2bin( $v[ 'message' ] ), (string) hex2bin( $v[ 'signature' ] ), (string) hex2bin( $v[ 'context' ] ?? '' ) );
        $this->assertSame( $v[ 'expectedValid' ], $valid, "$section {$v[ 'name' ]}" );
      }
    }
  }

  public function testWalletIdentity (): void {
    $derive = new ReflectionMethod( Wallet::class, 'deriveMlDsaSeed' );
    foreach ( $this->assertNames( 'wallet_identity' ) as $v ) {
      $wallet = new Wallet( $v[ 'secret' ], $v[ 'token' ], $v[ 'position' ], otsVersion: $v[ 'otsVersion' ] );
      $this->assertSame( $v[ 'expectedSeed' ], bin2hex( $derive->invoke( $wallet ) ), $v[ 'name' ] . ' seed' );
      $publicKey = $wallet->getMlDsaPublicKey();
      $this->assertSame( $v[ 'expectedPublicKey' ], $publicKey, $v[ 'name' ] );
      $message = 'KnishIO wallet ' . $v[ 'name' ];
      $first = $wallet->signMlDsa( $message );
      $this->assertTrue( MlDsa87::verify( base64_decode( $publicKey ), $message, $first ), $v[ 'name' ] . ' signature verifies' );
      $this->assertNotSame( $first, $wallet->signMlDsa( $message ), $v[ 'name' ] . ' hedged signatures differ' );
    }
  }

  public function testWalletWithoutKey (): void {
    $wallet = new Wallet();
    $this->assertNull( $wallet->getMlDsaPublicKey() );
    $this->expectException( CryptoException::class );
    $wallet->signMlDsa( 'message' );
  }

  public function testBadSeedLengthThrows (): void {
    $this->expectException( CryptoException::class );
    MlDsa87::publicKeyFromSeed( str_repeat( "\1", 31 ) );
  }
}
