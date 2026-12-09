<?php
/*
 * Offline fail-closed checks for the encrypted (CipherHash) transport middleware.
 * With encryption enabled, a normal operation must never leave the client in
 * plaintext when the authorized wallet or the validator public key is missing.
 */

namespace WishKnish\KnishIO\Client\Tests;

use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use WishKnish\KnishIO\Client\AuthToken;
use WishKnish\KnishIO\Client\Exception\CodeException;
use WishKnish\KnishIO\Client\Exception\CryptoException;
use WishKnish\KnishIO\Client\KnishIOClient;
use WishKnish\KnishIO\Client\Libraries\Cipher;
use WishKnish\KnishIO\Client\Wallet;

class EncryptedTransportFailClosedTest extends TestCase {

  private const NORMAL_QUERY = 'query { Balance(token: "USER") { address } }';
  private const SCHEMA_QUERY = 'query { __schema { types { name } } }';

  // SHA-256 of 1,568 bytes of 0x01, and of 1,568 bytes of 0x02 (a wrong pin)
  private const PIN = '2580b8f4d43523776340a2895a99bcb943f42f6aa46ff7d35692ac7b2113aa8a';
  private const WRONG_PIN = '804da2290fddcb44d163679b0f6f64eeff2b1fc47d44778075fbd3b4c85f178e';

  /**
   * Builds a Guzzle client whose stack carries the real Cipher middleware over a mock handler.
   *
   * @return array{0: Client, 1: MockHandler}
   */
  private static function client ( ?Wallet $wallet, ?string $pubkey ): array {
    $mock = new MockHandler( [ new Response( 200, [], '{"data":{}}' ) ] );
    $stack = new HandlerStack( $mock );
    $cipher = new Cipher( $wallet, $pubkey );
    $handler = Closure::bind( fn () => $this->handler(), $cipher, Cipher::class )();
    $stack->push( $handler );
    return [ new Client( [ 'handler' => $stack ] ), $mock ];
  }

  private static function send ( Client $client, string $query ): \Psr\Http\Message\ResponseInterface {
    return $client->post( 'http://offline.invalid/graphql', [
      'encrypt' => true,
      'body' => json_encode( [ 'query' => $query, 'variables' => [] ], JSON_THROW_ON_ERROR ),
      'headers' => [ 'Content-Type' => 'application/json' ],
    ] );
  }

  private static function wallet (): Wallet {
    return new Wallet( str_repeat( 'a1b2c3d4e5f6', 8 ), 'AUTH' );
  }

  private function assertRefused ( ?Wallet $wallet, ?string $pubkey, string $message ): void {
    [ $client, $mock ] = self::client( $wallet, $pubkey );
    try {
      self::send( $client, self::NORMAL_QUERY );
      $this->fail( 'Encrypted transport sent a request without ' . $message );
    }
    catch ( CodeException $e ) {
      $this->assertSame( $message, $e->getMessage() );
    }
    // The single queued response is still unconsumed: nothing reached the wire.
    $this->assertSame( 1, $mock->count(), 'no request may be sent' );
  }

  public function testRefusesToSendNormalOperationWithoutWallet (): void {
    $this->assertRefused( null, null, 'Authorized wallet missing.' );
  }

  public function testRefusesWhenValidatorPubkeyIsMissing (): void {
    $this->assertRefused( self::wallet(), null, 'Server public key missing.' );
  }

  public function testRefusesWhenValidatorPubkeyIsEmpty (): void {
    $this->assertRefused( self::wallet(), '', 'Server public key missing.' );
  }

  public function testStillSendsBypassedOperationInPlaintext (): void {
    [ $client, $mock ] = self::client( null, null );
    self::send( $client, self::SCHEMA_QUERY );
    $this->assertSame( 0, $mock->count(), 'exactly one request must be sent' );
    $sent = (string) $mock->getLastRequest()->getBody();
    $this->assertStringContainsString( '__schema', $sent );
    $this->assertStringNotContainsString( 'CipherHash', $sent );
  }

  private static function validatorKey (): string {
    return base64_encode( str_repeat( "\x01", 1568 ) );
  }

  private static function pinnedClient ( ?string $fingerprint ): KnishIOClient {
    return new KnishIOClient( 'http://offline.invalid/graphql', validatorKeyFingerprint: $fingerprint );
  }

  private static function authToken ( string $pubkey ): AuthToken {
    $authToken = new AuthToken( 'token', '2099-01-01 00:00:00', $pubkey, true );
    $authToken->setWallet( self::wallet() );
    return $authToken;
  }

  private function assertNoKeyStored ( KnishIOClient $client ): void {
    $this->assertFalse( ( new \ReflectionProperty( KnishIOClient::class, 'authToken' ) )->isInitialized( $client ), 'no auth token may be stored' );
    try {
      $client->client()->getPubkey();
      $this->fail( 'A refused validator key was stored' );
    }
    catch ( CodeException $e ) {
      $this->assertSame( 'Server public key missing.', $e->getMessage() );
    }
  }

  private function assertPinRefused ( KnishIOClient $client, string $pubkey, string $message ): void {
    try {
      $client->setAuthToken( self::authToken( $pubkey ) );
      $this->fail( 'The pinned client accepted a validator key it must refuse' );
    }
    catch ( CryptoException $e ) {
      $this->assertSame( $message, $e->getMessage() );
    }
    $this->assertNoKeyStored( $client );
  }

  public function testMatchingValidatorKeyPinStoresTheKey (): void {
    $client = self::pinnedClient( strtoupper( self::PIN ) );
    $this->assertSame( self::PIN, $client->getValidatorKeyFingerprint() );
    $client->setAuthToken( self::authToken( self::validatorKey() ) );
    $this->assertSame( self::validatorKey(), $client->client()->getPubkey() );
    $this->assertSame( self::validatorKey(), $client->getAuthToken()->getPubkey() );
  }

  public function testMismatchedValidatorKeyPinIsRefused (): void {
    $this->assertPinRefused( self::pinnedClient( self::WRONG_PIN ), self::validatorKey(), 'Validator ML-KEM key does not match the pinned fingerprint' );
  }

  public function testInvalidBase64ValidatorKeyIsAMismatch (): void {
    $this->assertPinRefused( self::pinnedClient( self::PIN ), '!' . self::validatorKey(), 'Validator ML-KEM key does not match the pinned fingerprint' );
  }

  public function testNoPinStoresAnyValidatorKey (): void {
    $client = self::pinnedClient( null );
    $other = base64_encode( str_repeat( "\x02", 1568 ) );
    $client->setAuthToken( self::authToken( $other ) );
    $this->assertSame( $other, $client->client()->getPubkey() );
  }

  public function testPinWithAbsentValidatorKeyIsRefused (): void {
    $this->assertPinRefused( self::pinnedClient( self::PIN ), '', 'Validator sent no ML-KEM key; a fingerprint is pinned' );
  }

  public function testShortFingerprintIsRefusedAtConfiguration (): void {
    $this->expectException( CryptoException::class );
    $this->expectExceptionMessage( 'validatorKeyFingerprint must be 64 hex characters' );
    self::pinnedClient( substr( self::PIN, 0, 63 ) );
  }

}
