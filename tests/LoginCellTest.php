<?php
/*
        Powered by Knish.IO: Connecting a Decentralized World

Please visit https://github.com/WishKnish/KnishIO-Client-PHP for information.

License: https://github.com/WishKnish/KnishIO-Client-PHP/blob/master/LICENSE
 */

namespace WishKnish\KnishIO\Client\Tests;

use WishKnish\KnishIO\Client\Exception\InvalidResponseException;
use WishKnish\KnishIO\Client\KnishIOClient;
use WishKnish\KnishIO\Client\Libraries\Crypto;

/**
 * A login uses the cell it is given, keeps the current one when none is given, and never leaves a
 * session of one cell in use for another.
 */
class LoginCellTest extends TestCase {

  private FakeValidator $validator;

  protected function setUp (): void {
    $this->validator = new FakeValidator();
  }

  protected function tearDown (): void {
    $this->validator->stop();
  }

  private static function secret (): string {
    return Crypto::generateSecret( 'login-cell-test', 2048 );
  }

  private function lastCells ( string $operation ): array {
    return array_column( $this->validator->requests( $operation ), 'cellSlug' );
  }

  public function testOmittedCellKeepsTheCurrentOneAndNullClearsIt (): void {
    $client = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
    $client->setCellSlug( 'A' );
    $client->requestAuthToken( self::secret() );
    $client->createMeta( 'Test', 'one', [ 'k' => 'v' ] );
    $client->requestAuthToken( self::secret(), 'B' );
    $client->createMeta( 'Test', 'two', [ 'k' => 'v' ] );
    $client->requestAuthToken( self::secret(), encrypt: false );
    $client->requestAuthToken( secret: self::secret(), cellSlug: null );
    $client->createMeta( 'Test', 'three', [ 'k' => 'v' ] );

    $this->assertSame( [ 'A', 'A', 'B', 'B', 'B', null, null ], $this->lastCells( 'ProposeMolecule' ) );
    $this->assertNull( $client->cellSlug() );
  }

  public function testGuestLoginKeepsOrClearsTheCellToo (): void {
    $client = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
    $client->setCellSlug( 'A' );
    $client->requestAuthToken( null );
    $client->requestAuthToken( null, 'B' );
    $client->requestAuthToken( null, encrypt: false );
    $client->requestAuthToken( null, null );
    $this->assertSame( [ 'A', 'B', 'B', null ], $this->lastCells( 'AccessToken' ) );
  }

  public function testAFailedLoginToAnotherCellDropsTheOldSession (): void {
    $client = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
    $client->requestAuthToken( self::secret(), 'A' );
    $this->assertNotNull( $client->getAuthToken() );
    $this->validator->setModes( [ 'U' => 'HTTP 403' ] );
    try {
      $client->requestAuthToken( self::secret(), 'B' );
      $this->fail( 'the login is refused' );
    }
    catch ( InvalidResponseException $e ) {
      $this->assertNull( $client->getAuthToken() );
    }
    // The refused login was signed at the head: only itself can be sent from there
    $this->validator->setModes( [] );
    $client->resubmit( $e->recoveryHandle() );
    $client->createMeta( 'Test', 'one', [ 'k' => 'v' ] );
    $write = $this->validator->requests( 'ProposeMolecule' )[ 3 ];
    $this->assertSame( [ 'M', 'B', '' ], [ $write[ 'isotope' ], $write[ 'cellSlug' ], $write[ 'token' ] ] );
  }

  public function testAFailedLoginToTheSameCellKeepsTheSession (): void {
    $client = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
    $client->requestAuthToken( self::secret(), 'A' );
    $token = $client->getAuthToken();
    $this->validator->setModes( [ 'U' => 'HTTP 403' ] );
    try {
      $client->requestAuthToken( self::secret() );
      $this->fail( 'the login is refused' );
    }
    catch ( InvalidResponseException ) {
      $this->assertSame( $token, $client->getAuthToken() );
    }
  }

  public function testALoginWithAnUnreadablePayloadIsATypedErrorAndTheNextWriteReadsTheHead (): void {
    foreach ( [ 'malformed payload', 'null payload' ] as $mode ) {
      $client = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
      $this->validator->setModes( [ 'U' => $mode ] );
      try {
        $client->requestAuthToken( self::secret() );
        $this->fail( 'there is no token in the payload' );
      }
      catch ( InvalidResponseException ) {
        $reads = count( $this->validator->requests( 'ContinuId' ) );
        $client->createMeta( 'Test', $mode, [ 'k' => 'v' ] );
        $this->assertCount( $reads + 1, $this->validator->requests( 'ContinuId' ) );
      }
    }
  }
}
