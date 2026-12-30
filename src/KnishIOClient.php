<?php
/*
                               (
                              (/(
                              (//(
                              (///(
                             (/////(
                             (//////(                          )
                            (////////(                        (/)
                            (////////(                       (///)
                           (//////////(                      (////)
                           (//////////(                     (//////)
                          (////////////(                    (///////)
                         (/////////////(                   (/////////)
                        (//////////////(                  (///////////)
                        (///////////////(                (/////////////)
                       (////////////////(               (//////////////)
                      (((((((((((((((((((              (((((((((((((((
                     (((((((((((((((((((              ((((((((((((((
                     (((((((((((((((((((            ((((((((((((((
                    ((((((((((((((((((((           (((((((((((((
                    ((((((((((((((((((((          ((((((((((((
                    (((((((((((((((((((         ((((((((((((
                    (((((((((((((((((((        ((((((((((
                    ((((((((((((((((((/      (((((((((
                    ((((((((((((((((((     ((((((((
                    (((((((((((((((((    (((((((
                   ((((((((((((((((((  (((((
                   #################  ##
                   ################  #
                  ################# ##
                 %################  ###
                 ###############(   ####
                ###############      ####
               ###############       ######
              %#############(        (#######
             %#############           #########
            ############(              ##########
           ###########                  #############
          #########                      ##############
        %######

        Powered by Knish.IO: Connecting a Decentralized World

Please visit https://github.com/WishKnish/KnishIO-Client-PHP for information.

License: https://github.com/WishKnish/KnishIO-Client-PHP/blob/master/LICENSE
 */

namespace WishKnish\KnishIO\Client;

use Exception;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;
use JsonException;
use SodiumException;
use Throwable;
use WishKnish\KnishIO\Client\Exception\CodeException;
use WishKnish\KnishIO\Client\Exception\CryptoException;
use WishKnish\KnishIO\Client\Exception\InvalidRequestException;
use WishKnish\KnishIO\Client\Exception\InvalidResponseException;
use WishKnish\KnishIO\Client\Exception\StackableUnitAmountException;
use WishKnish\KnishIO\Client\Exception\StackableUnitDecimalsException;
use WishKnish\KnishIO\Client\Exception\TransferAmountException;
use WishKnish\KnishIO\Client\Exception\TransferBundleException;
use WishKnish\KnishIO\Client\Exception\TransferWalletException;
use WishKnish\KnishIO\Client\Exception\UnauthenticatedException;
use WishKnish\KnishIO\Client\Exception\UnknownOutcomeException;
use WishKnish\KnishIO\Client\Exception\WalletBatchException;
use WishKnish\KnishIO\Client\Exception\WalletShadowException;
use WishKnish\KnishIO\Client\Exception\WalletSignatureException;
use WishKnish\KnishIO\Client\HttpClient\HttpClient;
use WishKnish\KnishIO\Client\HttpClient\HttpClientInterface;
use WishKnish\KnishIO\Client\Storage\MemorySecretStorageProvider;
use WishKnish\KnishIO\Client\Storage\SecretStorageProvider;
use WishKnish\KnishIO\Client\Storage\StorageOptions;
use WishKnish\KnishIO\Client\Libraries\Amount;
use WishKnish\KnishIO\Client\Libraries\Crypto;
use WishKnish\KnishIO\Client\Mutation\MutationActiveSession;
use WishKnish\KnishIO\Client\Mutation\MutationClaimShadowWallet;
use WishKnish\KnishIO\Client\Mutation\MutationCreateIdentifier;
use WishKnish\KnishIO\Client\Mutation\MutationCreateMeta;
use WishKnish\KnishIO\Client\Mutation\MutationCreateRule;
use WishKnish\KnishIO\Client\Mutation\MutationCreateToken;
use WishKnish\KnishIO\Client\Mutation\MutationCreateWallet;
use WishKnish\KnishIO\Client\Mutation\MutationDepositBufferToken;
use WishKnish\KnishIO\Client\Mutation\MutationLinkIdentifier;
use WishKnish\KnishIO\Client\Mutation\MutationProposeMolecule;
use WishKnish\KnishIO\Client\Mutation\MutationProposeMoleculeStructure;
use WishKnish\KnishIO\Client\Mutation\MutationRecoverMolecule;
use WishKnish\KnishIO\Client\Mutation\MutationRequestAuthorization;
use WishKnish\KnishIO\Client\Mutation\MutationRequestAuthorizationGuest;
use WishKnish\KnishIO\Client\Mutation\MutationRequestTokens;
use WishKnish\KnishIO\Client\Mutation\MutationTransferTokens;
use WishKnish\KnishIO\Client\Mutation\MutationWithdrawBufferToken;
use WishKnish\KnishIO\Client\Query\Query;
use WishKnish\KnishIO\Client\Query\QueryActiveSession;
use WishKnish\KnishIO\Client\Query\QueryAtom;
use WishKnish\KnishIO\Client\Query\QueryBalance;
use WishKnish\KnishIO\Client\Query\QueryBatch;
use WishKnish\KnishIO\Client\Query\QueryBatchHistory;
use WishKnish\KnishIO\Client\Query\QueryContinuId;
use WishKnish\KnishIO\Client\Query\QueryPolicy;
use WishKnish\KnishIO\Client\Query\QueryMetaType;
use WishKnish\KnishIO\Client\Query\QueryMetaTypeViaAtom;
use WishKnish\KnishIO\Client\Query\QueryMoleculeStatus;
use WishKnish\KnishIO\Client\Query\QueryToken;
use WishKnish\KnishIO\Client\Query\QueryWalletBundle;
use WishKnish\KnishIO\Client\Query\QueryWalletList;
use WishKnish\KnishIO\Client\Recovery\ProposalOutcome;
use WishKnish\KnishIO\Client\Recovery\RecoveryHandle;
use WishKnish\KnishIO\Client\Recovery\SignedProposals;
use WishKnish\KnishIO\Client\Response\Response;
use WishKnish\KnishIO\Client\Response\ResponseMolecule;
use WishKnish\KnishIO\Client\Response\ResponseRequestAuthorization;
use WishKnish\KnishIO\Client\Response\ResponseWalletList;

/**
 * Class KnishIO
 * @package WishKnish\KnishIO\Client
 */
class KnishIOClient {

  /**
   * @var HttpClient
   */
  private HttpClient $client;

  /**
   * @var string|null
   */
  private ?string $secret;

  /**
   * @var string|null
   */
  private ?string $bundle;

  /**
   * @var Wallet|null
   */
  private ?Wallet $remainderWallet;

  /**
   * @var SecretStorageProvider|null
   */
  private ?SecretStorageProvider $secretStorage = null;

  /**
   * @var MutationProposeMolecule|null The last mutation with a molecule this client built
   */
  private ?MutationProposeMolecule $lastMoleculeQuery = null;

  /**
   * @var Molecule|null The last molecule this client built
   */
  private ?Molecule $lastBuiltMolecule = null;

  /**
   * @var string|null
   */
  private ?string $cellSlug = null;
  /**
   * @var int
   */
  public int $mlKemParameterSet = 1024;

  /**
   * @var int OTS version of the keys this client creates from its secret: 2 (default) or 1
   */
  public int $otsVersion = 2;

  /**
   * @var string|null Lowercase hex SHA-256 of the validator's ML-KEM public key, or null for no pin
   */
  private ?string $validatorKeyFingerprint = null;


  /**
   * @var int
   */
  private int $serverSdkVersion;

  /**
   * @var array
   */
  private array $uris = [];

  /**
   * @var AuthToken|null
   */
  private ?AuthToken $authToken;

  /**
   * @var bool
   */
  private bool $encrypt = false;


  /**
   * KnishIOClient constructor.
   *
   * @param string|array $uri
   * @param HttpClientInterface|null $client
   * @param int $serverSdkVersion
   * @param int $mlKemParameterSet
   * @param SecretStorageProvider|null $secretStorage
   * @param int $otsVersion
   * @param bool $insecureTls Skip TLS certificate verification for the default HTTP client (for a
   *   node with a self-signed certificate). Ignored when `$client` is given.
   * @param string|null $validatorKeyFingerprint Pinned SHA-256 (64 hex characters) of the
   *   validator's ML-KEM public key; a sign-in whose key does not match is refused.
   */
  public function __construct ( string|array $uri, ?HttpClientInterface $client = null, int $serverSdkVersion = 3, int $mlKemParameterSet = 1024, ?SecretStorageProvider $secretStorage = null, int $otsVersion = 2, bool $insecureTls = false, ?string $validatorKeyFingerprint = null ) {
    $this->initialize( $uri, $client, $serverSdkVersion, $mlKemParameterSet, $secretStorage, $otsVersion, $insecureTls, $validatorKeyFingerprint );
  }

  /**
   * @param string|array $uri
   * @param HttpClientInterface|null $client
   * @param int $serverSdkVersion
   * @param int $mlKemParameterSet
   * @param SecretStorageProvider|null $secretStorage
   * @param int $otsVersion
   * @param bool $insecureTls Skip TLS certificate verification for the default HTTP client. Ignored
   *   when `$client` is given.
   * @param string|null $validatorKeyFingerprint Pinned SHA-256 (64 hex characters) of the
   *   validator's ML-KEM public key, or null for no pin.
   *
   * @return void
   */
  public function initialize ( string|array $uri, ?HttpClientInterface $client = null, int $serverSdkVersion = 3, int $mlKemParameterSet = 1024, ?SecretStorageProvider $secretStorage = null, int $otsVersion = 2, bool $insecureTls = false, ?string $validatorKeyFingerprint = null ): void {
    $this->reset();

    // Init uris
    $this->uris = is_array( $uri ) ? $uri : [ $uri ];

    $this->client = $client ?? new HttpClient( $this->getRandomUri(), $insecureTls ? [ RequestOptions::VERIFY => false ] : [] );
    $this->serverSdkVersion = $serverSdkVersion;
    $this->setMlKemParameterSet( $mlKemParameterSet );
    $this->setOtsVersion( $otsVersion );
    $this->setValidatorKeyFingerprint( $validatorKeyFingerprint );
    $this->secretStorage = $secretStorage;
  }

  /**
   * @param bool $encrypt
   *
   * @return bool
   */
  public function switchEncryption ( bool $encrypt = false ): bool {
    if ( $this->encrypt === $encrypt ) {
       return false;
    }

    // Set encryption
    $this->encrypt = $encrypt;
    $this->client()->setEncryption( $encrypt );

    return true;
  }
  public function getMlKemParameterSet (): int {
    return $this->mlKemParameterSet ?? 1024;
  }

  public function setMlKemParameterSet ( int $parameterSet ): self {
    if ( !in_array( $parameterSet, [ 1024, 768 ], true ) ) {
      throw new CryptoException( "KnishIO: unsupported ML-KEM parameter set {$parameterSet}; expected 1024 or 768." );
    }
    $this->mlKemParameterSet = $parameterSet;
    return $this;
  }

  /**
   * @return string|null Lowercase hex SHA-256 of the pinned validator ML-KEM key, or null
   */
  public function getValidatorKeyFingerprint (): ?string {
    return $this->validatorKeyFingerprint;
  }

  /**
   * Pins the validator's ML-KEM public key by its SHA-256 fingerprint (64 hex characters, either
   * case); null removes the pin.
   *
   * @param string|null $fingerprint
   *
   * @return self
   * @throws CryptoException
   */
  public function setValidatorKeyFingerprint ( ?string $fingerprint ): self {
    if ( $fingerprint !== null && !preg_match( '/^[0-9a-fA-F]{64}$/D', $fingerprint ) ) {
      throw new CryptoException( 'validatorKeyFingerprint must be 64 hex characters' );
    }
    $this->validatorKeyFingerprint = $fingerprint === null ? null : strtolower( $fingerprint );
    return $this;
  }

  /**
   * Refuses a validator ML-KEM key (base64) that does not match the pinned fingerprint.
   *
   * @param string $pubkey
   *
   * @throws CryptoException
   */
  private function checkValidatorKey ( string $pubkey ): void {
    if ( $this->validatorKeyFingerprint === null ) {
      return;
    }
    if ( $pubkey === '' ) {
      throw new CryptoException( 'Validator sent no ML-KEM key; a fingerprint is pinned' );
    }
    $raw = base64_decode( $pubkey, true );
    if ( $raw === false || !hash_equals( $this->validatorKeyFingerprint, hash( 'sha256', $raw ) ) ) {
      throw new CryptoException( 'Validator ML-KEM key does not match the pinned fingerprint' );
    }
  }

  /**
   * OTS version of the keys this client creates from its secret (2 default, or 1)
   *
   * @return int
   */
  public function getOtsVersion (): int {
    return $this->otsVersion ?? 2;
  }

  /**
   * Sets the OTS version of the keys this client creates from its secret. Wallets the ledger
   * returns keep the version their address was derived at.
   *
   * @param int $otsVersion 1 or 2
   *
   * @return self
   */
  public function setOtsVersion ( int $otsVersion ): self {
    $this->otsVersion = Wallet::checkedOtsVersion( $otsVersion );
    return $this;
  }

  /**
   * Sets the OTS version of one of this client's own wallets returned by the ledger, from the
   * address it was derived at; the client's version when the wallet has no position or address.
   *
   * @param Wallet $wallet
   *
   * @return Wallet
   * @throws Exception
   */
  private function bindOwnWalletOtsVersion ( Wallet $wallet ): Wallet {
    if ( !$wallet->position || !$wallet->address ) {
      return $wallet->setOtsVersion( $this->getOtsVersion() );
    }
    $otsVersion = Wallet::detectOtsVersion( $this->getSecret(), $wallet->token, $wallet->position, $wallet->address, $this->getOtsVersion() );
    if ( $otsVersion === null ) {
      throw new WalletSignatureException( "KnishIO: wallet {$wallet->address} is not derived from this secret at position {$wallet->position} under OTS version 1 or 2." );
    }
    return $wallet->setOtsVersion( $otsVersion );
  }

  /**
   * Get random uri from specified $this->uris
   *
   * @return string
   * @throws CryptoException
   */
  public function getRandomUri (): string {
    try {
      return $this->uris[ random_int( 0, count( $this->uris ) - 1 ) ];
    }
    catch ( Exception $e ) {
      throw new CryptoException( $e->getMessage(), $e->getCode(), $e );
    }
  }

  /**
   * Reset common properties
   */
  public function reset (): void {
    $this->secret = null;
    $this->bundle = null;
    $this->secretStorage = null;
    $this->remainderWallet = null;
  }

  /**
   * @return string|null
   */
  public function cellSlug (): ?string {
    return $this->cellSlug;
  }

  /**
   * @param string|null $cellSlug
   */
  public function setCellSlug ( ?string $cellSlug ): void {
    $this->cellSlug = $cellSlug;
  }

  /**
   * @return string
   */
  public function uri (): string {
    return $this->client->getUri();
  }

  /**
   * @return HttpClient
   * @todo rename to HttpClient!
   */
  public function client (): HttpClient {
    return $this->client;
  }

  /**
   * Has a secret?
   */
  public function hasSecret (): bool {
    return (bool) $this->secret || ( $this->secretStorage !== null && (bool) $this->bundle );
  }

  /**
   * @param string $secret
   *
   * @return void
   */
  public function setSecret ( string $secret ): void {
    $this->secret = $secret;
    $this->bundle = Crypto::generateBundleHash( $secret );

    if ( $this->secretStorage === null ) {
      $memStorage = new MemorySecretStorageProvider();
      $memStorage->storeSecret( $this->bundle, $secret );
      $this->secretStorage = $memStorage;
    } else {
      $this->secretStorage->storeSecret( $this->bundle, $secret );
    }
  }

  /**
   * @param SecretStorageProvider $storage
   * @param string|null $bundleHash
   * @return self
   */
  public function setSecretStorage ( SecretStorageProvider $storage, ?string $bundleHash = null ): self {
    $this->secretStorage = $storage;
    if ( $bundleHash !== null ) {
      $this->bundle = $bundleHash;
    }
    return $this;
  }

  /**
   * @return SecretStorageProvider|null
   */
  public function getSecretStorage (): ?SecretStorageProvider {
    return $this->secretStorage;
  }

  /**
   * Retrieve secret from cleartext memory or storage provider
   *
   * @param StorageOptions|null $options
   * @return string|null
   */
  public function retrieveSecret ( ?StorageOptions $options = null ): ?string {
    if ( $this->secret !== null ) {
      return $this->secret;
    }
    if ( $this->secretStorage !== null && $this->bundle ) {
      return $this->secretStorage->retrieveSecret( $this->bundle, $options ?? new StorageOptions() );
    }
    return null;
  }

  /**
   * The session secret: the cleartext one, or the one the secret storage provider holds for the
   * session bundle (not cached in cleartext).
   *
   * @return string|null
   */
  public function getSecret (): ?string {
    $secret = $this->retrieveSecret();

    if ( !$secret ) {
      throw new UnauthenticatedException( 'KnishIOClient::getSecret - Expected ' . static::class . '::authentication call before.' );
    }

    return $secret;
  }

  /**
   * Returns the bundle hash for this session
   *
   * @returns {string}
   */
  public function getBundle (): ?string {
    if ( !$this->bundle ) {
      throw new UnauthenticatedException( 'KnishIOClient::getBundle() - Unable to find a stored bundle!' );
    }
    return $this->bundle;
  }

  /**
   * Returns whether a bundle hash is being stored for this session.
   * Cross-SDK parity with the JS client's hasBundle() (KnishIOClient.js).
   */
  public function hasBundle (): bool {
    return (bool) $this->bundle;
  }

  /**
   * @return Wallet|null
   */
  public function getRemainderWallet (): ?Wallet {
    return $this->remainderWallet;
  }

  /**
   * @param string|null $secret
   * @param Wallet|null $sourceWallet
   * @param Wallet|null $remainderWallet
   *
   * @return Molecule
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function createMolecule ( ?string $secret = null, ?Wallet $sourceWallet = null, ?Wallet $remainderWallet = null ): Molecule {

    // The cleartext secret, or the one held by the secret storage provider
    $secret = $secret ?: $this->getSecret();

    // Get source wallet from the last accepted molecule, else by ContinuID query
    $sourceWallet ??= $this->acceptedRemainderWallet() ?? $this->getSourceWallet();

    // A position that signed a molecule never signs another one, whatever became of the first
    SignedProposals::claim( Crypto::generateBundleHash( $secret ), $sourceWallet->position );

    // The remainder below is not on the ledger until its own molecule is accepted
    $this->lastMoleculeQuery = null;

    // Remainder wallet: never below the client's OTS version, so a client set to v2 moves the
    // identity's ContinuID head to v2
    $this->remainderWallet = $remainderWallet ?: Wallet::create( $secret, 'USER', $sourceWallet->batchId, $sourceWallet->characters, $this->getMlKemParameterSet(), max( $sourceWallet->otsVersion, $this->getOtsVersion() ) );

    $molecule = new Molecule( $secret, $sourceWallet, $this->remainderWallet, $this->cellSlug, version: (string) $this->getServerSdkVersion(), mlKemParameterSet: $this->getMlKemParameterSet(), minOtsVersion: $this->getOtsVersion() );
    $molecule->signFor( $this->client );
    if ( $this->bundle ) {
      $molecule->bundle = $this->bundle;
    }

    $this->lastBuiltMolecule = $molecule;
    return $molecule;
  }

  /**
   * The ContinuID head as this client's last molecule left it, or null when the ledger has to be
   * asked: the molecule was not accepted, did not move the head, was built by the caller, belongs to
   * another identity, or was not the last one sent.
   *
   * @return Wallet|null
   */
  private function acceptedRemainderWallet (): ?Wallet {
    $query = $this->lastMoleculeQuery;
    $response = $query?->response();
    if ( !$response instanceof ResponseMolecule || !$response->success() || $this->client->lastProposal() !== $query ) {
      return null;
    }
    $wallet = $this->remainderWallet;
    $headPositions = array_column( $query->molecule()->getIsotopes( 'I' ), 'position' );
    return $wallet?->token === 'USER' && $wallet->bundle === $this->bundle && in_array( $wallet->position, $headPositions, true ) ? $wallet : null;
  }

  /**
   * @param string $class
   *
   * @return Query
   */
  public function createQuery ( string $class ): Query {
    return new $class( $this->client );
  }

  /**
   * @param string $class
   * @param Molecule|null $molecule
   *
   * @return MutationProposeMolecule
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function createMoleculeMutation ( string $class, ?Molecule $molecule = null ): MutationProposeMolecule {

    // Init molecule
    $molecule = $molecule ?: $this->createMolecule();
    SignedProposals::claim( Crypto::generateBundleHash( $molecule->secret() ), ( $molecule->atoms[ 0 ] ?? $molecule->sourceWallet() )?->position, $molecule->molecularHash );

    // Create base query
    $query = new $class ( $this->client, $molecule );

    // Only instances of MutationProposeMolecule supported
    if ( !$query instanceof MutationProposeMolecule ) {
      throw new CodeException( static::class . '::createMoleculeMutation - required class instance of MutationProposeMolecule.' );
    }

    // Save the last molecule query
    $this->lastMoleculeQuery = $molecule === $this->lastBuiltMolecule ? $query : null;

    return $query;
  }

  /**
   * @param string $tokenSlug
   * @param string|null $bundleHash
   * @param string $type
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   */
  public function queryBalance ( string $tokenSlug, ?string $bundleHash = null, string $type = 'regular' ): Response {

    // Create a query
    /** @var QueryBalance $query */
    $query = $this->createQuery( QueryBalance::class );

    // Execute the query
    return $query->execute( [
      'bundleHash' => $bundleHash ?: $this->getBundle(),
      'token' => $tokenSlug,
      'type' => $type
    ] );
  }

  /**
   * @param string $tokenSlug
   * @param int|float|string $amount
   * @param string $type
   *
   * @return Wallet
   * @throws GuzzleException
   * @throws JsonException
   */
  public function querySourceWallet ( string $tokenSlug, int|float|string $amount, string $type = 'regular' ): Wallet {

    $amount = Amount::credit( $amount );

    // Get a from wallet
    /** @var Wallet|null $fromWallet */
    $fromWallet = $this->queryBalance( $tokenSlug, $this->getBundle(), $type )
      ->payload();

    // Check source wallet balance
    if ( !$fromWallet || !$fromWallet->hasEnoughBalance( $amount ) ) {
      throw new TransferAmountException( 'The transfer amount cannot be greater than the sender\'s balance.' );
    }

    // Check shadow wallet
    if ( !$fromWallet->position || !$fromWallet->address ) {
      throw new WalletShadowException( 'Source wallet can not be a shadow wallet.' );
    }

    return $this->bindOwnWalletOtsVersion( $fromWallet );
  }

  /**
   * @param array|string $metaType
   * @param array|string|null $metaId
   * @param array|string|null $key
   * @param array|string|null $value
   * @param bool $latest
   * @param array|null $fields
   * @param bool $throughAtom
   * @param array|null $keys
   * @param array|null $values
   * @param array|null $atomValues
   *
   * @return array|null
   * @throws GuzzleException
   * @throws JsonException
   */
  public function queryMeta ( array|string $metaType, array|string|null $metaId = null, array|string|null $key = null, array|string|null $value = null, bool $latest = false, ?array $fields = null, bool $throughAtom = true, ?array $keys = null, ?array $values = null, ?array $atomValues = null ): ?array {

    if ( $throughAtom ) {
      // Use QueryMetaTypeViaAtom (matching JS and Python SDKs default behavior)
      /** @var QueryMetaTypeViaAtom $query */
      $query = $this->createQuery( QueryMetaTypeViaAtom::class );
      $variables = QueryMetaTypeViaAtom::createVariables( $metaType, $metaId, $key, $value, $atomValues, $latest, null, null, null, $this->cellSlug );
    } else {
      // Use QueryMetaType
      /** @var QueryMetaType $query */
      $query = $this->createQuery( QueryMetaType::class );
      $variables = QueryMetaType::createVariables( $metaType, $metaId, $key, $value, $latest, $this->cellSlug );
    }

    // Execute the query
    return $query->execute( $variables, $fields )
      ->payload();
  }

  /**
   * @param string $batchId
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   */
  public function queryBatch ( string $batchId ): Response {

    // Execute the query
    return $this->createQuery( QueryBatch::class )
      ->execute( [
        'batchId' => $batchId
      ] );
  }

  /**
   * Query batch history with cascading meta instances
   *
   * @param string $batchId
   *
   * @return Response
   * @throws GuzzleException|JsonException
   */
  public function queryBatchHistory(string $batchId): Response {
    return $this->createQuery(QueryBatchHistory::class)
      ->execute(['batchId' => $batchId]);
  }

  /**
   * Query atoms with comprehensive filtering
   *
   * @param array $params - Can include:
   *   - molecularHashes, molecularHash, bundleHashes, bundleHash
   *   - positions, position, walletAddresses, walletAddress  
   *   - isotopes, isotope, tokenSlugs, tokenSlug
   *   - cellSlugs, cellSlug, batchIds, batchId
   *   - values, value, metaTypes, metaType
   *   - metaIds, metaId, indexes, index
   *   - filter, latest, queryArgs
   *
   * @return Response
   * @throws GuzzleException|JsonException
   */
  public function queryAtom(array $params = []): Response {
    return $this->createQuery(QueryAtom::class)
      ->execute(QueryAtom::createVariables($params));
  }

  /**
   * Query policy for a given metaType and metaId
   *
   * @param string $metaType
   * @param string $metaId
   *
   * @return Response
   * @throws GuzzleException|JsonException
   */
  public function queryPolicy(string $metaType, string $metaId): Response {
    return $this->createQuery(QueryPolicy::class)
      ->execute([
        'metaType' => $metaType,
        'metaId' => $metaId
      ]);
  }

  /**
   * @param string $tokenSlug
   *
   * @return Response
   * @throws GuzzleException|Exception
   */
  public function createWallet ( string $tokenSlug ): Response {
    $newWallet = new Wallet( $this->getSecret(), $tokenSlug, mlKemParameterSet: $this->getMlKemParameterSet(), otsVersion: $this->getOtsVersion() );

    /**
     * @var MutationCreateWallet $query
     */
    $query = $this->createMoleculeMutation( MutationCreateWallet::class );
    $query->fillMolecule( $newWallet );

    // Execute the query
    return $query->execute();
  }

  /**
   * Queries the ledger to retrieve a list of active sessions for the given MetaType
   *
   * @param string $bundleHash
   * @param string $metaType
   * @param string $metaId
   *
   * @return Response {Promise<*>}
   * @throws GuzzleException
   * @throws JsonException
   */
  public function queryActiveSession ( string $bundleHash, string $metaType, string $metaId ): Response {

    // Execute the query
    return $this->createQuery( QueryActiveSession::class )
      ->execute( [
        'bundleHash' => $bundleHash,
        'metaType' => $metaType,
        'metaId' => $metaId
      ] );
  }

  /**
   * Builds and executes a molecule to declare an active session for the given MetaType
   *
   * @param string $bundle
   * @param string $metaType
   * @param string $metaId
   * @param string $ipAddress
   * @param string $browser
   * @param string $osCpu
   * @param string $resolution
   * @param string $timeZone
   * @param array $json
   *
   * @return Response {Promise<void>}
   * @throws GuzzleException
   * @throws JsonException
   */
  public function activeSession ( string $bundle, string $metaType, string $metaId, string $ipAddress, string $browser, string $osCpu, string $resolution, string $timeZone, array $json = [] ): Response {

    // Execute the query
    return $this->createQuery( MutationActiveSession::class )
      ->execute( [
        'bundleHash' => $bundle,
        'metaType' => $metaType,
        'metaId' => $metaId,
        'ipAddress' => $ipAddress,
        'browser' => $browser,
        'osCpu' => $osCpu,
        'resolution' => $resolution,
        'timeZone' => $timeZone,
        'json' => json_encode( $json )
      ] );
  }

  /**
   *
   * @param string $bundleHash
   * @param string $metaType
   * @param string $metaId
   * @param string $ipAddress
   * @param string $browser
   * @param string $osCpu
   * @param string $resolution
   * @param string $timeZone
   * @param array $countBy
   * @param string $interval
   *
   * @return Response {Promise<*>}
   * @throws GuzzleException
   * @throws JsonException
   */

  /**
   * @param string $tokenSlug
   * @param int|float|string $amount a whole number; pass a string or an int above 2^53 - 1
   * @param array $meta
   * @param string|null $batchId
   * @param array<string|array|TokenUnit> $units unit ids, [id, name, metas] triples or TokenUnits
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function createToken ( string $tokenSlug, int|float|string $amount, array $meta = [], ?string $batchId = null, array $units = [] ): Response {

    $amount = Amount::exact( $amount );
    $fungibility = array_get( $meta, 'fungibility' );

    // For stackable token - create a batch ID
    if ( $fungibility === 'stackable' ) {
      $batchId = $batchId ?? Crypto::generateBatchId();
    }

    // Special logic for token unit initialization (nonfungible || stackable)
    if ( in_array( $fungibility, [ 'nonfungible', 'stackable' ] ) && count( $units ) > 0 ) {

      if ( array_key_exists( 'decimals', $meta ) && $meta[ 'decimals' ] > 0 ) {
        throw new StackableUnitDecimalsException();
      }

      if ( $amount > 0 ) {
        throw new StackableUnitAmountException();
      }

      $amount = count( $units );

      // Units are sent as [id, name, metas] triples: a bare id becomes [id, id, {}]
      $tokenUnits = array_map( static fn( mixed $unit ): TokenUnit => match ( true ) {
        $unit instanceof TokenUnit => $unit,
        is_array( $unit ) => TokenUnit::create( $unit[ 0 ] ?? null, $unit[ 1 ] ?? $unit[ 0 ] ?? null, $unit[ 2 ] ?? [] ),
        default => TokenUnit::create( $unit, $unit, [] ),
      }, $units );

      // Set custom default metadata
      $meta = array_merge( $meta, [
        'splittable' => 1,
        'decimals' => 0,
        'tokenUnits' => TokenUnit::encodeList( $tokenUnits )
      ] );
    }

    // Set default decimals value
    if ( !array_has( $meta, 'decimals' ) ) {
      $meta[ 'decimals' ] = 0;
    }

    // Recipient wallet
    $recipientWallet = new Wallet( $this->getSecret(), $tokenSlug, null, $batchId, mlKemParameterSet: $this->getMlKemParameterSet(), otsVersion: $this->getOtsVersion() );

    // Create a query
    /** @var MutationCreateToken $query */
    $query = $this->createMoleculeMutation( MutationCreateToken::class );

    // Init a molecule
    $query->fillMolecule( $recipientWallet, $amount, $meta );

    // Return a query execution result
    return $query->execute();
  }

  /**
   * @param string $metaType
   * @param string $metaId
   * @param array $metadata
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function createMeta ( string $metaType, string $metaId, array $metadata = [] ): Response {

    // Create a custom molecule
    $molecule = $this->createMolecule( $this->getSecret(), $this->getSourceWallet() );

    // Create & execute a query
    /** @var MutationCreateMeta $query */
    $query = $this->createMoleculeMutation( MutationCreateMeta::class, $molecule );

    // Init a molecule
    $query->fillMolecule( $metaType, $metaId, $metadata );

    // Execute a query
    return $query->execute();
  }

  /**
   * @param string $type
   * @param string $contact
   * @param string $code
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function createIdentifier ( string $type, string $contact, string $code ): Response {

    // Create & execute a query
    /** @var MutationCreateIdentifier $query */
    $query = $this->createMoleculeMutation( MutationCreateIdentifier::class );

    // Init a molecule
    $query->fillMolecule( $type, $contact, $code );

    // Execute a query
    return $query->execute();
  }

  /**
   * @param string $metaType
   * @param string $metaId
   * @param array $policy
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function createPolicy( string $metaType, string $metaId, array $policy = [] ): Response {

    // Create a molecule
    $molecule = $this->createMolecule();
    $molecule->addPolicyAtom( $metaType, $metaId, [], $policy );
    $molecule->addContinuIdAtom();
    $molecule->signChecked();

    // Create & execute a mutation
    $query = $this->createMoleculeMutation( MutationProposeMolecule::class, $molecule );
    return $query->execute();
  }

  /**
   * Create a rule for a given metaType and metaId
   *
   * @param string $metaType
   * @param string $metaId
   * @param array $rule
   * @param array $policy
   *
   * @return Response
   * @throws GuzzleException|JsonException|SodiumException
   */
  public function createRule(string $metaType, string $metaId, array $rule, array $policy = []): Response {
    /**
     * @var MutationCreateRule $query
     */
    $query = $this->createMoleculeMutation(MutationCreateRule::class);
    $query->fillMolecule($metaType, $metaId, $rule, $policy);
    
    return $query->execute();
  }

  /**
   * Link an identifier to a wallet bundle
   *
   * @param string $bundle
   * @param string $type
   * @param string $content
   *
   * @return Response
   * @throws GuzzleException|JsonException
   */
  public function linkIdentifier(string $bundle, string $type, string $content): Response {
    return $this->createQuery(MutationLinkIdentifier::class)
      ->execute([
        'bundle' => $bundle,
        'type' => $type,
        'content' => $content
      ]);
  }

  /**
   * @param string|null $bundleHash
   * @param string|null $tokenSlug
   *
   * @return array|null
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function queryWallets ( ?string $bundleHash = null, ?string $tokenSlug = null ): ?array {

    /**
     * @var QueryWalletList $query
     */
    $query = $this->createQuery( QueryWalletList::class );

    /**
     * @var ResponseWalletList $response
     */
    $response = $query->execute( [
      'bundleHash' => $bundleHash ?: $this->getBundle(),
      'tokenSlug' => $tokenSlug,
    ] );

    return $response->getWallets();
  }


  /**
   * @param string|null $bundleHash
   * @param string|null $key
   * @param string|null $value
   * @param bool $latest
   * @param array|null $fields
   *
   * @return Response
   * @throws GuzzleException|JsonException
   */
  public function queryBundle ( ?string $bundleHash = null, ?array $fields = null ): Response {
    /**
     * Create a query
     *
     * @var QueryWalletBundle $query
     */
    $query = $this->createQuery( QueryWalletBundle::class );

    // Execute the query
    return $query->execute( [ 'bundleHashes' => [ $bundleHash ] ], $fields );
  }

  /**
   * @param string $tokenSlug
   * @param int|float|string $amount a whole number; pass a string or an int above 2^53 - 1
   * @param string|null $recipientBundle
   * @param array $meta
   * @param string|null $batchId
   * @param array $units
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function requestTokens ( string $tokenSlug, int|float|string $amount, ?string $recipientBundle = null, array $meta = [], ?string $batchId = null, array $units = [] ): Response {

    $amount = Amount::exact( $amount );

    // No bundle? Use our own
    $recipientBundle = $recipientBundle ?? $this->getBundle();

    // Check recipient bundle
    if ( !Crypto::isBundleHash( $recipientBundle ) ) {
      throw new TransferBundleException();
    }

    // Get a token & init is Stackable flag for batch ID initialization
    $tokenResponse = $this->createQuery( QueryToken::class )
      ->execute( [ 'slug' => $tokenSlug ] );
    $isStackable = array_get( $tokenResponse->data(), '0.fungibility' ) === 'stackable';

    // NON-stackable tokens & batch ID is NOT NULL - error
    if ( !$isStackable && $batchId !== null ) {
      throw new WalletBatchException( 'Expected Batch ID = null for non-stackable tokens.' );
    }
    // Stackable tokens & batch ID is NULL - generate new one
    if ( $isStackable && $batchId === null ) {
      $batchId = Crypto::generateBatchId();
    }

    // Are we requesting units rather than amounts?
    if ( count( $units ) > 0 ) {

      // Can't specify units and amount simultaneously
      if ( $amount > 0 ) {
        throw new StackableUnitAmountException();
      }

      // Amount will equal number of units being requested
      $amount = count( $units );

      // Specify specific units to request
      $meta[ 'tokenUnits' ] = json_encode( $units, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
    }

    // Create a query
    /** @var MutationRequestTokens $query */
    $query = $this->createMoleculeMutation( MutationRequestTokens::class );

    // Init a molecule
    $query->fillMolecule( $tokenSlug, $amount, $recipientBundle, $meta, $batchId );

    // Return a query execution result
    return $query->execute();
  }

  /**
   * Claim a shadow wallet
   *
   * @param string $tokenSlug
   * @param string|null $batchId
   * @param $molecule
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function claimShadowWallet ( string $tokenSlug, ?string $batchId = null, $molecule = null ): Response {

    // No batch ID given: claim the first shadow wallet held for the token
    if ( $batchId === null ) {
      $shadowWallets = array_values( array_filter(
        $this->queryWallets( null, $tokenSlug ) ?? [],
        static fn( Wallet $wallet ) => $wallet->isShadow()
      ) );
      if ( !$shadowWallets ) {
        throw new WalletShadowException( 'KnishIOClient::claimShadowWallet() - No shadow wallets found for token ' . $tokenSlug );
      }
      $batchId = $shadowWallets[ 0 ]->batchId;
    }

    /**
     * Create a query
     * @var MutationClaimShadowWallet $query
     */
    $query = $this->createMoleculeMutation( MutationClaimShadowWallet::class, $molecule );
    $query->fillMolecule( $tokenSlug, $batchId, $this->getOtsVersion() );

    // Return a response
    return $query->execute();
  }

  /**
   * @param string $tokenSlug
   *
   * @return array
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function claimShadowWallets ( string $tokenSlug ): array {

    // Get shadow wallet list
    $wallets = $this->queryWallets( null, $tokenSlug );

    // Check shadow wallets
    $shadowWallets = [];
    foreach ( $wallets as $wallet ) {
      if ( $wallet->isShadow() ) {
        $shadowWallets[] = $wallet;
      }
    }
    if ( !$shadowWallets ) {
      throw new WalletShadowException();
    }

    // Claim shadow wallet list
    $responses = [];
    foreach ( $shadowWallets as $shadowWallet ) {
      $responses[] = $this->claimShadowWallet( $tokenSlug, $shadowWallet->batchId );
    }
    return $responses;
  }

  /**
   * @param string $bundleHash
   * @param string $tokenSlug
   * @param int|float|string $amount a whole number; pass a string or an int above 2^53 - 1
   * @param string|null $batchId
   * @param array $units
   * @param Wallet|null $sourceWallet
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function transferToken ( string $bundleHash, string $tokenSlug, int|float|string $amount = 0, ?string $batchId = null, array $units = [], ?Wallet $sourceWallet = null ): Response {

    $amount = Amount::credit( $amount );

    // Check bundle hash is secret has passed
    if ( !Crypto::isBundleHash( $bundleHash ) ) {
      throw new TransferBundleException();
    }

    // Calculate amount & set meta key
    if ( count( $units ) > 0 ) {

      // Can't move stackable units AND provide amount
      if ( $amount > 0 ) {
        throw new StackableUnitAmountException();
      }

      $amount = count( $units );
    }

    // Get a from wallet
    /** @var Wallet|null $fromWallet */
    $fromWallet = $sourceWallet ?? $this->querySourceWallet( $tokenSlug, $amount );

    // Create a recipient wallet
    $recipientWallet = Wallet::create( $bundleHash, $tokenSlug, mlKemParameterSet: $this->getMlKemParameterSet() );

    // Compute the batch ID for the recipient (typically used by stackable tokens)
    if ( $batchId !== null ) {
      $recipientWallet->batchId = $batchId;
    }
    else {
      $recipientWallet->initBatchId( $fromWallet );
    }

    // Remainder wallet
    $remainderWallet = $fromWallet->createRemainder( $this->getSecret(), $this->getOtsVersion() );

    $fromWallet->splitUnits( $units, $remainderWallet, $recipientWallet );

    // Create a molecule with custom source wallet
    $molecule = $this->createMolecule( null, $fromWallet, $remainderWallet );

    // Create a query
    /** @var MutationTransferTokens $query */
    $query = $this->createMoleculeMutation( MutationTransferTokens::class, $molecule );

    // Init a molecule
    $query->fillMolecule( $recipientWallet, $amount );

    // Execute a query
    return $query->execute();
  }

  /**
   * Fund N recipients from a single source in ONE molecule (multi-recipient sibling of
   * transferToken). Each recipient gets its own subset of stackable units (or a fungible amount);
   * a remainder returns the rest to the sender. Conserves: -balance + Σamounts + (balance-Σ) = 0.
   *
   * @param string $tokenSlug
   * @param array $recipients  each: ['bundleHash'=>string, 'units'=>string[], 'amount'=>int|string, 'batchId'=>?string]
   *
   * @return Response
   * @throws GuzzleException|JsonException|SodiumException
   */
  public function transferTokens ( string $tokenSlug, array $recipients ): Response {

    // Per-recipient amount: stackable -> unit count; fungible -> explicit amount (never both)
    $amounts = [];
    foreach ( $recipients as $recipient ) {
      $units = $recipient[ 'units' ] ?? [];
      $amount = Amount::credit( $recipient[ 'amount' ] ?? 0 );
      if ( count( $units ) > 0 && $amount > 0 ) {
        throw new StackableUnitAmountException();
      }
      $amounts[] = count( $units ) > 0 ? count( $units ) : $amount;
    }
    $total = Amount::total( $amounts );

    // Source = the client's on-ledger wallet for this token (queryBalance preserves tokenUnits)
    /** @var Wallet $fromWallet */
    $fromWallet = $this->querySourceWallet( $tokenSlug, $total );

    // A shadow recipient wallet per destination + a distinct batch id
    $recipientWallets = [];
    foreach ( $recipients as $recipient ) {
      $recipientWallet = Wallet::create( $recipient[ 'bundleHash' ], $tokenSlug, mlKemParameterSet: $this->getMlKemParameterSet() );
      if ( !empty( $recipient[ 'batchId' ] ) ) {
        $recipientWallet->batchId = $recipient[ 'batchId' ];
      }
      else {
        $recipientWallet->initBatchId( $fromWallet );
      }
      $recipientWallets[] = $recipientWallet;
    }

    // Canonical remainder (carries the source's token/characters; reuses the source batch id)
    $remainderWallet = $fromWallet->createRemainder( $this->getSecret(), $this->getOtsVersion() );

    // Stackable (NFT): partition the source's tokenUnits across source (SENT union), each recipient
    // (its subset), and remainder (KEPT) BEFORE the molecule is built. No-op for fungible.
    $unitLists = [];
    $anyUnits = false;
    foreach ( $recipients as $recipient ) {
      $unitLists[] = $recipient[ 'units' ] ?? [];
      if ( !empty( $recipient[ 'units' ] ) ) {
        $anyUnits = true;
      }
    }
    if ( $anyUnits ) {
      $fromWallet->splitUnitsMulti( $unitLists, $recipientWallets, $remainderWallet );
    }

    // Create a molecule with the custom source wallet
    $molecule = $this->createMolecule( null, $fromWallet, $remainderWallet );

    /** @var MutationTransferTokens $query */
    $query = $this->createMoleculeMutation( MutationTransferTokens::class, $molecule );

    $query->fillMoleculeMulti( $recipientWallets, $amounts );

    return $query->execute();
  }

  /**
   * @param string $tokenSlug
   * @param int|float|string $amount a whole number; pass a string or an int above 2^53 - 1
   * @param array $tradeRates
   * @param Wallet|null $sourceWallet
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function depositBufferToken ( string $tokenSlug, int|float|string $amount, array $tradeRates, ?Wallet $sourceWallet = null ): Response {

    $amount = Amount::credit( $amount );

    // Get a from wallet
    /** @var Wallet|null $fromWallet */
    $fromWallet = $sourceWallet ?? $this->querySourceWallet( $tokenSlug, $amount );

    // Remainder wallet
    $remainderWallet = $fromWallet->createRemainder( $this->getSecret(), $this->getOtsVersion() );

    // Create a molecule with custom source wallet
    $molecule = $this->createMolecule( null, $fromWallet, $remainderWallet );

    // Create a mutation
    /** @var MutationDepositBufferToken $query */
    $query = $this->createMoleculeMutation( MutationDepositBufferToken::class, $molecule );

    // Init a molecule & execute it
    $query->fillMolecule( $amount, $tradeRates );
    return $query->execute();
  }

  /**
   * @param string $tokenSlug
   * @param int|float|string $amount a whole number; pass a string or an int above 2^53 - 1
   * @param Wallet|null $sourceWallet
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function withdrawBufferToken ( string $tokenSlug, int|float|string $amount, ?Wallet $sourceWallet = null ): Response {

    $amount = Amount::credit( $amount );

    // Get a from wallet
    /** @var Wallet|null $fromWallet */
    $fromWallet = $sourceWallet ?? $this->querySourceWallet( $tokenSlug, $amount, 'buffer' );

    // Remainder: a fresh position of the same buffer wallet. Never the source itself: value
    // credited at the signing position sits behind a consumed one-time key.
    $remainderWallet = $fromWallet->createRemainder( $this->getSecret(), $this->getOtsVersion() );

    // Create a molecule with custom source wallet
    $molecule = $this->createMolecule( null, $fromWallet, $remainderWallet );

    // Create a mutation
    /** @var MutationWithdrawBufferToken $query */
    $query = $this->createMoleculeMutation( MutationWithdrawBufferToken::class, $molecule );

    // Init a molecule & execute it
    $query->fillMolecule( [ $this->getBundle() => $amount, ] );
    return $query->execute();
  }

  /**
   * @param string $tokenSlug
   * @param int|float|string $amount a whole number; pass a string or an int above 2^53 - 1
   * @param array $units
   * @param Wallet|null $sourceWallet
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function burnToken ( string $tokenSlug, int|float|string $amount, array $units = [], ?Wallet $sourceWallet = null ): Response {

    $amount = Amount::credit( $amount );

    // Get a from wallet
    /** @var Wallet|null $fromWallet */
    $fromWallet = $sourceWallet ?? $this->querySourceWallet( $tokenSlug, $amount );

    // Remainder wallet
    $remainderWallet = $fromWallet->createRemainder( $this->getSecret(), $this->getOtsVersion() );

    // Calculate amount & set meta key
    if ( count( $units ) > 0 ) {

      // Can't burn stackable units AND provide amount
      if ( $amount > 0 ) {
        throw new StackableUnitAmountException();
      }

      // Calculating amount based on Unit IDs
      $amount = count( $units );

      // --- Token units splitting
      $fromWallet->splitUnits( $units, $remainderWallet );
    }

    // Burn tokens
    $molecule = $this->createMolecule( null, $fromWallet, $remainderWallet );
    $molecule->burnToken( $amount );
    // Pass the source wallet so CheckMolecule::isotopeV validates the 3-atom value
    // molecule via its senderWallet branch (balance/remainder). Without it, the no-sender
    // branch rejects the non-zero remainder of a balanced burn. (The old 2-atom burn slipped
    // through isotopeV's 2-atom early-return; the canonical burn is 3 atoms, like a transfer.)
    $molecule->signChecked( $fromWallet );

    // Create & execute a mutation
    $query = $this->createMoleculeMutation( MutationProposeMolecule::class, $molecule );
    return $query->execute();
  }

  /**
   * Mint more of an existing token (contract 9.1): a C atom with meta action=add, signed by the
   * identity's USER wallet, crediting the identity's existing wallet for the token (a new one when
   * it has none). The validator accepts it only from the token's creator, for supply `infinite`
   * or `replenishable`.
   *
   * @param string $tokenSlug
   * @param int|float|string $amount fungible amount, a whole number; 0 (or the unit count) when units are given
   * @param array $tokenUnits new units as [id, name, metas] triples (stackable/non-fungible)
   * @param Wallet|null $sourceWallet the wallet to credit (default: queryBalance for the token)
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function replenishToken ( string $tokenSlug, int|float|string $amount, array $tokenUnits = [], ?Wallet $sourceWallet = null ): Response {

    $amount = Amount::exact( $amount );

    // Stackable and non-fungible tokens are replenished with units, never with a bare amount
    if ( !$tokenUnits ) {
      $fungibility = array_get( $this->createQuery( QueryToken::class )
        ->execute( [ 'slug' => $tokenSlug ] )
        ->data(), '0.fungibility' );
      if ( in_array( $fungibility, [ 'stackable', 'nonfungible' ], true ) ) {
        throw new StackableUnitAmountException( 'Replenishing a ' . $fungibility . ' token requires token units.' );
      }
    }

    // The credited wallet: the identity's existing wallet for the token, else a new one
    $creditedWallet = $sourceWallet;
    if ( $creditedWallet === null ) {
      $creditedWallet = $this->queryBalance( $tokenSlug )->payload();
      if ( $creditedWallet ) {
        $this->bindOwnWalletOtsVersion( $creditedWallet );
      }
    }
    $creditedWallet ??= Wallet::create( $this->getSecret(), $tokenSlug, mlKemParameterSet: $this->getMlKemParameterSet(), otsVersion: $this->getOtsVersion() );

    $molecule = $this->createMolecule();
    $molecule->replenishToken( $creditedWallet, $amount, $tokenUnits );
    $molecule->signChecked();

    // Create & execute a mutation
    $query = $this->createMoleculeMutation( MutationProposeMolecule::class, $molecule );
    return $query->execute();
  }

  /**
   * Fuse two or more units of a stackable token into one new unit delivered to `$bundleHash`
   * (contract 9.2). The last fused unit is absorbed by the new one; the others are burned.
   *
   * @param string $bundleHash recipient bundle of the new unit
   * @param string $tokenSlug
   * @param TokenUnit|string $newTokenUnit the new unit, or its id (the name is then the id)
   * @param array $fusedTokenUnitIds ids of the source units to fuse (at least two)
   * @param Wallet|null $sourceWallet
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function fuseToken ( string $bundleHash, string $tokenSlug, TokenUnit|string $newTokenUnit, array $fusedTokenUnitIds, ?Wallet $sourceWallet = null ): Response {

    // Check bundle hash is secret has passed
    if ( !Crypto::isBundleHash( $bundleHash ) ) {
      throw new WalletShadowException( 'Wrong bundle hash has been passed.' );
    }

    // Get a from wallet
    /** @var Wallet|null $fromWallet */
    $fromWallet = $sourceWallet;
    if ( $fromWallet === null ) {
      $fromWallet = $this->queryBalance( $tokenSlug )->payload();
      if ( $fromWallet ) {
        $this->bindOwnWalletOtsVersion( $fromWallet );
      }
    }
    if ( $fromWallet === null ) {
      throw new TransferWalletException( 'Source wallet is missing or invalid.' );
    }
    if ( !$fromWallet->tokenUnits ) {
      throw new TransferWalletException( 'Source wallet does not have token units.' );
    }

    if ( is_string( $newTokenUnit ) ) {
      $newTokenUnit = new TokenUnit( $newTokenUnit, $newTokenUnit );
    }

    // Recipient: our own new wallet, or the recipient bundle's wallet
    $recipientWallet = $bundleHash === $this->getBundle()
      ? Wallet::create( $this->getSecret(), $tokenSlug, mlKemParameterSet: $this->getMlKemParameterSet(), otsVersion: $this->getOtsVersion() )
      : Wallet::create( $bundleHash, $tokenSlug, mlKemParameterSet: $this->getMlKemParameterSet() );

    // Remainder wallet
    $remainderWallet = $fromWallet->createRemainder( $this->getSecret(), $this->getOtsVersion() );

    // Create a molecule
    $molecule = $this->createMolecule( null, $fromWallet, $remainderWallet );
    $molecule->fuseToken( $recipientWallet, $newTokenUnit, $fusedTokenUnitIds );
    $molecule->signChecked( $fromWallet );

    // Create & execute a mutation
    $query = $this->createMoleculeMutation( MutationProposeMolecule::class, $molecule );
    return $query->execute();
  }

  /**
   * @return Wallet
   * @throws GuzzleException
   * @throws JsonException
   * @throws SodiumException
   */
  public function getSourceWallet (): Wallet {
    // Has a ContinuID wallet? Resolve the USER identity chain head explicitly — without the token
    // arg the validator returns the FIRST wallet of the bundle (the AUTH wallet on a freshly-auth'd
    // bundle), whose already-signed position a subsequent molecule (e.g. a shadow claim) would reuse
    // -> OTS-position-reuse rejection. token:"USER" -> auth-only bundle returns null -> fresh genesis.
    $sourceWallet = $this->queryContinuId( $this->getBundle(), 'USER' )
      ->payload();
    if ( !$sourceWallet ) {
      $sourceWallet = new Wallet( $this->getSecret(), mlKemParameterSet: $this->getMlKemParameterSet(), otsVersion: $this->getOtsVersion() );
    } else {
      $this->bindOwnWalletOtsVersion( $sourceWallet );
    }

    // Return final source wallet
    return $sourceWallet;
  }

  /**
   * @param string $bundleHash
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   */
  public function queryContinuId ( string $bundleHash, string $token = 'USER' ): Response {
    /**
     * Create & execute the query
     *
     * @var QueryContinuId $query
     */
    $query = $this->createQuery( QueryContinuId::class );

    return $query->execute( [ 'bundle' => $bundleHash, 'token' => $token ] );
  }

  /**
   * Finds out what happened to a molecule whose reply was lost: accepted, rejected, still pending, or
   * unknown when the validator gives no answer. It never signs in, never signs and never submits; the
   * validator only finishes a molecule it had already admitted. Whatever the answer, this client signs
   * nothing else at the molecule's position; the next write goes on from the new head.
   *
   * The recovery receipt works without a session, but its secret is sent only over https, to a
   * loopback host or inside an encrypted session. The current session, if any, is asked next.
   *
   * @param RecoveryHandle $handle from the exception's recoveryHandle()
   *
   * @return ProposalOutcome
   */
  public function resolveOutcome ( RecoveryHandle $handle ): ProposalOutcome {
    $hash = $handle->molecularHash();
    $receipt = [ 'molecularHash' => $hash, 'recoverySecret' => $handle->recoverySecret() ];
    $isOwnValidator = $handle->uri() === $this->uri();

    $lookups = [];
    if ( $isOwnValidator && $this->client->canEncrypt() ) {
      $lookups[] = fn() => $this->createQuery( MutationRecoverMolecule::class )->execute( $receipt );
    }
    if ( static::isPrivateChannel( $handle->uri() ) ) {
      $lookups[] = fn() => $this->createQuery( MutationRecoverMolecule::class )->withoutSession( $handle->uri() )->execute( $receipt );
    }
    $reason = $lookups ? 'The validator gave no answer about this molecule.' : 'The recovery secret is sent only over https, to a loopback host or in an encrypted session.';
    if ( $isOwnValidator && $this->client->getAuthToken() ) {
      $lookups[] = fn() => $this->createQuery( QueryMoleculeStatus::class )->execute( [ 'hash' => $hash ] );
    }

    foreach ( $lookups as $lookup ) {
      try {
        $outcome = ProposalOutcome::fromReply( $hash, $lookup()->data() );
      }
      catch ( Exception ) {
        // Unsupported, refused or lost: no answer, which says nothing about the molecule
        continue;
      }
      if ( $outcome !== null ) {
        SignedProposals::record( $handle, $outcome->status );
        return $outcome;
      }
    }

    SignedProposals::restore( $handle );
    return new ProposalOutcome( $hash, ProposalOutcome::UNKNOWN, $reason );
  }

  /**
   * Sends the molecule of $handle once more, byte for byte the same and with the same receipt, to the
   * validator it was first sent to. The molecule is not signed again. This is the way on after a lost
   * reply that cannot be resolved, after a refused request (HTTP 4xx), and for a molecule that was
   * signed but could not be sent.
   *
   * Without a live session with that validator, the client first signs in for this one request, from a
   * fresh AUTH wallet and with the identity's secret; when that fails, the molecule is not sent. That
   * session is dropped afterwards, so sign in again before the next write. It is encrypted if this
   * client is: after a restart, call switchEncryption( true ) first for a molecule that must not
   * travel in the clear. If the validator refuses the session this client believes in (an exception
   * with code 401), the client drops it: call this method again to have it sign in.
   *
   * @param RecoveryHandle $handle
   *
   * @return Response the ledger's verdict
   * @throws UnknownOutcomeException when the outcome is still not known, or when a sign-in of this
   *   identity is itself unresolved: see UnknownOutcomeException::molecularHash()
   * @throws GuzzleException|JsonException|Exception
   */
  public function resubmit ( RecoveryHandle $handle ): Response {
    SignedProposals::restore( $handle );

    if ( !$handle->isSignIn() ) {
      if ( $handle->bundle() !== null && $this->bundle !== null && $handle->bundle() !== $this->bundle ) {
        throw new InvalidRequestException( 'The molecule belongs to another identity than the one of this client.' );
      }
      if ( !$this->hasLiveSession( $handle->uri() ) ) {
        return $this->resubmitWithTemporarySession( $handle );
      }
    }

    return MutationProposeMoleculeStructure::fromHandle( $this->client, $handle )->execute();
  }

  /**
   * Whether this client has a session with the validator at $uri that has not expired
   *
   * @param string $uri
   *
   * @return bool
   */
  private function hasLiveSession ( string $uri ): bool {
    $token = $this->client->getAuthToken();
    $isExpired = isset( $this->authToken ) && $this->authToken->getToken() === $token && $this->authToken->isExpired();
    return $token && !$isExpired && $uri === $this->uri();
  }

  /**
   * Signs in to the validator of $handle from a fresh AUTH wallet, sends the molecule and drops the
   * session. Never from the ContinuID head: its key signed the lost molecule.
   *
   * @param RecoveryHandle $handle
   *
   * @return Response
   * @throws GuzzleException|JsonException|Exception
   */
  private function resubmitWithTemporarySession ( RecoveryHandle $handle ): Response {
    $secret = $this->getSecret();
    $signIn = SignedProposals::undecidedSignIn( $this->getBundle() );
    if ( $signIn !== null ) {
      throw UnknownOutcomeException::forHandle( $signIn, 'the reply to an earlier sign-in was lost, and it has to be resolved before another one' );
    }

    // A live session with another validator is kept for later; an expired one is not
    $session = $this->client->session();
    $authToken = $this->authToken ?? null;
    $isKept = $this->hasLiveSession( $this->uri() );
    $cellSlug = $this->cellSlug;
    try {
      $this->client->clearAuthData();
      $this->client->setUri( $handle->uri() );
      $this->setCellSlug( $handle->cellSlug() );

      $wallet = new Wallet( $secret, 'AUTH', mlKemParameterSet: $this->getMlKemParameterSet(), otsVersion: $this->getOtsVersion() );
      $response = $this->proposeProfileAuthorization( $secret, $wallet, $this->client->hasEncryption() );
      if ( !$response->success() ) {
        throw new InvalidResponseException( 'The molecule was not sent: the validator refused the sign-in (' . $response->reason() . ').' );
      }
      return MutationProposeMoleculeStructure::fromHandle( $this->client, $handle )->execute();
    }
    catch ( UnknownOutcomeException $e ) {
      throw $e;
    }
    catch ( Throwable $e ) {
      // Of the two molecules, the one the caller has to send again, not the sign-in
      throw $handle->attachTo( $e );
    }
    finally {
      $this->client->restoreSession( $session );
      $this->authToken = $isKept ? $authToken : null;
      if ( !$isKept ) {
        $this->client->clearAuthData();
      }
      $this->setCellSlug( $cellSlug );
    }
  }

  /**
   * Whether nobody between this process and $uri can read a request sent in the clear
   *
   * @param string $uri
   *
   * @return bool
   */
  private static function isPrivateChannel ( string $uri ): bool {
    $host = strtolower( trim( (string) parse_url( $uri, PHP_URL_HOST ), '[]' ) );
    return strtolower( (string) parse_url( $uri, PHP_URL_SCHEME ) ) === 'https'
      || $host === 'localhost'
      || $host === '::1'
      || ( str_starts_with( $host, '127.' ) && filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) !== false );
  }

  /**
   * @param string|null $cellSlug
   * @param bool $encrypt
   *
   * @return Response
   * @throws GuzzleException|Exception
   */
  public function requestGuestAuthToken ( ?string $cellSlug, bool $encrypt ): Response {
    $this->setCellSlug( $cellSlug );

    $query = $this->createQuery( MutationRequestAuthorizationGuest::class );

    $wallet = new Wallet( Libraries\Crypto::generateSecret(), 'AUTH', mlKemParameterSet: $this->getMlKemParameterSet(), otsVersion: $this->getOtsVersion() );

    $response = $query->execute( [
      'cellSlug' => $cellSlug,
      'pubkey' => $wallet->pubkey,
      'encrypt' => $encrypt
    ] );

    // Create & set an auth token object if there any data in payload (@todo add a key based check?)
    if ( $response->payload() ) {
      $authToken = AuthToken::create( $response->payload(), $wallet, $encrypt );
      $this->setAuthToken( $authToken );
    }

    return $response;
  }

  /**
   * Returning identity: the auth is signed from the ContinuID pointer by the USER wallet registered
   * there, which validator 0.5.0+ records as proven (keeps permissioned/private cell access). The
   * first login signs from a fresh AUTH wallet at a random position (unproven). A pointer-signed auth
   * the ledger rejected falls back to that path ONCE, so a login sends at most two authorization
   * molecules (testnet allows 3 auths/min/IP). A failed pointer lookup, a pointer this secret does not
   * derive, a refused request or an unknown outcome is an exception, never a reason to fall back.
   * Whatever its outcome, a pointer-signed auth has spent the pointer's key: until the pointer moves,
   * only the identical auth can be sent, with resubmit().
   *
   * @param string $secret
   * @param bool $encrypt
   *
   * @return Response
   * @throws UnknownOutcomeException when the reply to the authorization was lost: resolve it first
   * @throws WalletSignatureException when this secret does not derive the wallet at the pointer
   * @throws GuzzleException|JsonException|Exception
   */
  public function requestProfileAuthToken ( string $secret, bool $encrypt ): Response {
    $this->setSecret( $secret );

    $pointerWallet = $this->continuIdAuthWallet( $secret );
    if ( $pointerWallet !== null ) {
      $response = $this->proposeProfileAuthorization( $secret, $pointerWallet, $encrypt );
      if ( $response->success() ) {
        error_log( 'KnishIOClient::requestProfileAuthToken() - auth token signed from the ContinuID pointer (USER wallet, position ' . $pointerWallet->position . ').' );
        return $response;
      }
      error_log( 'KnishIOClient::requestProfileAuthToken() - WARNING: pointer-signed authorization rejected (' . $response->reason() . '); falling back once to a fresh AUTH wallet.' );
    }

    $response = $this->proposeProfileAuthorization( $secret, new Wallet( $secret, 'AUTH', mlKemParameterSet: $this->getMlKemParameterSet(), otsVersion: $this->getOtsVersion() ), $encrypt );
    if ( $response->success() ) {
      error_log( 'KnishIOClient::requestProfileAuthToken() - auth token signed from a fresh AUTH wallet (' . ( $pointerWallet !== null ? 'fallback' : 'no ContinuID pointer' ) . ').' );
    }

    return $response;
  }

  /**
   * The USER wallet at this identity's ContinuID pointer, derived from the secret, or null when the
   * validator states that there is no pointer.
   *
   * @param string $secret
   *
   * @return Wallet|null
   * @throws GuzzleException|JsonException|Exception
   */
  private function continuIdAuthWallet ( string $secret ): ?Wallet {
    // token:"USER" — without it the validator falls back to the newest wallet of ANY token when the
    // bundle has no ContinuID meta. The query is public: it needs no auth token.
    $pointer = $this->queryContinuId( $this->getBundle(), 'USER' )->payload();
    if ( $pointer === null ) {
      return null;
    }

    // The pointer wallet's OTS version is the one its ledger address was derived at
    $pointerOtsVersion = $this->bindOwnWalletOtsVersion( $pointer )->otsVersion;

    return new Wallet( $secret, 'USER', $pointer->position, mlKemParameterSet: $this->getMlKemParameterSet(), otsVersion: $pointerOtsVersion );
  }

  /**
   * Sign & propose a profile authorization from $wallet; binds the auth token to $wallet on success.
   *
   * @param string $secret
   * @param Wallet $wallet
   * @param bool $encrypt
   *
   * @return ResponseRequestAuthorization
   * @throws GuzzleException|JsonException|Exception
   */
  private function proposeProfileAuthorization ( string $secret, Wallet $wallet, bool $encrypt ): ResponseRequestAuthorization {

    // Create an auth molecule
    $molecule = $this->createMolecule( $secret, $wallet );

    /**
     * Create query & fill a molecule
     *
     * @var MutationRequestAuthorization $query
     */
    $query = $this->createMoleculeMutation( MutationRequestAuthorization::class, $molecule );

    // PQ-transport (cycle 165): convey the source wallet's ML-KEM public key as a SIGNED
    // `walletPubkey` meta on the U-atom (fillMolecule → initAuthorization → sign), so the validator
    // can encrypt CipherHash responses back to THIS wallet (the one that decrypts them). Signed →
    // a MITM can't swap the response-encryption target. Conveyed unconditionally (parity with JS/
    // Kotlin), so even a plaintext auth primes the validator's enc_pubkey.
    $authMeta = [ 'encrypt' => $encrypt ? 'true' : 'false' ];
    if ( $wallet->pubkey ) {
      $authMeta[ 'walletPubkey' ] = $wallet->pubkey;
    }
    $query->fillMolecule( $authMeta );

    /**
     * Get a response
     *
     * @var ResponseRequestAuthorization $response
     */
    $response = $query->execute();

    // Create & set an auth token object if the response is successful
    if ( $response->success() ) {
      $this->lastMoleculeQuery = null;
      $payload = $response->payload();
      if ( !is_array( $payload ) || !isset( $payload[ 'token' ], $payload[ 'expiresAt' ], $payload[ 'pubkey' ] ) ) {
        throw new InvalidResponseException( 'The authorization was accepted, but its payload has no usable auth token.' );
      }
      $this->setAuthToken( AuthToken::create( $payload, $wallet, $encrypt ) );
    }

    return $response;
  }

  /**
   * @param string|null $secret
   * @param string|false|null $cellSlug the cell to sign in to; omitted (false), the client's current
   *   cell; null, no cell
   * @param bool $encrypt
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   */
  public function requestAuthToken ( ?string $secret, string|false|null $cellSlug = false, bool $encrypt = false ): Response {

    // Another cell needs another session: should this login fail, the old one must not be used there
    if ( $cellSlug !== false && $cellSlug !== $this->cellSlug ) {
      $this->setCellSlug( $cellSlug );
      $this->authToken = null;
      $this->client->clearAuthData();
    }

    // A session set up through setSecretStorage() logs in with the stored secret (JS requestAuthToken)
    if ( $secret === null && $this->secretStorage !== null && $this->bundle ) {
      $secret = $this->retrieveSecret();
    }

    // Response for request guest/profile auth token
    $response = $secret ? $this->requestProfileAuthToken( $secret, $encrypt ) : $this->requestGuestAuthToken( $this->cellSlug, $encrypt );

    // Switch encryption
    $this->switchEncryption( $encrypt );

    // Return full response
    return $response;
  }

  /**
   * Sets an auth token
   *
   * @param AuthToken|null $authToken
   */
  public function setAuthToken ( ?AuthToken $authToken ): void {

    // An empty auth token
    if ( !$authToken ) {
      return;
    }

    // Refuse a validator key that does not match the pinned fingerprint
    $this->checkValidatorKey( $authToken->getPubkey() );

    // Set auth data to apollo client
    $this->client()
      ->setAuthData( $authToken->getToken(), $authToken->getPubkey(), $authToken->getWallet() );

    // Save a full auth token object with expireAt key
    $this->authToken = $authToken;
  }

  /**
   * Returns the current authorization token
   *
   * @return AuthToken|null
   */
  public function getAuthToken (): ?AuthToken {
    // A session the validator refused was dropped by the HTTP client
    return $this->client->getAuthToken() === null ? null : $this->authToken;
  }

  /**
   * Get the server SDK version
   *
   * @return int
   */
  public function getServerSdkVersion(): int {
    return $this->serverSdkVersion;
  }

  /**
   * Get a device fingerprint for guest authentication
   * This is a simplified version - in production you might want to use
   * a more sophisticated fingerprinting library
   *
   * @return string
   */
  public function getFingerprint(): string {
    // Combine various server and request variables to create a fingerprint
    $components = [
      $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
      $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'unknown',
      $_SERVER['HTTP_ACCEPT_ENCODING'] ?? 'unknown',
      $_SERVER['HTTP_ACCEPT'] ?? 'unknown',
      // Add more components as needed
    ];
    
    return hash('sha256', implode('|', $components));
  }

  /**
   * Get fingerprint data components
   *
   * @return array
   */
  public function getFingerprintData(): array {
    return [
      'userAgent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
      'acceptLanguage' => $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'unknown',
      'acceptEncoding' => $_SERVER['HTTP_ACCEPT_ENCODING'] ?? 'unknown',
      'accept' => $_SERVER['HTTP_ACCEPT'] ?? 'unknown',
      'remoteAddr' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
      // Add more data as needed
    ];
  }

}
