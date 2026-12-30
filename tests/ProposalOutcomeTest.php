<?php
/*
        Powered by Knish.IO: Connecting a Decentralized World

Please visit https://github.com/WishKnish/KnishIO-Client-PHP for information.

License: https://github.com/WishKnish/KnishIO-Client-PHP/blob/master/LICENSE
 */

namespace WishKnish\KnishIO\Client\Tests;

use Exception;
use Fiber;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\HandlerStack;
use JsonException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use WishKnish\KnishIO\Client\Atom;
use WishKnish\KnishIO\Client\AtomMeta;
use WishKnish\KnishIO\Client\AuthToken;
use WishKnish\KnishIO\Client\Exception\CodeException;
use WishKnish\KnishIO\Client\Exception\InvalidRequestException;
use WishKnish\KnishIO\Client\Exception\InvalidResponseException;
use WishKnish\KnishIO\Client\Exception\MoleculeAtomsMissingException;
use WishKnish\KnishIO\Client\Exception\MetaMissingException;
use WishKnish\KnishIO\Client\Exception\PolicyInvalidException;
use WishKnish\KnishIO\Client\Exception\TransferAmountException;
use WishKnish\KnishIO\Client\Exception\TransferBalanceException;
use WishKnish\KnishIO\Client\Exception\UnknownOutcomeException;
use WishKnish\KnishIO\Client\HttpClient\HttpClient;
use WishKnish\KnishIO\Client\KnishIOClient;
use WishKnish\KnishIO\Client\Libraries\Crypto;
use WishKnish\KnishIO\Client\Molecule;
use WishKnish\KnishIO\Client\Mutation\MutationCreateMeta;
use WishKnish\KnishIO\Client\Mutation\MutationProposeMolecule;
use WishKnish\KnishIO\Client\Recovery\ProposalOutcome;
use WishKnish\KnishIO\Client\Recovery\RecoveryHandle;
use WishKnish\KnishIO\Client\Wallet;

/**
 * A signed molecule reaches the wire once, a lost reply is neither a success nor a rejection, and its
 * outcome can be resolved later without a second signature at the same one-time position.
 */
class ProposalOutcomeTest extends TestCase {

  private const HEAD = 'a1b2c3d4e5f60718a1b2c3d4e5f60718a1b2c3d4e5f60718a1b2c3d4e5f60718';

  private ?FakeValidator $validator = null;

  protected function setUp (): void {
    SignatureLog::$signatures = [];
  }

  protected function tearDown (): void {
    SignatureLog::$onSignature = null;
    $this->validator?->stop();
  }

  /** In every test: no one-time key signs two molecules, whatever became of the first */
  protected function assertPostConditions (): void {
    $this->assertPositionsSignedOnce();
    $this->assertPositionsUsedOnce();
  }

  private function assertPositionsSignedOnce (): void {
    foreach ( SignatureLog::hashesByPosition() as $position => $molecules ) {
      $this->assertCount( 1, $molecules, "signatures made at $position" );
    }
  }

  private function assertPositionsUsedOnce (): void {
    $hashes = [];
    foreach ( $this->validator?->requests( 'ProposeMolecule' ) ?? [] as $entry ) {
      $hashes[ $entry[ 'position' ] ][ $entry[ 'hash' ] ] = true;
    }
    foreach ( $hashes as $position => $molecules ) {
      $this->assertCount( 1, $molecules, "molecules signed at $position" );
    }
  }

  private static function secret (): string {
    return Crypto::generateSecret( 'proposal-outcome-test-' . self::$identity, 2048 );
  }

  /** A new ledger with a new identity */
  private function start ( bool $hasHead = true ): FakeValidator {
    $this->assertPositionsSignedOnce();
    SignatureLog::$signatures = [];
    $this->newIdentity();
    return $this->validator = new FakeValidator( $hasHead ? [ 'head' => [
      'position' => self::HEAD,
      'address' => ( new Wallet( self::secret(), 'USER', self::HEAD ) )->address,
      'bundleHash' => Crypto::generateBundleHash( self::secret() ),
    ] ] : [] );
  }

  /** A signed-in client whose connection to the validator is already in use */
  private function client ( bool $encrypt = false, int $timeout = 60 ): KnishIOClient {
    if ( $timeout < 60 ) {
      // The validator derives its keys at its first login, which can outlast a short timeout
      $this->client();
    }
    $client = new KnishIOClient( $this->validator->uri, new HttpClient( $this->validator->uri, [ 'timeout' => $timeout ] ), otsVersion: 1 );
    $this->assertTrue( $client->requestAuthToken( self::secret(), 'cell', $encrypt )->success() );
    return $client;
  }

  private static function write ( KnishIOClient $client, string $name = 'one' ): mixed {
    return $client->createMeta( 'Test', $name, [ 'k' => 'v' ] );
  }

  private function unknown ( callable $call ): UnknownOutcomeException {
    try {
      $call();
    }
    catch ( UnknownOutcomeException $e ) {
      return $e;
    }
    $this->fail( 'expected an unknown outcome' );
  }

  private function writes (): array {
    return array_values( array_filter( $this->validator->requests( 'ProposeMolecule' ), static fn( array $entry ) => $entry[ 'isotope' ] === 'M' ) );
  }

  public function testRecoveryDigestVector (): void {
    $this->assertSame(
      '18c0118e040558b2397ebf518dd0c7e26422e42749f9122cc01cd5dd1898edff',
      RecoveryHandle::digestOf( '0340dad0f2eg0cb28e0ae95f218ed1c21b69c00150725da778993692cfgf70aa', '000102030405060708090a0b0c0d0e0f101112131415161718191a1b1c1d1e1f' )
    );
  }

  /**
   * @return array<string, array{0: string, 1?: bool}>
   */
  public static function unknownModes (): array {
    $cases = [ 'encrypted, reply lost' => [ 'accepted, reply lost', true ], 'encrypted, undecryptable' => [ 'undecryptable', true ], 'encrypted, HTTP 503' => [ 'HTTP 503', true ] ];
    foreach ( [ 'accepted, reply lost', 'pending, reply lost', 'timeout', 'truncated', 'HTTP 408', 'HTTP 500', 'HTTP 503', 'redirect', 'not JSON', 'errors', 'wrong hash', 'no status', 'status pending' ] as $mode ) {
      $cases[ $mode ] = [ $mode ];
    }
    return $cases;
  }

  #[DataProvider( 'unknownModes' )]
  public function testAnUnclearReplyIsUnknownAfterOnePostAndCanBeResolved ( string $mode, bool $encrypt = false ): void {
    $this->start();
    $client = $this->client( $encrypt, $mode === 'timeout' ? 2 : 60 );
    $this->validator->setModes( [ 'M' => $mode ] );

    $e = $this->unknown( static fn() => self::write( $client ) );

    $writes = $this->writes();
    $this->assertCount( 1, $writes, 'one POST' );
    $this->assertSame( $encrypt, $writes[ 0 ][ 'encrypted' ] );
    $this->assertSame( $writes[ 0 ][ 'hash' ], $e->molecularHash() );
    $this->assertSame( $writes[ 0 ][ 'digest' ], $e->handle()->digest(), 'only the digest of the receipt is sent' );
    $this->assertSame( [ $this->validator->uri, 'cell' ], [ $e->handle()->uri(), $e->handle()->cellSlug() ] );

    $outcome = $client->resolveOutcome( $e->handle() );
    $this->assertSame( [ ProposalOutcome::ACCEPTED, true ], [ $outcome->status, $outcome->isFinal() ] );

    $this->validator->setModes( [] );
    $this->assertTrue( self::write( $client, 'two' )->success(), 'the next write follows the resolved one' );
    $this->assertCount( 2, $this->writes() );
  }

  public static function refusals (): array {
    return array_combine( $statuses = [ 'HTTP 400', 'HTTP 401', 'HTTP 403', 'HTTP 404', 'HTTP 413', 'HTTP 429' ], array_map( static fn( string $mode ) => [ $mode ], $statuses ) );
  }

  #[DataProvider( 'refusals' )]
  public function testARefusedWriteKeepsItsErrorAndItsPosition ( string $mode ): void {
    $this->start();
    foreach ( $mode === 'HTTP 403' ? [ false, true ] : [ false ] as $encrypt ) {
      $client = $this->client( $encrypt );
      $this->validator->setModes( [ 'M' => $mode ] );
      $refusal = $this->refusal( static fn() => self::write( $client ) );
      $this->assertStringContainsString( substr( $mode, 5 ), $refusal->getMessage() );
      $this->assertSame( (int) substr( $mode, 5 ), $refusal->getCode() );
      $this->validator->setModes( [] );

      // The head is where it was and its key is spent: neither a write nor a login signs there again
      $before = count( $this->validator->requests( 'ProposeMolecule' ) );
      foreach ( [ static fn() => self::write( $client, 'two' ), static fn() => $client->requestAuthToken( self::secret(), encrypt: $encrypt ) ] as $attempt ) {
        $guard = $this->unknown( $attempt );
        $this->assertStringContainsString( 'refused', $guard->getMessage() );
        $this->assertSame( $refusal->recoveryHandle(), $guard->handle() );
      }
      $this->assertCount( $before, $this->validator->requests( 'ProposeMolecule' ) );

      $this->assertTrue( $client->resubmit( $refusal->recoveryHandle() )->success() );
      if ( $mode === 'HTTP 401' ) {
        $this->assertTrue( $client->requestAuthToken( self::secret(), 'cell', $encrypt )->success() );
      }
      $this->assertTrue( self::write( $client, 'two' )->success(), 'the next write signs at the new head' );
      $this->assertPositionsUsedOnce();
    }
  }

  private function refusal ( callable $call ): InvalidResponseException {
    try {
      $call();
    }
    catch ( InvalidResponseException $e ) {
      return $e;
    }
    $this->fail( 'expected a refused request' );
  }

  public function testAfterARejectionTheNextWriteSignsAtTheMovedHead (): void {
    $this->start();
    $client = $this->client();
    $this->validator->setModes( [ 'M' => 'reject and move the head' ] );
    $response = self::write( $client );
    $this->assertSame( [ 'rejected', 'ContinuID chain violation' ], [ $response->status(), $response->reason() ] );
    $this->validator->setModes( [] );
    $this->assertTrue( self::write( $client, 'two' )->success() );
  }

  public function testAfterARejectionThatLeftTheHeadNothingElseIsSignedThere (): void {
    $this->start();
    $client = $this->client();
    $this->validator->setModes( [ 'M' => 'reject' ] );
    $rejected = self::write( $client );
    $this->validator->setModes( [] );
    $guard = $this->unknown( static fn() => self::write( $client, 'two' ) );
    $this->assertSame( $rejected->getMolecularHash(), $guard->molecularHash() );
    $this->assertStringContainsString( 'rejected', $guard->getMessage() );
    $this->assertStringContainsString( 'resubmit()', $guard->getMessage() );
    $this->assertCount( 1, $this->writes() );

    // The reason was temporary
    $this->assertSame( $rejected->getMolecularHash(), $rejected->recoveryHandle()->molecularHash() );
    $this->validator->setModes( [ 'M' => 'forget the rejection' ] );
    $repeated = $client->resubmit( $rejected->recoveryHandle() );
    $this->assertTrue( $repeated->success() );
    $this->assertNull( $repeated->recoveryHandle() );
    $this->validator->setModes( [] );
    $this->assertTrue( self::write( $client, 'two' )->success() );
  }

  public function testAnAcceptedMoleculeKeepsItsPositionWhenAStaleHeadIsServed (): void {
    $this->start();
    $client = $this->client();
    $this->assertTrue( self::write( $client )->success() );
    $stale = $this->writes()[ 0 ];
    $wallet = new Wallet( self::secret(), 'USER', $stale[ 'position' ] );
    $guard = $this->unknown( static fn() => $client->createMolecule( null, $wallet ) );
    $this->assertSame( $stale[ 'hash' ], $guard->molecularHash() );
  }

  public function testARefusedPointerLoginReservesThePointer (): void {
    $this->start();
    $this->validator->setModes( [ 'U' => 'HTTP 429' ] );
    $client = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
    $refusal = $this->refusal( static fn() => $client->requestAuthToken( self::secret(), 'cell' ) );
    $this->validator->setModes( [] );
    $this->assertSame( $refusal->recoveryHandle(), $this->unknown( static fn() => $client->requestAuthToken( self::secret(), 'cell' ) )->handle() );
    $this->assertCount( 1, $this->validator->requests( 'ProposeMolecule' ) );

    $this->assertTrue( $client->resubmit( $refusal->recoveryHandle() )->success() );
    $this->assertTrue( $client->requestAuthToken( self::secret(), 'cell' )->success() );
  }

  public function testARefusedFirstLoginDoesNotBlockTheNextOne (): void {
    $this->start( false );
    $this->validator->setModes( [ 'U' => 'HTTP 429' ] );
    $client = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
    $this->refusal( static fn() => $client->requestAuthToken( self::secret(), 'cell' ) );
    $this->validator->setModes( [] );
    $this->assertTrue( $client->requestAuthToken( self::secret(), 'cell' )->success() );
    $this->assertSame( [ 'AUTH', 'AUTH' ], array_column( $this->validator->requests( 'ProposeMolecule' ), 'signingToken' ) );
  }

  public function testARefusedPrebuiltMoleculeReservesItsPosition (): void {
    $this->start();
    $client = $this->client();
    $source = $client->getSourceWallet();
    $sign = static function ( string $id ) use ( $source ): Molecule {
      $molecule = new Molecule( self::secret(), new Wallet( self::secret(), 'USER', $source->position ), version: '3' );
      $molecule->initMeta( [ 'k' => 'v' ], 'Test', $id );
      $molecule->sign();
      return $molecule;
    };
    $molecule = $sign( 'own' );
    $this->validator->setModes( [ 'M' => 'HTTP 403' ] );
    $this->refusal( static fn() => ( new MutationProposeMolecule( $client->client(), $molecule ) )->execute() );
    $this->validator->setModes( [] );
    $this->unknown( static fn() => ( new MutationProposeMolecule( $client->client(), $sign( 'other' ) ) )->execute() );
    $this->unknown( static fn() => self::write( $client ) );
    $this->assertTrue( ( new MutationProposeMolecule( $client->client(), $molecule ) )->execute()->success(), 'the identical molecule may be sent again' );
    // The other one was signed here by the caller, which the client cannot know before it is submitted
    SignatureLog::$signatures = [];
  }

  private function connectionError ( callable $call ): ConnectException {
    try {
      $call();
    }
    catch ( ConnectException $e ) {
      return $e;
    }
    $this->fail( 'expected a refused connection' );
  }

  /** A signed-in client whose validator can go down */
  private function clientThatCanLoseItsValidator ( bool $encrypt = false ): array {
    $http = new UnreachableHttpClient( $this->validator->uri );
    $client = new KnishIOClient( $this->validator->uri, $http, otsVersion: 1 );
    $this->assertTrue( $client->requestAuthToken( self::secret(), 'cell', $encrypt )->success() );
    return [ $client, $http ];
  }

  public function testAWriteThatCannotConnectKeepsItsPositionAndIsSentLater (): void {
    foreach ( [ false, true ] as $encrypt ) {
      $this->validator?->stop();
      $this->start();
      [ $client, $http ] = $this->clientThatCanLoseItsValidator( $encrypt );
      $http->isDown = true;
      $handle = RecoveryHandle::of( $this->connectionError( static fn() => self::write( $client ) ) );
      $this->assertNotNull( $handle, 'an error of the HTTP library carries the handle too' );
      $this->assertSame( [], $this->writes() );

      $signatures = count( SignatureLog::$signatures );
      $this->assertSame( [ $handle->signingPosition(), $handle->molecularHash() ], end( SignatureLog::$signatures ) );
      foreach ( [ static fn() => self::write( $client, 'two' ), static fn() => $client->requestAuthToken( self::secret(), encrypt: $encrypt ) ] as $attempt ) {
        $guard = $this->unknown( $attempt );
        $this->assertSame( $handle, $guard->handle() );
        $this->assertStringContainsString( 'signed but not sent', $guard->getMessage() );
      }
      $this->assertCount( $signatures, SignatureLog::$signatures, 'refused before signing' );

      $http->isDown = false;
      $this->assertTrue( $client->resubmit( $handle )->success() );
      $this->assertSame( hash( 'sha256', json_encode( $handle->molecule() ) ), $this->writes()[ 0 ][ 'molecule' ], 'the bytes signed at first' );
      $this->assertTrue( self::write( $client, 'two' )->success() );
    }
  }

  public function testALoginThatCannotConnectReservesTheHeadButNotARandomPosition (): void {
    foreach ( [ true, false ] as $hasHead ) {
      $this->validator?->stop();
      $this->start( $hasHead );
      $http = new UnreachableHttpClient( $this->validator->uri );
      $http->isDown = true;
      $client = new KnishIOClient( $this->validator->uri, $http, otsVersion: 1 );
      $handle = RecoveryHandle::of( $this->connectionError( static fn() => $client->requestAuthToken( self::secret(), 'cell' ) ) );
      $http->isDown = false;
      if ( $hasHead ) {
        $this->assertSame( $handle, $this->unknown( static fn() => $client->requestAuthToken( self::secret(), 'cell' ) )->handle() );
        $this->assertTrue( $client->resubmit( $handle )->success() );
      }
      $this->assertTrue( $client->requestAuthToken( self::secret(), 'cell' )->success() );
      $this->assertTrue( self::write( $client )->success() );
    }
  }

  public function testAMoleculeThatFailsItsCheckOrItsEncryptionKeepsItsPosition (): void {
    $this->start();
    $client = $this->client();
    $client->switchEncryption( true );
    $client->client()->clearAuthData();
    try {
      self::write( $client );
      $this->fail( 'there are no keys to encrypt with' );
    }
    catch ( CodeException $e ) {
      $this->assertSame( 'Authorized wallet missing.', $e->getMessage() );
    }
    $this->assertSame( $e->recoveryHandle(), $this->unknown( static fn() => self::write( $client, 'two' ) )->handle() );
    $this->assertTrue( $client->resubmit( $e->recoveryHandle() )->success(), 'with the keys of its own sign-in' );
    $this->assertSame( [ true ], array_column( $this->writes(), 'encrypted' ) );

    // A check that fails after signing: the I atom is missing
    $client->switchEncryption( false );
    $molecule = $client->createMolecule();
    $molecule->addAtom( Atom::create( 'M', $molecule->sourceWallet(), null, 'Test', 'three', new AtomMeta( [ 'k' => 'v' ] ) ) );
    $molecule->sign();
    try {
      $molecule->check();
      $this->fail( 'a USER molecule needs an I atom' );
    }
    catch ( MoleculeAtomsMissingException $e ) {
      $this->assertSame( $molecule->molecularHash, $e->recoveryHandle()?->molecularHash() );
      $this->assertSame( $e->recoveryHandle(), $this->unknown( static fn() => self::write( $client, 'four' ) )->handle() );
    }
  }

  public function testTwoMoleculesBuiltFromOneHeadAreNotBothSigned (): void {
    $this->start();
    $client = $this->client();
    $molecules = [ $client->createMolecule(), $client->createMolecule() ];
    foreach ( $molecules as $index => $molecule ) {
      $molecule->initMeta( [ 'k' => 'v' ], 'Test', "built-$index" );
    }
    $molecules[ 0 ]->sign();
    $molecules[ 0 ]->sign();
    $this->assertSame( $molecules[ 0 ]->molecularHash, $this->unknown( static fn() => $molecules[ 1 ]->sign() )->molecularHash() );
    $this->assertNull( $molecules[ 1 ]->atoms[ 0 ]->otsFragment );
  }

  /** Two writes that have both read the same head before either signs */
  public function testConcurrentWritesAtOneHeadMakeOneSignature (): void {
    foreach ( [ 'one client', 'two clients' ] as $case ) {
      $this->validator?->stop();
      $this->start();
      [ $client, $http ] = $this->clientThatCanLoseItsValidator();
      [ $other, $otherHttp ] = $case === 'one client' ? [ $client, $http ] : $this->clientThatCanLoseItsValidator();
      $http->suspendsAfterHeadRead = $otherHttp->suspendsAfterHeadRead = true;
      $signatures = count( SignatureLog::$signatures );
      $fibers = [ new Fiber( static fn() => self::write( $client ) ), new Fiber( static fn() => self::write( $other, 'two' ) ) ];
      foreach ( $fibers as $fiber ) {
        $fiber->start();
      }
      $fibers[ 0 ]->resume();
      $this->assertTrue( $fibers[ 0 ]->getReturn()->success(), $case );
      $this->unknown( static fn() => $fibers[ 1 ]->resume() );
      $this->assertCount( $signatures + 1, SignatureLog::$signatures, $case );
      $this->assertCount( 1, $this->writes(), $case );
    }
  }

  /** The second one comes while the first is inside sign() */
  public function testAMoleculeBeingSignedAlreadyHoldsItsPosition (): void {
    $this->start();
    $client = $this->client();
    $mutations = [ $client->createMoleculeMutation( MutationCreateMeta::class ), $client->createMoleculeMutation( MutationCreateMeta::class ) ];
    $signatures = count( SignatureLog::$signatures );
    SignatureLog::$onSignature = static fn() => Fiber::suspend();
    $first = new Fiber( static function () use ( $mutations ) {
      $mutations[ 0 ]->fillMolecule( 'Test', 'one', [ 'k' => 'v' ] );
      return $mutations[ 0 ]->execute();
    } );
    $first->start();
    SignatureLog::$onSignature = null;
    $this->unknown( static fn() => $mutations[ 1 ]->fillMolecule( 'Test', 'two', [ 'k' => 'v' ] ) );
    $first->resume();
    $this->assertTrue( $first->getReturn()->success() );
    $this->assertCount( $signatures + 1, SignatureLog::$signatures );
  }

  public function testASignatureThatFailsReleasesItsPosition (): void {
    $this->start();
    $client = $this->client();
    SignatureLog::$onSignature = static fn() => throw new LogicException( 'no signature' );
    try {
      self::write( $client );
      $this->fail( 'the signature failed' );
    }
    catch ( LogicException $e ) {
      $this->assertSame( 'no signature', $e->getMessage() );
    }
    SignatureLog::$onSignature = null;
    SignatureLog::$signatures = []; // the log counts that one although nobody got it
    $this->assertTrue( self::write( $client )->success() );
  }

  public function testTheProcessRemembersAPositionForEveryClientAndWhateverChangesOnThem (): void {
    $this->start();
    [ $client, $http ] = $this->clientThatCanLoseItsValidator();
    $http->isDown = true;
    $hash = RecoveryHandle::of( $this->connectionError( static fn() => self::write( $client ) ) )->molecularHash();
    $http->isDown = false;
    $signatures = count( SignatureLog::$signatures );
    $again = function ( KnishIOClient $client, string $case ) use ( $hash, $signatures ): void {
      $this->assertSame( $hash, $this->unknown( static fn() => self::write( $client, 'two' ) )->molecularHash(), $case );
      $this->assertCount( $signatures, SignatureLog::$signatures, $case );
    };

    $other = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
    $other->setSecret( self::secret() );
    $again( $other, 'another client' );
    $client->client()->setUri( 'http://127.0.0.1:9/graphql' );
    $client->client()->setUri( $this->validator->uri );
    $again( $client, 'there and back' );
    $client->setSecret( Crypto::generateSecret( 'someone else', 2048 ) );
    $client->setSecret( self::secret() );
    $again( $client, 'secret there and back' );
    $client->setCellSlug( 'other' );
    $again( $client, 'another cell' );
    $client->reset();
    $client->client()->clearAuthData();
    $client->setSecret( self::secret() );
    $again( $client, 'signed out' );
    $client->initialize( $this->validator->uri, otsVersion: 1 );
    $client->setSecret( self::secret() );
    $again( $client, 'initialized again' );
  }

  public function testAMoleculeTheCallerBuildsIsGuardedWhenTheSdkSignsIt (): void {
    $this->start();
    $client = $this->client();
    $source = $client->getSourceWallet();
    $signatures = count( SignatureLog::$signatures );
    $build = static fn(): Molecule => new Molecule( self::secret(), new Wallet( self::secret(), 'USER', $source->position ), version: '3' );
    $mutations = [
      new MutationCreateMeta( $client->client(), $build() ),
      new MutationCreateMeta( $client->client(), $build() ),
      $client->createMoleculeMutation( MutationCreateMeta::class, $build() ),
    ];
    $mutations[ 0 ]->fillMolecule( 'Test', 'one', [ 'k' => 'v' ] );
    foreach ( [ 1, 2 ] as $index ) {
      $guard = $this->unknown( static fn() => $mutations[ $index ]->fillMolecule( 'Test', "other-$index", [ 'k' => 'v' ] ) );
      $this->assertSame( $mutations[ 0 ]->molecule()->molecularHash, $guard->molecularHash() );
    }
    $this->assertCount( $signatures + 1, SignatureLog::$signatures );
    $this->assertTrue( $mutations[ 0 ]->execute()->success() );
  }

  /** A node that lags behind serves a head from long ago */
  public function testAPositionIsNotForgottenAfterManyWrites (): void {
    $this->start();
    $client = $this->client();
    $first = $this->validator->requests( 'ProposeMolecule' )[ 0 ];
    for ( $i = 0; $i < 70; $i++ ) {
      $this->validator->setModes( $i % 7 === 6 ? [ 'M' => 'reject and move the head' ] : [] );
      $this->assertSame( $i % 7 !== 6, self::write( $client, "n$i" )->success() );
    }
    $signatures = count( SignatureLog::$signatures );
    $this->validator->setModes( [ 'ContinuId' => 'first head' ] );
    $late = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
    $late->setSecret( self::secret() );
    $guard = $this->unknown( static fn() => self::write( $late, 'late' ) );
    $this->assertSame( $first[ 'hash' ], $guard->molecularHash() );
    $this->assertNull( $guard->handle(), 'an accepted molecule leaves its hash only' );
    $this->assertCount( $signatures, SignatureLog::$signatures );
  }

  public function testARefusedRepetitionDoesNotMakeAnUnknownSignInDecided (): void {
    [ $handle, $client ] = $this->lostWrite();
    $this->validator->setModes( [ 'U' => 'lost before commit', 'ContinuId' => 'no head' ] );
    $signIn = $this->unknown( static fn() => $client->requestAuthToken( self::secret(), 'cell' ) )->handle();
    $this->validator->setModes( [ 'U' => 'HTTP 429' ] );
    $this->refusal( static fn() => $client->resubmit( $signIn ) );
    $this->validator->setModes( [] );
    $signatures = count( SignatureLog::$signatures );
    $this->assertSame( $signIn->molecularHash(), $this->unknown( static fn() => $client->resubmit( $handle ) )->molecularHash() );
    $this->assertCount( $signatures, SignatureLog::$signatures );
  }

  /** The key derivation reads a position as a number: its spelling does not make another key */
  public function testAnotherSpellingOfAPositionIsTheSamePosition (): void {
    $this->start();
    $client = $this->client();
    $this->validator->setModes( [ 'M' => 'HTTP 429' ] );
    $handle = $this->refusal( static fn() => self::write( $client ) )->recoveryHandle();
    $position = $handle->signingPosition();
    $address = ( new Wallet( self::secret(), 'USER', $position ) )->address;
    $signatures = count( SignatureLog::$signatures );

    $this->validator->setModes( [ 'ContinuId' => 'head in upper case' ] );
    $this->assertSame( $handle, $this->unknown( static fn() => self::write( $client, 'two' ) )->handle() );
    $this->validator->setModes( [ 'ContinuId' => 'head with leading zeros' ] );
    $this->assertNull( $this->refusal( static fn() => self::write( $client, 'two' ) )->recoveryHandle(), 'a malformed head' );

    foreach ( [ strtoupper( $position ), '00' . $position, ltrim( $position, '0' ) ] as $spelling ) {
      $wallet = new Wallet( self::secret(), 'USER', $spelling );
      $this->assertSame( $address, $wallet->address, 'the same key' );
      $this->assertSame( $handle, $this->unknown( static fn() => $client->createMolecule( null, $wallet ) )->handle() );
      $own = new MutationCreateMeta( $client->client(), new Molecule( self::secret(), $wallet, version: '3' ) );
      $this->assertSame( $handle, $this->unknown( static fn() => $own->fillMolecule( 'Test', 'two', [ 'k' => 'v' ] ) )->handle() );
    }
    $this->assertCount( $signatures, SignatureLog::$signatures );

    $this->validator->setModes( [] );
    $this->assertTrue( $client->resubmit( $handle )->success() );
    $this->assertSame( $position, $this->writes()[ 1 ][ 'position' ], 'sent as it was spelled' );
  }

  public function testAHandleFromAnotherProcessReservesItsPosition (): void {
    $this->start();
    $client = $this->client();
    $molecule = new Molecule( self::secret(), new Wallet( self::secret(), 'USER', $client->getSourceWallet()->position ), version: '3' );
    $molecule->initMeta( [ 'k' => 'v' ], 'Test', 'one' );
    $molecule->sign(); // outside the client, as in another process
    $handle = RecoveryHandle::fromJson( RecoveryHandle::forMolecule( $this->validator->uri, $molecule )->toJson() );
    $this->assertSame( ProposalOutcome::UNKNOWN, $client->resolveOutcome( $handle )->status );
    $this->assertSame( $handle, $this->unknown( static fn() => self::write( $client, 'two' ) )->handle() );
    $this->assertTrue( $client->resubmit( $handle )->success() );
    $this->assertTrue( self::write( $client, 'two' )->success() );
  }

  public function testAFailureBeforeSigningReservesNothing (): void {
    $this->start();
    $client = $this->client();
    $signatures = count( SignatureLog::$signatures );
    $source = new Wallet( self::secret(), 'TEST' );
    $source->balance = 10;
    $recipient = str_repeat( 'ab', 32 );
    foreach ( [
      MetaMissingException::class => static fn() => $client->createMeta( 'Test', 'one', [] ),
      PolicyInvalidException::class => static fn() => $client->createMeta( 'Test', 'one', [ 'k' => 'v', 'readPolicy' => '{"other":["all"]}' ] ),
      JsonException::class => static fn() => $client->createMeta( 'Test', 'one', [ 'k' => "\xff" ] ),
      TransferAmountException::class => static fn() => $client->transferToken( $recipient, 'TEST', -1, sourceWallet: $source ),
      TransferBalanceException::class => static fn() => $client->transferToken( $recipient, 'TEST', 11, sourceWallet: $source ),
    ] as $class => $invalid ) {
      try {
        $invalid();
        $this->fail( "expected $class" );
      }
      catch ( Exception $e ) {
        $this->assertInstanceOf( $class, $e );
        $this->assertNull( RecoveryHandle::of( $e ) );
      }
    }
    $this->validator->setModes( [ 'ContinuId' => 'HTTP 500 with a clean null' ] );
    $this->assertNull( $this->refusal( static fn() => self::write( $client ) )->recoveryHandle() );
    $this->assertCount( $signatures, SignatureLog::$signatures );
    $this->validator->setModes( [] );
    $this->assertTrue( self::write( $client )->success() );
    $this->assertCount( $signatures + 1, SignatureLog::$signatures );
  }

  /** Guzzle gives up on a query after four dead connections in a row, as a validator restart leaves them */
  public function testMutationsLeaveNoConnectionsBehind (): void {
    $this->start();
    $client = $this->client();
    $this->assertTrue( self::write( $client )->success() );
    $this->assertTrue( self::write( $client, 'two' )->success() );
    $client->queryContinuId( $client->getBundle() );
    $client->queryContinuId( $client->getBundle() );
    $this->assertSame( 1, array_slice( $this->validator->requests( 'ContinuId' ), -1 )[ 0 ][ 'open' ], 'the one of the queries' );
  }

  public function testAFailedTlsHandshakeIsAnOrdinaryError (): void {
    $this->start();
    $client = $this->client( timeout: 2 );
    $mutation = $client->createMoleculeMutation( MutationCreateMeta::class );
    $mutation->fillMolecule( 'Test', 'one', [ 'k' => 'v' ] );
    // A listener that never answers: the handshake times out before any request is sent
    $listener = stream_socket_server( 'tcp://127.0.0.1:0' );
    $client->client()->setUri( 'https://' . stream_socket_get_name( $listener, false ) . '/graphql' );
    $handle = RecoveryHandle::of( $this->connectionError( static fn() => $mutation->execute() ) );
    $this->assertSame( $client->uri(), $handle->uri(), 'the validator it was meant for in the end' );
    $client->client()->setUri( $this->validator->uri );
    $this->assertSame( $handle, $this->unknown( static fn() => self::write( $client, 'two' ) )->handle() );
  }

  public function testAPositionWithAnUnresolvedMoleculeSignsNothingElse (): void {
    $this->start();
    $client = $this->client();
    $clone = clone $client;
    $this->validator->setModes( [ 'M' => 'pending, reply lost', 'RecoverMolecule' => 'still pending' ] );
    $first = $this->unknown( static fn() => self::write( $client ) );

    // The head has not moved, so neither a write nor a login may sign from it, in a clone either
    foreach ( [ static fn() => self::write( $client, 'two' ), static fn() => self::write( $clone, 'two' ), static fn() => $client->requestAuthToken( self::secret() ) ] as $attempt ) {
      $this->assertSame( $first->molecularHash(), $this->unknown( $attempt )->molecularHash() );
    }
    $this->assertCount( 1, $this->writes() );
    $this->assertCount( 2, $this->validator->requests( 'ProposeMolecule' ), 'the login and the write' );

    $this->assertSame( ProposalOutcome::PENDING, $client->resolveOutcome( $first->handle() )->status );
    $this->unknown( static fn() => self::write( $client, 'two' ) );

    $this->validator->setModes( [ 'RecoverMolecule' => 'rejected' ] );
    $outcome = $client->resolveOutcome( $first->handle() );
    $this->assertSame( [ ProposalOutcome::REJECTED, 'Balance changed' ], [ $outcome->status, $outcome->reason ] );
    $this->assertStringContainsString( 'rejected', $this->unknown( static fn() => self::write( $clone, 'two' ) )->getMessage(), 'the head has not moved, and its key is spent' );
  }

  public function testAMovedHeadLetsTheNextWriteThroughWithoutResolving (): void {
    $this->start();
    $client = $this->client();
    $this->validator->setModes( [ 'M' => 'accepted, reply lost' ] );
    $this->unknown( static fn() => self::write( $client ) );
    $this->validator->setModes( [] );
    $this->assertTrue( self::write( $client, 'two' )->success() );
  }

  public function testResubmitSendsTheSameMoleculeAndReceipt (): void {
    $this->start();
    $client = $this->client();
    $this->validator->setModes( [ 'M' => 'lost before commit' ] );
    $e = $this->unknown( static fn() => self::write( $client ) );
    $this->assertSame( ProposalOutcome::UNKNOWN, $client->resolveOutcome( $e->handle() )->status, 'no such receipt is not a rejection' );
    $this->validator->setModes( [] );

    $handle = RecoveryHandle::fromJson( $e->handle()->toJson() );
    $response = $client->resubmit( $handle );
    $this->assertSame( [ true, $e->molecularHash() ], [ $response->success(), $response->getMolecularHash() ] );

    [ $sent, $resent ] = $this->writes();
    $this->assertSame( [ $sent[ 'molecule' ], $sent[ 'digest' ], $sent[ 'token' ] ], [ $resent[ 'molecule' ], $resent[ 'digest' ], $resent[ 'token' ] ] );
    $this->assertCount( 3, $this->validator->requests( 'ProposeMolecule' ), 'a live session is used as it is' );

    // Stored by now: a further copy says nothing about the status
    $this->assertSame( $e->molecularHash(), $this->unknown( static fn() => $client->resubmit( $handle ) )->molecularHash() );
    $this->assertSame( ProposalOutcome::ACCEPTED, $client->resolveOutcome( $handle )->status );
  }

  /** A handle whose molecule never reached the ledger, and a restarted client that has only the secret */
  private function lostWrite ( bool $hasHead = true ): array {
    $this->start( $hasHead );
    $client = $this->client();
    $this->validator->setModes( [ 'M' => 'lost before commit' ] );
    $handle = $this->unknown( static fn() => self::write( $client ) )->handle();
    $this->validator->setModes( [] );
    $restarted = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
    $restarted->setSecret( self::secret() );
    return [ $handle, $restarted ];
  }

  public function testResubmitWithoutALiveSessionSignsInFromAFreshPositionForThatRequestOnly (): void {
    foreach ( [ 'no session', 'expired session' ] as $case ) {
      $this->validator?->stop();
      [ $handle, $client ] = $this->lostWrite();
      if ( $case === 'expired session' ) {
        $expired = new AuthToken( 'expired-token', '1', '', false );
        $expired->setWallet( new Wallet( self::secret(), 'AUTH' ) );
        $client->setAuthToken( $expired );
      }

      $this->assertTrue( $client->resubmit( $handle )->success(), $case );

      [ , $lost, $signIn, $resent ] = $this->validator->requests( 'ProposeMolecule' );
      $this->assertSame( [ 'U', 'AUTH', 'cell' ], [ $signIn[ 'isotope' ], $signIn[ 'signingToken' ], $signIn[ 'cellSlug' ] ] );
      $this->assertNotSame( $lost[ 'position' ], $signIn[ 'position' ] );
      $this->assertSame( [ $lost[ 'molecule' ], $lost[ 'digest' ] ], [ $resent[ 'molecule' ], $resent[ 'digest' ] ] );
      $this->assertStringStartsWith( 'session-', $resent[ 'token' ] );
      $this->assertNull( $client->getAuthToken(), 'the unproven session is dropped' );
      $this->assertNull( $client->client()->getAuthToken() );
      $this->assertNull( $client->cellSlug(), 'the cell of the client is its own' );

      $this->assertTrue( $client->requestAuthToken( self::secret(), 'cell' )->success() );
      $this->assertTrue( self::write( $client, 'two' )->success() );
      $this->assertPositionsUsedOnce();
    }
  }

  public function testAFailedSignInSubmitsNothingAndKeepsThePositionBlocked (): void {
    foreach ( [ 'reject', 'HTTP 403' ] as $mode ) {
      $this->validator?->stop();
      [ $handle, $client ] = $this->lostWrite();
      $this->validator->setModes( [ 'U' => $mode ] );
      try {
        $client->resubmit( $handle );
        $this->fail( 'there is no session to submit with' );
      }
      catch ( InvalidResponseException $e ) {
        $this->assertCount( 1, $this->writes(), 'only the lost one' );
        $this->assertSame( $handle, $e->recoveryHandle(), 'the molecule to submit, not the sign-in' );
      }
      $this->assertSame( $handle->molecularHash(), $this->unknown( static fn() => self::write( $client, 'two' ) )->molecularHash() );
    }
  }

  /** The validator can forget a session before its expiry, which the client learns from HTTP 401 only */
  public function testResubmitAfterTheSessionWasRefusedSignsInOnTheNextCall (): void {
    foreach ( [ false, true ] as $encrypt ) {
      $this->validator?->stop();
      $this->start();
      $client = $this->client( $encrypt );
      $this->validator->setModes( [ 'M' => 'lost before commit' ] );
      $handle = $this->unknown( static fn() => self::write( $client ) )->handle();
      $this->validator->setModes( [ 'M' => 'HTTP 401' ] );
      try {
        $client->resubmit( $handle );
        $this->fail( 'the session is refused' );
      }
      catch ( InvalidResponseException $e ) {
        $this->assertSame( 401, $e->getCode() );
      }
      $this->unknown( static fn() => self::write( $client, 'two' ) );

      $this->validator->setModes( [] );
      $this->assertTrue( $client->resubmit( $handle )->success() );
      [ $signIn, $resent ] = array_slice( $this->validator->requests( 'ProposeMolecule' ), -2 );
      $this->assertSame( [ 'U', 'AUTH' ], [ $signIn[ 'isotope' ], $signIn[ 'signingToken' ] ] );
      $this->assertSame( [ $handle->molecularHash(), $encrypt ], [ $resent[ 'hash' ], $resent[ 'encrypted' ] ] );
    }
  }

  public function testAnUnresolvedSignInIsNotFollowedByAnImplicitOne (): void {
    [ $handle, $client ] = $this->lostWrite();
    $this->validator->setModes( [ 'U' => 'lost before commit', 'ContinuId' => 'no head' ] );
    $signIn = $this->unknown( static fn() => $client->requestAuthToken( self::secret(), 'cell' ) );
    $this->validator->setModes( [] );
    $before = count( $this->validator->requests( 'ProposeMolecule' ) );
    $this->assertSame( $signIn->molecularHash(), $this->unknown( static fn() => $client->resubmit( $handle ) )->molecularHash() );
    $this->assertCount( $before, $this->validator->requests( 'ProposeMolecule' ) );
  }

  public function testALostSignInIsResubmittedWithoutASession (): void {
    $this->start( false );
    $this->validator->setModes( [ 'U' => 'lost before commit' ] );
    $handle = $this->unknown( fn() => ( new KnishIOClient( $this->validator->uri, otsVersion: 1 ) )->requestAuthToken( self::secret(), 'cell' ) )->handle();
    $this->validator->setModes( [] );
    $client = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
    $this->assertTrue( $client->resubmit( $handle )->success() );
    $this->assertSame( [ '', '' ], array_column( $this->validator->requests( 'ProposeMolecule' ), 'token' ) );
    $this->assertTrue( $client->requestAuthToken( self::secret(), 'cell' )->success() );
  }

  /**
   * @return array<string, array{0: array<string, string>, 1: string}>
   */
  public static function undecidedAnswers (): array {
    return [
      'resolved as pending' => [ [ 'RecoverMolecule' => 'still pending' ], 'resolve' ],
      'resolved as unknown' => [ [ 'RecoverMolecule' => 'old validator' ], 'resolve' ],
      'resubmitted, refused with HTTP 403' => [ [ 'M' => 'HTTP 403' ], 'resubmit' ],
      'resubmitted, lost again' => [ [ 'M' => 'lost before commit' ], 'resubmit' ],
    ];
  }

  #[DataProvider( 'undecidedAnswers' )]
  public function testARestoredHandleBlocksItsPositionUntilItIsDecided ( array $modes, string $call ): void {
    if ( $call === 'resolve' ) {
      $this->start();
      $lost = $this->client();
      $this->validator->setModes( [ 'M' => 'pending, reply lost' ] );
      $handle = $this->unknown( static fn() => self::write( $lost ) )->handle();
      $client = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
      $client->setSecret( self::secret() );
    }
    else {
      [ $handle, $client ] = $this->lostWrite();
    }
    $handle = RecoveryHandle::fromJson( $handle->toJson() );
    $this->validator->setModes( $modes );
    try {
      $call === 'resolve' ? $this->assertFalse( $client->resolveOutcome( $handle )->isFinal() ) : $client->resubmit( $handle );
    }
    catch ( InvalidResponseException | UnknownOutcomeException ) {
      // not a verdict either
    }
    $this->validator->setModes( [] );
    $before = count( $this->writes() );
    $this->assertSame( $handle->molecularHash(), $this->unknown( static fn() => self::write( $client, 'two' ) )->molecularHash() );
    $this->assertCount( $before, $this->writes() );

    $call === 'resolve' ? $client->resolveOutcome( $handle ) : $client->resubmit( $handle );
    $this->assertTrue( self::write( $client, 'two' )->success() );
  }

  public function testAMoleculeOfAnotherIdentityIsNotResubmitted (): void {
    [ $handle ] = $this->lostWrite();
    $client = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
    $client->setSecret( Crypto::generateSecret( 'someone else', 2048 ) );
    $before = count( $this->validator->requests() );
    try {
      $client->resubmit( $handle );
      $this->fail( 'this identity cannot sign in for the molecule' );
    }
    catch ( InvalidRequestException ) {
      $this->assertCount( $before, $this->validator->requests() );
    }
  }

  public function testTheHeadIsReadAgainAfterAMoleculeTheClientDidNotBuild (): void {
    $this->start();
    foreach ( [ 'through the client', 'through the HTTP client', 'through a clone' ] as $case ) {
      $client = $this->client();
      $this->assertTrue( $client->createWallet( 'ONE' )->success() );
      $reads = count( $this->validator->requests( 'ContinuId' ) );
      $this->assertTrue( $client->createWallet( 'TWO' )->success() );
      $this->assertCount( $reads, $this->validator->requests( 'ContinuId' ), 'its own accepted molecule tells the client the head' );

      if ( $case === 'through a clone' ) {
        $this->assertTrue( ( clone $client )->createWallet( 'THREE' )->success() );
      }
      else {
        $molecule = new Molecule( self::secret(), $client->getRemainderWallet(), version: '3' );
        $molecule->initMeta( [ 'k' => 'v' ], 'Test', 'own' );
        $molecule->sign();
        $mutation = $case === 'through the client'
          ? $client->createMoleculeMutation( MutationProposeMolecule::class, $molecule )
          : new MutationProposeMolecule( $client->client(), $molecule );
        $this->assertTrue( $mutation->execute()->success() );
      }

      $this->assertTrue( $client->createWallet( 'FOUR' )->success(), $case );
      $this->assertPositionsUsedOnce();
    }
  }

  public function testTheCachedHeadIsNotUsedForAnotherIdentity (): void {
    $this->start( false );
    $client = $this->client();
    $this->assertTrue( $client->createWallet( 'ONE' )->success() );
    $client->setSecret( Crypto::generateSecret( 'someone else', 2048 ) );
    $reads = count( $this->validator->requests( 'ContinuId' ) );
    try {
      $client->createWallet( 'TWO' );
    }
    catch ( InvalidResponseException ) {
      // the stand-in serves the head of the first identity
    }
    $this->assertCount( $reads + 1, $this->validator->requests( 'ContinuId' ) );
  }

  public function testNoRequestFollowsARedirectWhateverTheHandler (): void {
    $this->start();
    $client = new KnishIOClient( $this->validator->uri, new HttpClient( $this->validator->uri, [ 'handler' => HandlerStack::create(), 'allow_redirects' => true ] ), otsVersion: 1 );
    $client->setSecret( self::secret() );
    $this->validator->setModes( [ 'ContinuId' => 'redirect with a clean null' ] );
    try {
      self::write( $client );
      $this->fail( 'a redirect is a failed head read' );
    }
    catch ( InvalidResponseException $e ) {
      $this->assertStringContainsString( '302', $e->getMessage() );
      $this->assertCount( 1, $this->validator->requests() );
    }
  }

  public function testAResultForTheMoleculeDecidesEvenNextToErrors (): void {
    $this->start();
    $client = $this->client();
    $this->validator->setModes( [ 'M' => 'accepted with errors' ] );
    $this->assertTrue( self::write( $client )->success() );
  }

  public function testAnOldValidatorIsAskedThroughTheSessionAndNeverWrittenTo (): void {
    $this->start();
    $client = $this->client();
    $this->validator->setModes( [ 'M' => 'accepted, reply lost', 'RecoverMolecule' => 'old validator' ] );
    $handle = $this->unknown( static fn() => self::write( $client ) )->handle();
    $this->assertSame( ProposalOutcome::ACCEPTED, $client->resolveOutcome( $handle )->status );

    $this->validator->setModes( [ 'RecoverMolecule' => 'old validator', 'moleculeStatus' => 'old validator' ] );
    $before = count( $this->validator->requests( 'ProposeMolecule' ) );
    $this->assertSame( ProposalOutcome::UNKNOWN, $client->resolveOutcome( $handle )->status );

    // Without a session only the receipt is left, and no login is made for the other
    $statusReads = count( $this->validator->requests( 'moleculeStatus' ) );
    $this->assertSame( ProposalOutcome::UNKNOWN, ( new KnishIOClient( $this->validator->uri, otsVersion: 1 ) )->resolveOutcome( $handle )->status );
    $this->assertCount( $statusReads, $this->validator->requests( 'moleculeStatus' ) );
    $this->assertCount( $before, $this->validator->requests( 'ProposeMolecule' ) );
  }

  public function testALostFirstLoginIsResolvedWithoutASessionAndThenSignsInFromTheNewHead (): void {
    foreach ( [ 'accepted, reply lost', 'pending, reply lost' ] as $mode ) {
      $this->validator?->stop();
      $this->start( false );
      $this->validator->setModes( [ 'U' => $mode ] );
      $client = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
      $handle = $this->unknown( static fn() => $client->requestAuthToken( self::secret(), 'cell' ) )->handle();
      $this->assertCount( 1, $this->validator->requests( 'ProposeMolecule' ), 'no fallback login after an unknown outcome' );

      $restarted = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
      $this->assertSame( ProposalOutcome::ACCEPTED, $restarted->resolveOutcome( $handle )->status );
      $this->validator->setModes( [] );
      $this->assertTrue( $restarted->requestAuthToken( self::secret(), 'cell' )->success() );
      $this->assertTrue( self::write( $restarted )->success() );
      $this->assertSame( [ 'AUTH', 'USER', 'USER' ], array_column( $this->validator->requests( 'ProposeMolecule' ), 'signingToken' ) );
      $this->assertPositionsUsedOnce();
    }
  }

  public function testAPointerLoginFallsBackAfterARejectionOnly (): void {
    $this->start();
    $this->validator->setModes( [ 'U' => 'timeout' ] );
    $client = new KnishIOClient( $this->validator->uri, new HttpClient( $this->validator->uri, [ 'timeout' => 1 ] ), otsVersion: 1 );
    $this->unknown( static fn() => $client->requestAuthToken( self::secret() ) );
    $this->assertCount( 1, $this->validator->requests( 'ProposeMolecule' ) );
  }

  public function testTheRecoverySecretNeverTravelsInTheClear (): void {
    $handle = RecoveryHandle::issue( 'http://192.0.2.1/graphql', [ 'molecularHash' => str_repeat( '0', 64 ), 'cellSlug' => null, 'atoms' => [] ] );
    $http = new RecordingHttpClient( 'http://192.0.2.1/graphql', [] );
    $outcome = ( new KnishIOClient( 'http://192.0.2.1/graphql', $http ) )->resolveOutcome( $handle );
    $this->assertSame( ProposalOutcome::UNKNOWN, $outcome->status );
    $this->assertStringContainsString( 'https', $outcome->reason );
    $this->assertSame( [], $http->requests );
  }

  public function testAnEncryptedSessionRecoversInsideItsEncryption (): void {
    $this->start();
    $client = $this->client( true );
    $this->validator->setModes( [ 'M' => 'pending, reply lost' ] );
    $handle = $this->unknown( static fn() => self::write( $client ) )->handle();
    $this->assertSame( ProposalOutcome::ACCEPTED, $client->resolveOutcome( $handle )->status );
    $recoveries = $this->validator->requests( 'RecoverMolecule' );
    $this->assertSame( [ true ], array_column( $recoveries, 'encrypted' ) );
  }

  public function testAnEncryptedMoleculeIsResentEncryptedAndTheOtherSessionKept (): void {
    $this->start();
    $client = $this->client( true );
    $this->validator->setModes( [ 'M' => 'lost before commit' ] );
    $handle = $this->unknown( static fn() => self::write( $client ) )->handle();
    $this->validator->setModes( [] );
    // The client has since moved to another validator, with a session there
    $client->client()->setUri( 'http://127.0.0.1:9/graphql' );
    $authToken = $client->getAuthToken();

    $this->assertTrue( $client->resubmit( $handle )->success() );
    $this->assertSame( [ true, true ], array_column( $this->writes(), 'encrypted' ) );
    $this->assertNotSame( $authToken->getToken(), $this->writes()[ 1 ][ 'token' ], 'a session token stays with its validator' );
    $this->assertSame( [ 'http://127.0.0.1:9/graphql', $authToken, $authToken->getToken(), true ], [ $client->uri(), $client->getAuthToken(), $client->client()->getAuthToken(), $client->client()->canEncrypt() ] );
  }

  public function testHandleAndExceptionHideTheirSecrets (): void {
    $this->start();
    $client = $this->client();
    $this->validator->setModes( [ 'M' => 'accepted, reply lost' ] );
    $e = $this->unknown( static fn() => self::write( $client ) );
    $otsFragment = substr( $e->handle()->molecule()[ 'atoms' ][ 0 ][ 'otsFragment' ], 0, 40 );
    ob_start();
    var_dump( $e, $e->handle() );
    foreach ( [ $e->getMessage(), (string) $e, print_r( $e, true ), print_r( $e->handle(), true ), json_encode( $e->handle() ), ob_get_clean() ] as $text ) {
      $this->assertStringNotContainsString( $e->handle()->recoverySecret(), $text );
      $this->assertStringNotContainsString( $otsFragment, $text );
    }
    // A refusal carries the handle too, and hides it as well
    $other = new KnishIOClient( $this->validator->uri, otsVersion: 1 );
    $other->setSecret( self::secret() );
    $this->validator->setModes( [ 'M' => 'HTTP 403' ] );
    $refusal = $this->refusal( static fn() => self::write( $other, 'two' ) );
    $handle = $refusal->recoveryHandle();
    ob_start();
    var_dump( $refusal );
    foreach ( [ $refusal->getMessage(), (string) $refusal, print_r( $refusal, true ), ob_get_clean() ] as $text ) {
      $this->assertStringNotContainsString( $handle->recoverySecret(), $text );
      $this->assertStringNotContainsString( substr( $handle->molecule()[ 'atoms' ][ 0 ][ 'otsFragment' ], 0, 40 ), $text );
    }
    $this->assertEquals( $e->handle(), RecoveryHandle::fromArray( $e->handle()->toArray() ) );
    $this->assertMatchesRegularExpression( '/^[0-9a-f]{64}$/D', $e->handle()->recoverySecret() );
  }

  public function testTheHandleIsAvailableBeforeSending (): void {
    $http = new RecordingHttpClient( 'http://offline.invalid/graphql', [ '{"data":{"ContinuId":null}}', '{"data":{"ProposeMolecule":{"molecularHash":"' . str_repeat( 'a', 64 ) . '","status":"accepted"}}}' ] );
    $client = new KnishIOClient( 'http://offline.invalid/graphql', $http );
    $client->setSecret( self::secret() );
    $molecule = $client->createMolecule();
    $molecule->initMeta( [ 'k' => 'v' ], 'Test', 'one' );
    $molecule->sign();
    /** @var MutationProposeMolecule $mutation */
    $mutation = $client->createMoleculeMutation( MutationProposeMolecule::class, $molecule );
    $handle = $mutation->recoveryHandle();
    $this->assertTrue( $mutation->execute()->success() );
    $sent = json_decode( (string) $http->requests[ 1 ]->getBody(), true );
    $this->assertSame( [ 'knishioRecovery' => $handle->digest() ], $sent[ 'extensions' ] );
    $this->assertSame( json_encode( $handle->molecule() ), json_encode( $sent[ 'variables' ][ 'molecule' ] ) );
    $this->assertStringNotContainsString( $handle->recoverySecret(), (string) $http->requests[ 1 ]->getBody() );
  }
}
