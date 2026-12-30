<?php
/*
        Powered by Knish.IO: Connecting a Decentralized World

Please visit https://github.com/WishKnish/KnishIO-Client-PHP for information.

License: https://github.com/WishKnish/KnishIO-Client-PHP/blob/master/LICENSE
 */

namespace WishKnish\KnishIO\Client\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use WishKnish\KnishIO\Client\Atom;
use WishKnish\KnishIO\Client\Exception\InvalidResponseException;
use WishKnish\KnishIO\Client\Exception\TransferAmountException;
use WishKnish\KnishIO\Client\Exception\TransferBalanceException;
use WishKnish\KnishIO\Client\Exception\TransferMalformedException;
use WishKnish\KnishIO\Client\Exception\TransferRemainderException;
use WishKnish\KnishIO\Client\Exception\TransferUnbalancedException;
use WishKnish\KnishIO\Client\KnishIOClient;
use WishKnish\KnishIO\Client\Libraries\Amount;
use WishKnish\KnishIO\Client\Libraries\CheckMolecule;
use WishKnish\KnishIO\Client\Libraries\Crypto;
use WishKnish\KnishIO\Client\Molecule;
use WishKnish\KnishIO\Client\Wallet;

/**
 * Token amounts are exact over the whole signed 64-bit range: what the ledger reports as a balance is
 * what the molecule debits, and a float that cannot hold a number is never used for one.
 */
class ExactAmountTest extends TestCase {

  private const POSITION = 'c1b2c3d4e5f60718a1b2c3d4e5f60718a1b2c3d4e5f60718a1b2c3d4e5f60718';

  private RecordingHttpClient $http;

  private static function secret (): string {
    return Crypto::generateSecret( 'exact-amount-test' . self::$identity, 2048 );
  }

  private static function recipient ( string $name = 'recipient' ): string {
    return Crypto::generateBundleHash( $name );
  }

  /** A client whose token wallet holds $balance (a JSON value) */
  private function client ( string $balance ): KnishIOClient {
    $this->newIdentity();
    $row = json_encode( [
      'type' => 'regular', 'address' => ( new Wallet( self::secret(), 'TOK', self::POSITION ) )->address, 'bundleHash' => Crypto::generateBundleHash( self::secret() ),
      'tokenSlug' => 'TOK', 'batchId' => null, 'position' => self::POSITION, 'characters' => 'BASE64', 'pubkey' => null, 'createdAt' => '1700000000000',
    ], JSON_THROW_ON_ERROR );
    $this->http = new RecordingHttpClient( 'http://offline.invalid/graphql', [
      '{"data":{"Balance":' . substr( $row, 0, -1 ) . ',"amount":' . $balance . '}}}',
      '{"data":{"ProposeMolecule":{"molecularHash":"' . str_repeat( 'a', 64 ) . '","status":"accepted","reason":null,"payload":null}}}',
    ] );
    $client = new KnishIOClient( 'http://offline.invalid/graphql', $this->http, otsVersion: 1 );
    $client->setSecret( self::secret() );
    return $client;
  }

  /**
   * @return array<int, mixed> atom values as sent
   */
  private function sentValues (): array {
    $this->assertCount( 2, $this->http->requests, 'one read and one molecule' );
    $atoms = json_decode( (string) $this->http->requests[ 1 ]->getBody(), true, 512, JSON_THROW_ON_ERROR )[ 'variables' ][ 'molecule' ][ 'atoms' ];
    return array_column( $atoms, 'value' );
  }

  /**
   * @return array<string, array{0: string, 1: int|string, 2: string[]}>
   */
  public static function transfers (): array {
    return [
      '1000' => [ '1000', 1, [ '-1000', '1', '999' ] ],
      '2^53 - 1' => [ '9007199254740991', 1, [ '-9007199254740991', '1', '9007199254740990' ] ],
      '2^53 + 1' => [ '9007199254740993', 1, [ '-9007199254740993', '1', '9007199254740992' ] ],
      '2^53 + 3' => [ '9007199254740995', 1, [ '-9007199254740995', '1', '9007199254740994' ] ],
      '2^53 + 1, all' => [ '9007199254740993', 9007199254740993, [ '-9007199254740993', '9007199254740993', '0' ] ],
      '2^53 + 1, all, as a string' => [ '9007199254740993', '9007199254740993', [ '-9007199254740993', '9007199254740993', '0' ] ],
      'i64 maximum' => [ '9223372036854775807', 1, [ '-9223372036854775807', '1', '9223372036854775806' ] ],
      'i64 maximum, all' => [ '9223372036854775807', PHP_INT_MAX, [ '-9223372036854775807', '9223372036854775807', '0' ] ],
    ];
  }

  #[DataProvider( 'transfers' )]
  public function testTransferValuesAreExactOnTheWire ( string $balance, int|string $amount, array $expected ): void {
    $this->client( '"' . $balance . '"' )->transferToken( self::recipient(), 'TOK', $amount );
    $this->assertSame( $expected, $this->sentValues() );

    // The other operations that debit the wallet move the same values
    $this->client( '"' . $balance . '"' )->burnToken( 'TOK', $amount );
    $this->assertSame( $expected, $this->sentValues(), 'burn' );
    $this->client( '"' . $balance . '"' )->depositBufferToken( 'TOK', $amount, [] );
    $this->assertSame( $expected, $this->sentValues(), 'deposit' );
    $this->client( '"' . $balance . '"' )->withdrawBufferToken( 'TOK', $amount );
    $this->assertSame( $expected, $this->sentValues(), 'withdraw' );
  }

  public function testSeveralRecipientsAreExact (): void {
    $this->client( '"9007199254740995"' )->transferTokens( 'TOK', [
      [ 'bundleHash' => self::recipient( 'a' ), 'amount' => '9007199254740993' ],
      [ 'bundleHash' => self::recipient( 'b' ), 'amount' => 1 ],
    ] );
    $this->assertSame( [ '-9007199254740995', '9007199254740993', '1', '1' ], $this->sentValues() );
  }

  public function testMintedAndRequestedAmountsAreExact (): void {
    $source = new Wallet( self::secret(), 'USER', self::POSITION );
    $token = new Wallet( self::secret(), 'TOK' );
    foreach ( [ 9007199254740993, '9007199254740993', '9007199254740993.0' ] as $amount ) {
      $created = ( new Molecule( self::secret(), $source ) )->initTokenCreation( $token, $amount, [] );
      $replenished = ( new Molecule( self::secret(), $source ) )->replenishToken( $token, $amount );
      $requested = ( new Molecule( self::secret(), $source ) )->initTokenRequest( 'TOK', $amount, self::recipient() );
      foreach ( [ $created, $replenished, $requested ] as $molecule ) {
        $this->assertSame( '9007199254740993', $molecule->atoms[ 0 ]->value );
      }
    }
  }

  /**
   * @return array<string, array{0: int|float|string}>
   */
  public static function invalidAmounts (): array {
    return [
      'a fraction' => [ 1.5 ], 'a fraction as a string' => [ '1.5' ], 'a float above 2^53 - 1' => [ 9007199254740992.0 ], 'infinity' => [ INF ], 'not a number' => [ NAN ],
      'above the i64 maximum' => [ '9223372036854775808' ], 'below the i64 minimum' => [ '-9223372036854775809' ], 'negative' => [ -1 ], 'an exponent' => [ '1e3' ],
      'empty' => [ '' ], 'words' => [ 'ten' ], 'spaces' => [ ' 1' ], 'a trailing newline' => [ "1\n" ],
    ];
  }

  #[DataProvider( 'invalidAmounts' )]
  public function testInvalidAmountsAreRefusedBeforeAnyRequest ( int|float|string $amount ): void {
    $client = $this->client( '"1000"' );
    foreach ( [
      static fn() => $client->transferToken( self::recipient(), 'TOK', $amount ),
      static fn() => $client->transferTokens( 'TOK', [ [ 'bundleHash' => self::recipient(), 'amount' => $amount ] ] ),
      static fn() => $client->burnToken( 'TOK', $amount ),
      static fn() => $client->depositBufferToken( 'TOK', $amount, [] ),
      static fn() => $client->withdrawBufferToken( 'TOK', $amount ),
    ] as $call ) {
      try {
        $call();
        $this->fail( 'the amount must be refused' );
      }
      catch ( TransferAmountException ) {
        $this->assertSame( [], $this->http->requests );
      }
    }
  }

  public function testATotalBeyondTheRangeIsRefused (): void {
    $client = $this->client( '"9223372036854775807"' );
    $this->expectException( TransferAmountException::class );
    $client->transferTokens( 'TOK', [ [ 'bundleHash' => self::recipient(), 'amount' => PHP_INT_MAX ], [ 'bundleHash' => self::recipient(), 'amount' => 1 ] ] );
  }

  /**
   * @return array<string, array{0: string}>
   */
  public static function unusableBalances (): array {
    return [ 'fraction' => [ '"10.5"' ], 'above i64' => [ '"9223372036854775808"' ], 'large float' => [ '9.007199254740993e15' ], 'null' => [ 'null' ], 'text' => [ '"x"' ] ];
  }

  #[DataProvider( 'unusableBalances' )]
  public function testAnUnusableBalanceIsATypedErrorAndNothingIsSent ( string $balance ): void {
    $client = $this->client( $balance );
    try {
      $client->transferToken( self::recipient(), 'TOK', 1 );
      $this->fail( 'the balance cannot be debited' );
    }
    catch ( InvalidResponseException ) {
      $this->assertCount( 1, $this->http->requests );
    }
  }

  public function testExactReadsWholeNumbersOnly (): void {
    foreach ( [ [ '0', 0 ], [ '-0', 0 ], [ '007', 7 ], [ '10.000', 10 ], [ '-9223372036854775808', PHP_INT_MIN ], [ 9007199254740991.0, 9007199254740991 ], [ PHP_INT_MIN, PHP_INT_MIN ] ] as [ $value, $expected ] ) {
      $this->assertSame( $expected, Amount::exact( $value ) );
    }
  }

  /** @param array<int, array{0: string, 1: string}> $values isotope and value of each atom */
  private static function check ( array $values, ?int $balance = null ): void {
    $source = new Wallet( self::secret(), 'TOK', self::POSITION );
    $molecule = new Molecule( self::secret(), $source );
    foreach ( $values as $index => [ $isotope, $value ] ) {
      $wallet = $index === 0 ? $source : Wallet::create( self::recipient( "check-$index" ), 'TOK' );
      $molecule->addAtom( Atom::create( $isotope, $wallet, $value, 'walletBundle', $wallet->bundle ) );
    }
    $molecule->molecularHash = '';
    $check = new CheckMolecule( $molecule );
    if ( $balance !== null ) {
      $source->balance = $balance;
    }
    $check->isotopeF();
    $check->isotopeVB( $balance === null ? null : $source );
  }

  public function testConservationIsExact (): void {
    self::check( [ [ 'V', '-9007199254740993' ], [ 'V', '9007199254740993' ] ] );
    self::check( [ [ 'V', '-9007199254740993' ], [ 'V', '1' ], [ 'V', '9007199254740992' ] ], 9007199254740993 );
    self::check( [ [ 'V', '-9007199254740993' ], [ 'V', '1' ], [ 'F', '1' ], [ 'V', '9007199254740991' ] ], 9007199254740993 );
    self::check( [ [ 'B', '-9223372036854775807' ], [ 'V', '9223372036854775807' ], [ 'B', '0' ] ], PHP_INT_MAX );
    self::check( [ [ 'V', '-1' ], [ 'V', '0.5' ], [ 'V', '0.5' ] ] );
    $this->addToAssertionCount( 5 );
  }

  /**
   * @return array<string, array{0: array, 1: ?int, 2: string}>
   */
  public static function brokenMolecules (): array {
    return [
      'two atoms, one unit over' => [ [ [ 'V', '-9007199254740992' ], [ 'V', '9007199254740993' ] ], null, TransferUnbalancedException::class ],
      'three atoms, one unit over' => [ [ [ 'V', '-9007199254740996' ], [ 'V', '1' ], [ 'V', '9007199254740996' ] ], null, TransferUnbalancedException::class ],
      'one unit over with a padded zero' => [ [ [ 'V', '-9007199254740992' ], [ 'V', '9007199254740993' ], [ 'V', '0.0' ] ], null, TransferUnbalancedException::class ],
      'fusion, one unit over' => [ [ [ 'V', '-9007199254740992' ], [ 'V', '1' ], [ 'F', '1' ], [ 'V', '9007199254740991' ] ], null, TransferUnbalancedException::class ],
      'a sum beyond i64' => [ [ [ 'V', '9223372036854775807' ], [ 'V', '9223372036854775807' ], [ 'V', '2' ] ], null, TransferUnbalancedException::class ],
      'one unit left in the source' => [ [ [ 'V', '-9007199254740992' ], [ 'V', '1' ], [ 'V', '9007199254740991' ] ], 9007199254740993, TransferRemainderException::class ],
      'one unit more than the balance' => [ [ [ 'V', '-9007199254740993' ], [ 'V', '1' ], [ 'V', '9007199254740992' ] ], 9007199254740992, TransferBalanceException::class ],
      'an atom beyond i64' => [ [ [ 'V', '-9223372036854775809' ], [ 'V', '9223372036854775809' ] ], null, TransferMalformedException::class ],
      'a large value next to a fraction' => [ [ [ 'V', '-9007199254740993' ], [ 'V', '0.5' ], [ 'V', '9007199254740992' ] ], null, TransferMalformedException::class ],
      'a large value with a fraction' => [ [ [ 'V', '-9007199254740993.5' ], [ 'V', '9007199254740993.5' ] ], null, TransferMalformedException::class ],
    ];
  }

  #[DataProvider( 'brokenMolecules' )]
  public function testAnImbalanceOfOneUnitIsFound ( array $values, ?int $balance, string $exception ): void {
    $this->expectException( $exception );
    self::check( $values, $balance );
  }
}
