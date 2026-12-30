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

use BI\BigInteger;
use Exception;
use JsonException;
use SodiumException;
use WishKnish\KnishIO\Client\Exception\CryptoException;
use WishKnish\KnishIO\Client\Exception\KcoreUnavailableException;
use WishKnish\KnishIO\Client\Libraries\Amount;
use WishKnish\KnishIO\Client\Libraries\Crypto;
use WishKnish\KnishIO\Client\Libraries\Kcore;
use WishKnish\KnishIO\Client\Libraries\MlDsa87;
use WishKnish\KnishIO\Client\Libraries\PostQuantumCrypto;
use WishKnish\KnishIO\Client\Libraries\Soda;
use WishKnish\KnishIO\Client\Libraries\Strings;

/**
 * Class Wallet
 * @package WishKnish\KnishIO\Client
 *
 * @property string $position
 * @property string $token
 * @property string|null $batchId
 * @property string|null $characters
 * @property string|null $key
 * @property string|null $address
 * @property int $balance
 * @property string|null $type
 * @property string|null $bundle
 * @property string|null $privkey
 * @property string|null $pubkey
 * @property string|null $createdAt
 * @property array $tokenUnits
 * @property array $tradeRates
 * @property Soda $soda
 */
class Wallet {

  /**
   * @var int
   */
  public int $balance = 0;

  /**
   * @var string|null
   */
  public ?string $address = null;

  /**
   * @var string|null
   */
  public ?string $bundle = null;

  /**
   * @var string
   */
  public string $type = 'regular';

  /**
   * @var string|null
   */
  public ?string $key = null;

  /**
   * @var string|null
   */
  public ?string $pubkey = null;

  /**
   * @var string|null
   */
  private ?string $privkey = null;

  /**
   * @var string|null ML-KEM public key (Base64)
   */
  private ?string $mlkemPublicKey = null;

  /**
   * @var string|null ML-KEM private key (Base64)
   */
  private ?string $mlkemPrivateKey = null;
  public int $mlKemParameterSet = 1024;

  /**
   * @var int OTS key version (1 = 2048-hex key, 16 chains; 2 = 8192-hex key, 64 chains)
   */
  public int $otsVersion;


  /**
   * @var string|null
   */
  public ?string $createdAt = null;

  /**
   * @var string|null
   */
  public ?string $tokenName = null;

  /**
   * @var int
   */
  public int $tokenAmount = 0;

  /**
   * @var string|null
   */
  public ?string $tokenSupply = null;

  /**
   * @var string|null
   */
  public ?string $tokenFungibility = null;

  /**
   * @var array
   */
  public array $tokenUnits = [];

  /**
   * @var array
   */
  public array $tradeRates = [];

  /**
   * @var Soda|null
   */
  protected ?Soda $soda = null;

  /**
   * @param string|null $secret
   * @param string|null $token
   * @param string|null $position
   * @param string|null $batchId
   * @param string|null $characters
   *
   * @throws SodiumException
   */
  public function __construct (
    ?string $secret = null,
    public ?string $token = 'USER',
    public ?string $position = null,
    public ?string $batchId = null,
    public ?string $characters = null,
    ?int $mlKemParameterSet = 1024,
    int $otsVersion = 1
  ) {
    $mlKemParameterSet = $mlKemParameterSet ?? 1024;
    if ( !in_array( $mlKemParameterSet, [ 1024, 768 ], true ) ) {
      throw new CryptoException( "KnishIO: unsupported ML-KEM parameter set {$mlKemParameterSet}; expected 1024 or 768." );
    }
    $this->mlKemParameterSet = $mlKemParameterSet;
    $this->otsVersion = static::checkedOtsVersion( $otsVersion );
    if ( $secret ) {

      // Set bundle from the secret
      $this->bundle = Crypto::generateBundleHash( $secret );

      // Generate a position for non-shadow wallet if not initialized
      $this->position = $this->position ?? static::generatePosition();

      // Key & address initialization
      $this->key = static::generateKey( $secret, $this->token, $this->position, $this->otsVersion );
      $this->address = static::generateAddress( $this->key );

      // Soda object initialization
      $this->soda = new Soda( $this->characters );

      // Private key initialization for classical crypto
      $this->privkey = $this->soda->generatePrivateKey( $this->key );
      
      // Initialize ML-KEM keys for quantum resistance
      $this->initializeMLKEM();

      // Set characters
      $this->characters = $this->characters ?? 'BASE64';
    }
  }

  /**
   * @param string $secretOrBundle
   * @param string $token
   * @param string|null $batchId
   * @param string|null $characters
   *
   * @return Wallet
   * @throws SodiumException
   */
  public static function create ( string $secretOrBundle, string $token = 'USER', ?string $batchId = null, ?string $characters = null, int $mlKemParameterSet = 1024, int $otsVersion = 1 ): Wallet {
    $secret = Crypto::isBundleHash( $secretOrBundle ) ? null : $secretOrBundle;
    $bundle = $secret ? Crypto::generateBundleHash( $secret ) : $secretOrBundle;
    $position = $secret ? static::generatePosition() : null;

    // Wallet initialization
    $wallet = new Wallet( $secret, $token, $position, $batchId, $characters, $mlKemParameterSet, $otsVersion );
    $wallet->bundle = $bundle;
    return $wallet;
  }

  /**
   * Derive an ML-KEM keypair for an arbitrary parameter set from this wallet's key seed.
   *
   * The 64-byte `d‖z` seed is parameter-set-independent — only the final keygen call differs —
   * so a wallet can derive BOTH its ML-KEM-768 and its ML-KEM-1024 identity from material it
   * already holds, without mutating itself. The returned private key is the caller's to use
   * and drop; it is deliberately NOT cached on the wallet.
   *
   * @param int $parameterSet 1024 or 768
   *
   * @return array{pubkey: string, privkey: string, params: array}
   * @throws Exception
   */
  private function deriveMlKemKeypair( int $parameterSet ): array {
    if ( !array_key_exists( $parameterSet, PostQuantumCrypto::MLKEM_PARAMS ) ) {
      throw new CryptoException( "KnishIO: unsupported ML-KEM parameter set {$parameterSet}; expected 1024 or 768." );
    }
    if ( $this->key === null ) {
      throw new CryptoException( 'To derive ML-KEM keys, the wallet must be initialized with a secret argument.' );
    }

    // Generate a 64-byte (512-bit) seed from the Knish.IO private key
    // Use deterministic approach matching JavaScript: generateSecret(key, 128) → 128 hex chars = 64 bytes
    $seedHex = Crypto::generateSecret( $this->key, 128 );  // 128 hex chars = 64 bytes

    // Generate a real ML-KEM key pair (deterministic from the seed) at the requested set
    $keyPair = PostQuantumCrypto::generateMLKEMKeyPairFromSeed( $seedHex, $parameterSet );

    return [
      'pubkey' => $keyPair[ 'publicKey' ],
      'privkey' => $keyPair[ 'privateKey' ],
      'params' => PostQuantumCrypto::MLKEM_PARAMS[ $parameterSet ],
    ];
  }

  /**
   * Domain tag for the ML-DSA-87 seed: SHAKE256 output is prefix-extendable, so an untagged
   * generateSecret(key, 64) would equal the first 32 bytes of the ML-KEM seed.
   */
  private const ML_DSA_SEED_DOMAIN_TAG = 'KnishIO-ML-DSA-87|';

  /**
   * The 32-byte ML-DSA-87 seed derived from this wallet's key, or null without a key. Derived on
   * every call and never stored.
   */
  private function deriveMlDsaSeed (): ?string {
    if ( $this->key === null ) {
      return null;
    }
    $seedHex = Crypto::generateSecret( self::ML_DSA_SEED_DOMAIN_TAG . $this->key, 64 );
    $seed = hex2bin( $seedHex );
    sodium_memzero( $seedHex );
    return $seed === false ? null : $seed;
  }

  /**
   * This wallet's ML-DSA-87 public key (base64), or null when the wallet has no key.
   *
   * @throws CryptoException
   */
  public function getMlDsaPublicKey (): ?string {
    $seed = $this->deriveMlDsaSeed();
    if ( $seed === null ) {
      return null;
    }
    try {
      return base64_encode( MlDsa87::publicKeyFromSeed( $seed ) );
    }
    finally {
      sodium_memzero( $seed );
    }
  }

  /**
   * Signs $message (raw bytes) with this wallet's ML-DSA-87 key; returns the raw 4627-byte signature.
   *
   * @throws CryptoException when the wallet has no key or signing fails
   */
  public function signMlDsa ( string $message ): string {
    $seed = $this->deriveMlDsaSeed();
    if ( $seed === null ) {
      throw new CryptoException( 'To sign with ML-DSA, the wallet must be initialized with a secret argument.' );
    }
    try {
      return MlDsa87::sign( $seed, $message );
    }
    finally {
      sodium_memzero( $seed );
    }
  }

  /**
   * ML-KEM parameter set implied by a serialized public key's raw byte length. FIPS 203's key
   * lengths are disjoint (1568 bytes → ML-KEM-1024, 1184 bytes → ML-KEM-768), so a stored peer
   * key recovers the parameter set of the session it belongs to without a wire-format change.
   * Used by {@see AuthToken::restore()} to resolve a snapshot that predates the explicit field.
   *
   * @param string|null $pubkey Base64-serialized ML-KEM public key
   *
   * @return int|null 1024, 768, or null when the length matches neither
   */
  public static function mlKemParameterSetFromPubkey( ?string $pubkey ): ?int {
    if ( !$pubkey ) {
      return null;
    }
    $raw = base64_decode( $pubkey, true );
    if ( $raw === false ) {
      return null;
    }
    $byteLength = strlen( $raw );
    foreach ( PostQuantumCrypto::MLKEM_PARAMS as $set => $params ) {
      if ( $params[ 'pkBytes' ] === $byteLength ) {
        return (int) $set;
      }
    }
    return null;
  }

  /**
   * Initialize this wallet's ML-KEM keys, at its configured parameter set, for quantum resistance
   * Matches JavaScript implementation exactly
   *
   * @return void
   * @throws Exception
   */
  private function initializeMLKEM(): void {
    if (!$this->key) {
      return;
    }

    $keyPair = $this->deriveMlKemKeypair( $this->mlKemParameterSet );

    // Store the ML-KEM keys
    $this->mlkemPublicKey = $keyPair[ 'pubkey' ];
    $this->mlkemPrivateKey = $keyPair[ 'privkey' ];

    // Set pubkey to the ML-KEM public key for quantum resistance
    $this->pubkey = $this->mlkemPublicKey;
  }

  /**
   * @param array $unitsData
   *
   * @return array
   */
  public static function getTokenUnits ( array $unitsData ): array {
    $result = [];
    foreach ( $unitsData as $unitData ) {
      $result[] = TokenUnit::createFromDB( $unitData );
    }
    return $result;
  }

  /**
   * @return bool
   */
  public function isShadow (): bool {
    return !$this->position && !$this->address;
  }

  /**
   * @param Wallet $sourceWallet
   * @param bool $isRemainder
   */
  public function initBatchId ( Wallet $sourceWallet, bool $isRemainder = false ): void {
    if ( $sourceWallet->batchId ) {
      $this->batchId = $isRemainder ? $sourceWallet->batchId : Crypto::generateBatchId();
    }
  }

  /**
   * @return array
   */
  public function getTokenUnitsData (): array {
    $result = [];
    foreach ( $this->tokenUnits as $tokenUnit ) {
      $result[] = $tokenUnit->toData();
    }
    return $result;
  }

  /**
   * @param array $sendTokenUnits
   * @param Wallet $remainderWallet
   * @param Wallet|null $recipientWallet
   */
  public function splitUnits ( array $sendTokenUnits, Wallet $remainderWallet, ?Wallet $recipientWallet = null ): void {

    // No units supplied, nothing to split
    if ( count( $sendTokenUnits ) === 0 ) {
      return;
    }

    // Init recipient & remainder token units
    $recipientTokenUnits = [];
    $remainderTokenUnits = [];
    foreach ( $this->tokenUnits as $tokenUnit ) {
      if ( in_array( $tokenUnit->id, $sendTokenUnits, true ) ) {
        $recipientTokenUnits[] = $tokenUnit;
      }
      else {
        $remainderTokenUnits[] = $tokenUnit;
      }
    }

    // Reset token units to the sending value
    $this->tokenUnits = $recipientTokenUnits;

    // Set token units to recipient & remainder
    if ( $recipientWallet !== null ) {
      $recipientWallet->tokenUnits = $recipientTokenUnits;
    }

    $remainderWallet->tokenUnits = $remainderTokenUnits;
  }

  /**
   * Split token units across MULTIPLE recipients (N-way sibling of splitUnits).
   *
   * The source retains the SENT union (all units leaving), each recipient gets its own subset,
   * and the remainder keeps the KEPT units (those not assigned to any recipient).
   * $recipientUnitLists is parallel to $recipientWallets. No-op when no units are sent.
   *
   * @param array $recipientUnitLists  per-recipient arrays of token unit IDs
   * @param array $recipientWallets    destination Wallets (parallel to $recipientUnitLists)
   * @param Wallet $remainderWallet    wallet to receive the KEPT units
   */
  public function splitUnitsMulti ( array $recipientUnitLists, array $recipientWallets, Wallet $remainderWallet ): void {

    // Collect the SENT union (id => true). Nothing to split (fungible) -> no-op.
    $sentIds = [];
    foreach ( $recipientUnitLists as $unitList ) {
      foreach ( $unitList as $id ) {
        $sentIds[ $id ] = true;
      }
    }
    if ( count( $sentIds ) === 0 ) {
      return;
    }

    // Each recipient gets its own subset of the source's token units
    foreach ( $recipientWallets as $i => $recipientWallet ) {
      $ids = $recipientUnitLists[ $i ] ?? [];
      $recipientWallet->tokenUnits = array_values( array_filter( $this->tokenUnits,
        static fn( $tokenUnit ) => in_array( $tokenUnit->id, $ids, true ) ) );
    }

    // The remainder keeps everything not sent to any recipient (KEPT)
    $remainderWallet->tokenUnits = array_values( array_filter( $this->tokenUnits,
      static fn( $tokenUnit ) => !isset( $sentIds[ $tokenUnit->id ] ) ) );

    // The source carries the SENT union (the ownership authority the validator reads)
    $this->tokenUnits = array_values( array_filter( $this->tokenUnits,
      static fn( $tokenUnit ) => isset( $sentIds[ $tokenUnit->id ] ) ) );
  }

  /**
   * Creates a remainder wallet from this one. Its OTS version is the higher of this wallet's and
   * $minOtsVersion.
   *
   * @param string $secret
   * @param int $minOtsVersion lowest OTS version for the remainder (1 or 2)
   *
   * @return Wallet
   * @throws SodiumException
   */
  public function createRemainder( string $secret, int $minOtsVersion = 1 ): self {
    $remainderWallet = self::create( $secret, $this->token, $this->batchId, $this->characters, otsVersion: max( $this->otsVersion, static::checkedOtsVersion( $minOtsVersion ) ) );
    $remainderWallet->initBatchId( $this, true );
    return $remainderWallet;
  }

  /**
   * Encrypts bytes for one recipient: {@see encryptMessage()} of their base64 form.
   *
   * @param string $message
   * @param string $recipientPubkey recipient's ML-KEM public key (base64)
   *
   * @return array{cipherText: string, encryptedMessage: string}
   * @throws JsonException|Exception
   */
  public function encryptBinary ( string $message, string $recipientPubkey ): array {
    return $this->encryptMessage( base64_encode( $message ), $recipientPubkey );
  }

  /**
   * @param array{cipherText: string, encryptedMessage: string} $message an envelope from {@see encryptBinary()}
   *
   * @return string|null the bytes, or null when the envelope cannot be read
   * @throws JsonException|Exception
   */
  public function decryptBinary ( array $message ): ?string {
    $decrypt = $this->decryptMessage( $message );

    if ( !is_string( $decrypt ) ) {
      return null;
    }

    $decrypt = base64_decode( $decrypt, true );

    return $decrypt === false ? null : $decrypt;
  }

  /**
   * Encrypts a message for one recipient with the post-quantum ML-KEM + AES-256-GCM envelope
   * `{ cipherText, encryptedMessage }`, as JS Wallet.encryptMessage() does. `$recipientPubkey` is the
   * recipient's ML-KEM public key (base64), e.g. its wallet's `pubkey`.
   *
   * @param mixed $message
   * @param string $recipientPubkey
   *
   * @return array{cipherText: string, encryptedMessage: string}
   * @throws JsonException|Exception
   */
  public function encryptMessage ( mixed $message, string $recipientPubkey ): array {
    return $this->encryptMessageML( $message, $recipientPubkey );
  }

  /**
   * Decrypts an envelope from {@see encryptMessage()} with this wallet's ML-KEM key, as JS
   * Wallet.decryptMessage() does: null when it cannot be read.
   *
   * @param array{cipherText: string, encryptedMessage: string} $encryptedData
   *
   * @return mixed
   * @throws JsonException|Exception
   */
  public function decryptMessage ( array $encryptedData ): mixed {
    return $this->decryptMessageML( $encryptedData );
  }

  /**
   * @param int $saltLength
   *
   * @return string
   */
  protected static function generatePosition ( int $saltLength = 64 ): string {
    return Strings::randomString( $saltLength );
  }

  /**
   * @param string $key
   *
   * @return string
   */
  protected static function generateAddress ( string $key ): string {

    $address = match ( strlen( $key ) ) {
      2048 => Kcore::wotsAddress( $key ),
      8192 => Kcore::wotsAddressV2( $key ),
      default => null,
    };
    if ( $address !== null ) {
      return $address;
    }

    $digestSponge = Crypto\Shake256::init();

    foreach ( Strings::chunkSubstr( $key, 128 ) as $workingFragment ) {
      foreach ( range( 1, 16 ) as $ignored ) {
        $workingFragment = bin2hex( Crypto\Shake256::hash( $workingFragment, 64 ) );
      }

      try {
        $digestSponge->absorb( $workingFragment );
      }
      catch ( Exception $e ) {
        throw new CryptoException( $e->getMessage(), $e->getCode(), $e );
      }
    }

    try {
      return bin2hex( Crypto\Shake256::hash( bin2hex( $digestSponge->squeeze( 1024 ) ), 32 ) );
    }
    catch ( Exception $e ) {
      throw new CryptoException( $e->getMessage(), $e->getCode(), $e );
    }
  }

  /**
   * @param int $otsVersion
   *
   * @return int
   */
  public static function checkedOtsVersion ( int $otsVersion ): int {
    if ( $otsVersion !== 1 && $otsVersion !== 2 ) {
      throw new CryptoException( "KnishIO: unsupported OTS version {$otsVersion}; expected 1 or 2." );
    }
    return $otsVersion;
  }

  /**
   * Sets the OTS version of a wallet that holds no key (e.g. a wallet rebuilt from ledger data).
   * A keyed wallet keeps the version its key was derived at.
   *
   * @param int $otsVersion
   *
   * @return self
   */
  public function setOtsVersion ( int $otsVersion ): self {
    $version = static::checkedOtsVersion( $otsVersion );
    if ( $this->key && $version !== $this->otsVersion ) {
      throw new CryptoException( 'KnishIO: cannot change the OTS version of a keyed wallet.' );
    }
    $this->otsVersion = $version;
    return $this;
  }

  /**
   * The OTS version whose key, derived from secret, token and position, has the given address.
   * Tries `$preferred` first, then the other version.
   *
   * @param string|null $secret
   * @param string $token
   * @param string|null $position
   * @param string|null $address
   * @param int $preferred 1 (default) or 2
   *
   * @return int|null
   * @throws Exception
   */
  public static function detectOtsVersion ( ?string $secret, string $token, ?string $position, ?string $address, int $preferred = 1 ): ?int {
    if ( !$secret || !$position || !$address ) {
      return null;
    }
    $first = static::checkedOtsVersion( $preferred );
    $wanted = strtolower( $address );
    foreach ( [ $first, $first === 1 ? 2 : 1 ] as $otsVersion ) {
      if ( static::generateAddress( static::generateKey( $secret, $token, $position, $otsVersion ) ) === $wanted ) {
        return $otsVersion;
      }
    }
    return null;
  }

  /**
   * The hex number the key derivation reads a position as. A position that is not hex is hashed first
   * (SHAKE256, matching Rust/Kotlin behavior).
   *
   * @param string $position
   *
   * @return string
   */
  public static function positionHex ( string $position ): string {
    return ctype_xdigit( $position ) ? $position : bin2hex( Crypto\Shake256::hash( $position, 32 ) );
  }

  /**
   * Derives the OTS private key: 2048 hex (v1) or 8192 hex (v2)
   *
   * @param string $secret
   * @param string $token
   * @param string $position
   * @param int $otsVersion
   *
   * @return string
   */
  public static function generateKey ( string $secret, string $token, string $position, int $otsVersion = 1 ): string {
    $version = static::checkedOtsVersion( $otsVersion );
    if ( $secret === '' ) {
      throw new CryptoException( 'Wallet::generateKey() - Secret is required!' );
    }
    if ( $position === '' ) {
      throw new CryptoException( 'Wallet::generateKey() - Position is required!' );
    }

    // Normalize non-hex secret via SHAKE256 (matching Rust/Kotlin behavior)
    $secretHex = ctype_xdigit( $secret ) ? $secret : bin2hex( Crypto\Shake256::hash( $secret, 128 ) );
    $positionHex = static::positionHex( $position );

    // Converting secret to bigInt
    // Adding new position to the user secret to produce the indexed key
    $indexedKey = ( new BigInteger( $secretHex, 16 ) )->add( new BigInteger( $positionHex, 16 ) );

    try {
      // Hashing the indexed key to produce the intermediate key
      // Strip leading zeros to match JS BigInt.toString(16) / Rust format!("{:x}")
      $indexedKeyHex = ltrim( $indexedKey->toString( 16 ), '0' ) ?: '0';

      if ( $version === 2 ) {
        // v2 absorbs a domain-tagged, delimited input (lengths below are in bytes)
        $intermediateHex = bin2hex( Crypto\Shake256::hash( 'KnishIO-OTS-v2|' . $indexedKeyHex . '|' . $token, 1024 ) );
        return bin2hex( Crypto\Shake256::hash( $intermediateHex, 4096 ) );
      }

      $intermediateKeySponge = Crypto\Shake256::init()
        ->absorb( $indexedKeyHex );

      if ( $token !== '' ) {
        $intermediateKeySponge->absorb( $token );
      }

      // Hashing the intermediate key to produce the private key
      return bin2hex( Crypto\Shake256::hash( bin2hex( $intermediateKeySponge->squeeze( 1024 ) ), 1024 ) );
    }
    catch ( Exception $e ) {
      throw new CryptoException( $e->getMessage(), $e->getCode(), $e );
    }
  }

  /**
   * @param int|float|string $amount a whole number, see {@see Amount::exact()}
   *
   * @return bool
   */
  public function hasEnoughBalance ( int|float|string $amount ): bool {
    return $this->balance >= Amount::exact( $amount );
  }

  // =============================================================================
  // ML-KEM POST-QUANTUM ENCRYPTION (JavaScript SDK Compatibility)
  // =============================================================================

  /**
   * The strict outbound length guard, shared by every ML-KEM encapsulation entry point.
   *
   * Outbound is where downgrade risk lives: a stale or hostile peer advertising a
   * wrong-length key must not be able to pull this client to another parameter set for data
   * it is SENDING. (Inbound decapsulation is deliberately permissive — see
   * {@see decryptMessageML()}.)
   *
   * @param string $recipientPubkey Recipient's ML-KEM public key (base64)
   *
   * @return void
   */
  private function assertRecipientPubkeyLength( string $recipientPubkey ): void {
    $recipientPubkeyLen = strlen(base64_decode($recipientPubkey, true) ?: '');
    $expectedPkBytes = PostQuantumCrypto::MLKEM_PARAMS[$this->mlKemParameterSet]['pkBytes'];
    if ($recipientPubkeyLen !== $expectedPkBytes) {
      throw new CryptoException(
        "KnishIO: cannot ML-KEM-encrypt — recipient public key is {$recipientPubkeyLen} bytes, " .
        "expected {$expectedPkBytes} (ML-KEM-{$this->mlKemParameterSet}). The peer is not running ML-KEM-{$this->mlKemParameterSet}; " .
        'upgrade the peer, or step this client back to the other parameter set.'
      );
    }
  }

  /**
   * Encrypt a message using ML-KEM post-quantum encryption
   * Compatible with JavaScript SDK encryptMessage() method ({@see encryptMessage()} is this method)
   *
   * CANONICAL cross-SDK ML-KEM envelope: returns `{ cipherText, encryptedMessage }`
   * (b64(KEM ciphertext) + b64(IV‖AES-256-GCM ct‖tag)) — the post-quantum envelope every
   * KnishIO SDK interoperates on (asserted by the cross-platform vector layer + strong
   * cross-validation).
   *
   * @param mixed $message Message to encrypt
   * @param string $recipientPubkey Recipient's ML-KEM public key (base64)
   * @return array{cipherText: string, encryptedMessage: string}
   * @throws JsonException|Exception
   */
  public function encryptMessageML(mixed $message, string $recipientPubkey): array {
    $this->assertRecipientPubkeyLength($recipientPubkey);

    try {
      // Serialize message to JSON string (matches JavaScript)
      $messageString = json_encode($message, JSON_THROW_ON_ERROR);
      $messageBytes = $messageString;

      // Perform ML-KEM encapsulation using real PostQuantumCrypto (Noble bridge)
      $encapsulateResult = PostQuantumCrypto::encapsulate($recipientPubkey);
      $sharedSecretBase64 = $encapsulateResult['sharedSecret'];
      $cipherTextBase64 = $encapsulateResult['ciphertext'];

      // Decode shared secret for AES-GCM encryption
      $sharedSecret = base64_decode($sharedSecretBase64);

      // Encrypt message using AES-GCM with shared secret (matches JavaScript WebCrypto API)
      $iv = random_bytes(12); // 96-bit IV for AES-GCM
      $encryptedContent = $this->encryptWithAESGCM($messageBytes, $sharedSecret, $iv);
      $encryptedMessage = $iv . $encryptedContent; // Prepend IV like JavaScript

      return [
        'cipherText' => $cipherTextBase64,  // Already base64 encoded
        'encryptedMessage' => base64_encode($encryptedMessage)
      ];
    } catch (KcoreUnavailableException $e) {
      // KNISHIO_KCORE=require with no loadable libkcore must fail loudly (JS rethrows KcoreUnavailable)
      throw $e;
    } catch (Exception $e) {
      throw new CryptoException('ML-KEM encryption failed: ' . $e->getMessage());
    }
  }

  /**
   * Decrypt a message using ML-KEM post-quantum decryption
   * Compatible with JavaScript SDK decryptMessage() method ({@see decryptMessage()} is this method)
   *
   * CANONICAL cross-SDK ML-KEM envelope: consumes `{ cipherText, encryptedMessage }` — the
   * post-quantum envelope every KnishIO SDK interoperates on.
   *
   * Inbound is PERMISSIVE: a ciphertext at either parameter set decrypts, provided it is
   * addressed to one of THIS wallet's own ML-KEM identities. The 64-byte seed is
   * parameter-set-independent, so the other identity is derived on demand and its private key
   * is released with this call's scope — never cached on the wallet. Outbound encapsulation
   * stays STRICT ({@see encryptMessageML()}): reading a 768 record we own downgrades nothing,
   * because that message's confidentiality was fixed at 768 by its sender, but encapsulating
   * at 768 would.
   *
   * @param array{cipherText: string, encryptedMessage: string} $encryptedData
   * @return mixed Decrypted message
   * @throws JsonException|Exception
   */
  public function decryptMessageML(array $encryptedData): mixed {
    try {
      $cipherTextBytes = base64_decode($encryptedData['cipherText'], true);
      if ($cipherTextBytes === false) {
        return null;
      }

      // Use this wallet's ML-KEM private key for decapsulation
      if (!$this->mlkemPrivateKey) {
        throw new Exception('ML-KEM private key not available');
      }
      $decapsPrivkey = $this->mlkemPrivateKey;

      $configuredCtBytes = PostQuantumCrypto::MLKEM_PARAMS[$this->mlKemParameterSet]['ctBytes'];
      if (strlen($cipherTextBytes) !== $configuredCtBytes) {
        $otherSet = $this->mlKemParameterSet === 1024 ? 768 : 1024;
        if (strlen($cipherTextBytes) !== PostQuantumCrypto::MLKEM_PARAMS[$otherSet]['ctBytes']) {
          return null;
        }
        // A ciphertext at the OTHER parameter set, addressed to this wallet's other identity:
        // derive that identity on demand and let its private key die with this call.
        $decapsPrivkey = $this->deriveMlKemKeypair($otherSet)['privkey'];
      }

      // Decode encryptedMessage (IV + encrypted content)
      $encryptedMessage = base64_decode($encryptedData['encryptedMessage']);

      // Perform ML-KEM decapsulation using real PostQuantumCrypto (Noble bridge)
      // cipherText is already base64 encoded in the encrypted data
      $sharedSecretBase64 = PostQuantumCrypto::decapsulate($encryptedData['cipherText'], $decapsPrivkey);
      $sharedSecret = base64_decode($sharedSecretBase64);
      unset($decapsPrivkey);

      // Extract IV and encrypted content (matches JavaScript)
      if (strlen($encryptedMessage) < 12) {
        throw new Exception('Invalid encrypted message format');
      }

      $iv = substr($encryptedMessage, 0, 12);
      $encryptedContent = substr($encryptedMessage, 12);

      // Decrypt using real AES-GCM with shared secret (matches JavaScript)
      $decryptedBytes = $this->decryptWithAESGCM($encryptedContent, $sharedSecret, $iv);

      // Convert back to JSON (matches JavaScript)
      return json_decode($decryptedBytes, true, 512, JSON_THROW_ON_ERROR);

    } catch (KcoreUnavailableException $e) {
      // KNISHIO_KCORE=require with no loadable libkcore must fail loudly, not read as a bad ciphertext
      throw $e;
    } catch (Exception $e) {
      error_log('Wallet::decryptMessageML() - Decryption failed: ' . $e->getMessage());
      return null;
    }
  }

  /**
   * Encrypt data using AES-GCM with shared secret (matches JavaScript WebCrypto API)
   */
  private function encryptWithAESGCM(string $message, string $sharedSecret, string $iv): string {
    // Use real AES-256-GCM encryption to match JavaScript
    $tag = null;
    $encrypted = openssl_encrypt(
      $message,
      'aes-256-gcm',
      $sharedSecret,
      OPENSSL_RAW_DATA,
      $iv,
      $tag
    );
    
    if ($encrypted === false) {
      throw new Exception('AES-GCM encryption failed');
    }
    
    // Append authentication tag (matches JavaScript GCM behavior)
    return $encrypted . $tag;
  }
  
  /**
   * Decrypt data using AES-GCM with shared secret (matches JavaScript WebCrypto API)
   */
  private function decryptWithAESGCM(string $ciphertext, string $sharedSecret, string $iv): string {
    // Extract authentication tag (last 16 bytes for GCM)
    if (strlen($ciphertext) < 16) {
      throw new Exception('Invalid ciphertext: too short for GCM tag');
    }
    
    $encryptedData = substr($ciphertext, 0, -16);
    $tag = substr($ciphertext, -16);
    
    // Use real AES-256-GCM decryption to match JavaScript
    $decrypted = openssl_decrypt(
      $encryptedData,
      'aes-256-gcm', 
      $sharedSecret,
      OPENSSL_RAW_DATA,
      $iv,
      $tag
    );
    
    if ($decrypted === false) {
      throw new Exception('AES-GCM decryption failed');
    }
    
    return $decrypted;
  }
  
  /**
   * Legacy method for backward compatibility (now redirects to AES-GCM)
   */
  private function encryptWithSharedSecret(string $message, string $sharedSecret, string $iv): string {
    return $this->encryptWithAESGCM($message, $sharedSecret, $iv);
  }

  /**
   * Legacy method for backward compatibility (now redirects to AES-GCM)
   */
  private function decryptWithSharedSecret(string $ciphertext, string $sharedSecret, string $iv): string {
    return $this->decryptWithAESGCM($ciphertext, $sharedSecret, $iv);
  }

  /**
   * Encrypt message for multiple recipients using ML-KEM
   * Returns array with recipient pubkey hash as key
   *
   * @param mixed $message Message to encrypt
   * @param string ...$pubkeys Recipient public keys
   * @return array Encrypted messages keyed by pubkey hash
   * @throws Exception
   */
  public function encryptMessageMLMulti(mixed $message, string ...$pubkeys): array {
    if (!$this->soda) {
      throw new CryptoException('To use encryption, the wallet must be initialized with a secret argument.');
    }

    $encrypt = [];
    foreach ($pubkeys as $pubkey) {
      $hash = $this->soda->shortHash($pubkey);
      $encrypt[$hash] = $this->encryptMessageML($message, $pubkey);
    }

    return $encrypt;
  }

  /**
   * Decrypt message from multi-recipient encrypted data
   * Automatically finds this wallet's encrypted message by pubkey hash
   *
   * @param array $multiEncryptedData Multi-recipient encrypted data from encryptMessageMLMulti()
   * @return mixed Decrypted message
   * @throws Exception
   */
  public function decryptMessageMLMulti(array $multiEncryptedData): mixed {
    if (!$this->soda) {
      throw new CryptoException('To use encryption, the wallet must be initialized with a secret argument.');
    }

    // Calculate hash of our own pubkey
    $ourHash = $this->soda->shortHash($this->pubkey);

    // Find our encrypted message
    if (!isset($multiEncryptedData[$ourHash])) {
      throw new CryptoException('No encrypted message found for this wallet');
    }

    // Decrypt our message
    return $this->decryptMessageML($multiEncryptedData[$ourHash]);
  }

  /**
   * Canonical cross-SDK `hashShare` — the map key under which an ML-KEM envelope is stored for
   * a recipient pubkey. Byte-matches the Rust validator's `hash_share` and the JS/Kotlin
   * `hashShare`: standard (RFC-4648) base64 of the first 8 bytes of SHAKE256(pubkey-as-UTF-8).
   *
   * Deliberately NOT {@see Soda::shortHash()}, which encodes via BaseX (a big-integer base
   * conversion, not RFC-4648) and therefore does NOT interoperate with the validator/other SDKs.
   *
   * @param string $pubkey Recipient ML-KEM public key (base64 string)
   * @return string
   * @throws Exception
   */
  public function hashShare ( string $pubkey ): string {
    return base64_encode( Crypto\Shake256::hash( $pubkey, 8 ) );
  }

  /**
   * Encrypt a message into the canonical single-recipient ML-KEM `CipherHash` envelope:
   * `{ "<hashShare(pubkey)>": { cipherText, encryptedMessage } }`. This is the wire shape the
   * validator's `CipherHash` handler decrypts (and that JS/Kotlin `encryptStringML` produce).
   *
   * @param mixed $message
   * @param string $pubkey Recipient ML-KEM public key (base64)
   * @return array
   * @throws JsonException|Exception
   */
  public function encryptStringML ( mixed $message, string $pubkey ): array {
    return [ $this->hashShare( $pubkey ) => $this->encryptMessageML( $message, $pubkey ) ];
  }

  /**
   * Decrypt the canonical ML-KEM `CipherHash` envelope addressed to THIS wallet: looks up the
   * entry keyed by `hashShare($this->pubkey)` and decrypts it with this wallet's ML-KEM private
   * key. Mirrors the JS/Kotlin `decryptMyMessageML`.
   *
   * Inbound permissive (see {@see decryptMessageML()}): a pre-bump sender addressed the
   * envelope to the hash share of our OTHER parameter set's public key, so that identity's
   * share is derived on demand and tried second. Without this the length dispatch in
   * {@see decryptMessageML()} is unreachable on the transport path.
   *
   * @param array $map `{ "<hashShare(pubkey)>": { cipherText, encryptedMessage } }`
   * @return mixed Decrypted message
   * @throws JsonException|Exception
   */
  public function decryptMyMessageML ( array $map ): mixed {
    if ( $this->pubkey === null ) {
      throw new CryptoException( 'ML-KEM public key not available on this wallet.' );
    }
    $key = $this->hashShare( $this->pubkey );
    if ( !array_key_exists( $key, $map ) ) {
      $otherSet = $this->mlKemParameterSet === 1024 ? 768 : 1024;
      $key = $this->hashShare( $this->deriveMlKemKeypair( $otherSet )[ 'pubkey' ] );
    }
    if ( !array_key_exists( $key, $map ) ) {
      throw new CryptoException( 'No ML-KEM envelope found for this wallet.' );
    }
    return $this->decryptMessageML( $map[ $key ] );
  }

  /**
   * Encrypt binary data using ML-KEM
   * Does not JSON encode - encrypts raw bytes directly
   *
   * @param string $binaryData Binary data to encrypt
   * @param string $recipientPubkey Recipient's ML-KEM public key
   * @return array Encrypted data structure
   * @throws Exception
   */
  public function encryptBinaryML(string $binaryData, string $recipientPubkey): array {
    $this->assertRecipientPubkeyLength($recipientPubkey);

    try {
      // For binary data, use raw bytes without JSON encoding
      $messageBytes = $binaryData;

      // Perform ML-KEM encapsulation
      $encapsulateResult = PostQuantumCrypto::encapsulate($recipientPubkey);
      $sharedSecretBase64 = $encapsulateResult['sharedSecret'];
      $cipherTextBase64 = $encapsulateResult['ciphertext'];

      // Decode shared secret for AES-GCM encryption
      $sharedSecret = base64_decode($sharedSecretBase64);

      // Encrypt binary data using AES-GCM
      $iv = random_bytes(12); // 96-bit IV for AES-GCM
      $encryptedContent = $this->encryptWithAESGCM($messageBytes, $sharedSecret, $iv);
      $encryptedMessage = $iv . $encryptedContent; // Prepend IV

      return [
        'cipherText' => $cipherTextBase64,
        'encryptedMessage' => base64_encode($encryptedMessage),
        'isBinary' => true  // Flag to indicate binary data
      ];
    } catch (KcoreUnavailableException $e) {
      throw $e;
    } catch (Exception $e) {
      throw new CryptoException('ML-KEM binary encryption failed: ' . $e->getMessage());
    }
  }

  /**
   * Decrypt binary data using ML-KEM
   * Returns raw bytes without JSON decoding
   *
   * Inbound permissive on the same terms as {@see decryptMessageML()}: a ciphertext at either
   * parameter set decrypts, provided it is addressed to one of this wallet's own identities.
   *
   * @param array $encryptedData Encrypted data structure
   * @return string Decrypted binary data
   * @throws Exception
   */
  public function decryptBinaryML(array $encryptedData): string {
    try {
      // Decode encryptedMessage (IV + encrypted content)
      $encryptedMessage = base64_decode($encryptedData['encryptedMessage']);

      // Use this wallet's ML-KEM private key for decapsulation
      if (!$this->mlkemPrivateKey) {
        throw new Exception('ML-KEM private key not available');
      }
      $decapsPrivkey = $this->mlkemPrivateKey;

      $cipherTextBytes = base64_decode($encryptedData['cipherText'], true);
      $configuredCtBytes = PostQuantumCrypto::MLKEM_PARAMS[$this->mlKemParameterSet]['ctBytes'];
      if ($cipherTextBytes !== false && strlen($cipherTextBytes) !== $configuredCtBytes) {
        $otherSet = $this->mlKemParameterSet === 1024 ? 768 : 1024;
        if (strlen($cipherTextBytes) === PostQuantumCrypto::MLKEM_PARAMS[$otherSet]['ctBytes']) {
          $decapsPrivkey = $this->deriveMlKemKeypair($otherSet)['privkey'];
        }
      }

      // Perform ML-KEM decapsulation
      $sharedSecretBase64 = PostQuantumCrypto::decapsulate($encryptedData['cipherText'], $decapsPrivkey);
      $sharedSecret = base64_decode($sharedSecretBase64);
      unset($decapsPrivkey);

      // Extract IV and encrypted content
      if (strlen($encryptedMessage) < 12) {
        throw new Exception('Invalid encrypted message format');
      }

      $iv = substr($encryptedMessage, 0, 12);
      $encryptedContent = substr($encryptedMessage, 12);

      // Decrypt using AES-GCM and return raw bytes (no JSON decoding)
      return $this->decryptWithAESGCM($encryptedContent, $sharedSecret, $iv);

    } catch (KcoreUnavailableException $e) {
      throw $e;
    } catch (Exception $e) {
      error_log('Wallet::decryptBinaryML() - Decryption failed: ' . $e->getMessage());
      throw new CryptoException('ML-KEM binary decryption failed: ' . $e->getMessage());
    }
  }

}
