<?php
/*
        Powered by Knish.IO: Connecting a Decentralized World

Please visit https://github.com/WishKnish/KnishIO-Client-PHP for information.

License: https://github.com/WishKnish/KnishIO-Client-PHP/blob/master/LICENSE
 */

namespace WishKnish\KnishIO\Client\Tests;

use GuzzleHttp\Exception\GuzzleException;
use PHPUnit\Framework\Attributes\DataProvider;
use WishKnish\KnishIO\Client\Exception\BaseException;
use WishKnish\KnishIO\Client\Exception\WalletSignatureException;
use WishKnish\KnishIO\Client\HttpClient\HttpClient;
use WishKnish\KnishIO\Client\KnishIOClient;
use WishKnish\KnishIO\Client\Libraries\Crypto;
use WishKnish\KnishIO\Client\Wallet;

/**
 * Only a served head or an explicit "no head" may lead to a signature; a failed read never does.
 */
class HeadReadTest extends TestCase {

  private const HEAD = 'b1b2c3d4e5f60718a1b2c3d4e5f60718a1b2c3d4e5f60718a1b2c3d4e5f60718';

  private FakeValidator $validator;

  protected function setUp (): void {
    $this->validator = new FakeValidator( [ 'head' => [
      'position' => self::HEAD,
      'address' => ( new Wallet( self::secret(), 'USER', self::HEAD ) )->address,
      'bundleHash' => Crypto::generateBundleHash( self::secret() ),
    ] ] );
  }

  protected function tearDown (): void {
    $this->validator->stop();
  }

  private static function secret (): string {
    return Crypto::generateSecret( 'head-read-test', 2048 );
  }

  private function client ( int $timeout = 60 ): KnishIOClient {
    $client = new KnishIOClient( $this->validator->uri, new HttpClient( $this->validator->uri, [ 'timeout' => $timeout ] ), otsVersion: 1 );
    $client->setSecret( self::secret() );
    return $client;
  }

  /**
   * @return array<string, array{0: string}>
   */
  public static function failedReads (): array {
    $modes = [ 'null and errors', 'head and errors', 'data null and errors', 'errors only', 'HTTP 500 with a clean null', 'HTTP 403 with a clean null', 'redirect with a clean null',
      'field missing', 'empty data', 'JSON null', 'JSON number', 'malformed JSON', 'empty list', 'false', 'empty string', 'another bundle', 'another token', 'no position', 'short position', 'no address',
      'drop', 'hang' ];
    return array_combine( $modes, array_map( static fn( string $mode ) => [ $mode ], $modes ) );
  }

  #[DataProvider( 'failedReads' )]
  public function testAFailedHeadReadSignsNothing ( string $mode ): void {
    $this->validator->setModes( [ 'ContinuId' => $mode ] );
    $client = $this->client( $mode === 'hang' ? 1 : 60 );
    $calls = [
      'meta' => static fn() => $client->createMeta( 'Test', 'one', [ 'k' => 'v' ] ),
      'second meta' => static fn() => $client->createMeta( 'Test', 'two', [ 'k' => 'v' ] ),
      'token' => static fn() => $client->createToken( 'NEW', 5, [ 'fungibility' => 'fungible' ] ),
      'wallet' => static fn() => $client->createWallet( 'NEW' ),
      'login' => static fn() => $client->requestAuthToken( self::secret() ),
    ];
    foreach ( $mode === 'hang' ? array_slice( $calls, 0, 1 ) : $calls as $name => $call ) {
      try {
        $call();
        $this->fail( "$name went on after a failed head read" );
      }
      catch ( BaseException | GuzzleException ) {
        $this->addToAssertionCount( 1 );
      }
    }
    $this->assertSame( [], $this->validator->requests( 'ProposeMolecule' ) );
    $this->assertNotEmpty( $this->validator->requests( 'ContinuId' ) );
  }

  public function testAServedHeadSignsTheWrite (): void {
    $this->assertTrue( $this->client()->createMeta( 'Test', 'one', [ 'k' => 'v' ] )->success() );
    $this->assertSame( self::HEAD, $this->validator->requests( 'ProposeMolecule' )[ 0 ][ 'position' ] );
  }

  public function testAnExplicitNullStartsAtARandomPosition (): void {
    $positions = [];
    foreach ( [ 1, 2 ] as $ignored ) {
      $this->validator->stop();
      $this->validator = new FakeValidator();
      $this->assertTrue( $this->client()->createMeta( 'Test', 'one', [ 'k' => 'v' ] )->success() );
      $positions[] = $this->validator->requests( 'ProposeMolecule' )[ 0 ][ 'position' ];
    }
    $this->assertNotSame( $positions[ 0 ], $positions[ 1 ] );
  }

  public function testAHeadOfAnotherSecretSignsNoWrite (): void {
    $this->validator->setModes( [ 'ContinuId' => 'an address of another secret' ] );
    try {
      $this->client()->createMeta( 'Test', 'one', [ 'k' => 'v' ] );
      $this->fail( 'the head cannot be signed from' );
    }
    catch ( WalletSignatureException ) {
      $this->assertSame( [], $this->validator->requests( 'ProposeMolecule' ) );
    }
  }

  /** A write in another token reads its source wallet first: a failed read is not a missing wallet */
  #[DataProvider( 'failedBalanceReads' )]
  public function testAFailedBalanceReadDoesNotReplenishAnInventedWallet ( string $mode ): void {
    $this->validator->setModes( [ 'Balance' => $mode ] );
    try {
      $this->client()->replenishToken( 'TOK', 5 );
      $this->fail( 'the credited wallet is not known' );
    }
    catch ( BaseException ) {
      $this->assertSame( [], $this->validator->requests( 'ProposeMolecule' ) );
    }
  }

  public static function failedBalanceReads (): array {
    return [ [ 'null and errors' ], [ 'HTTP 500 with a clean null' ] ];
  }
}
