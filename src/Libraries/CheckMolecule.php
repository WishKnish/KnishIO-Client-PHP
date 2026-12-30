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

namespace WishKnish\KnishIO\Client\Libraries;

use Illuminate\Support\Facades\Log;
use JsonException;
use SodiumException;
use WishKnish\KnishIO\Client\Atom;
use WishKnish\KnishIO\Client\AtomMeta;
use WishKnish\KnishIO\Client\Exception\CryptoException;
use WishKnish\KnishIO\Client\Exception\MetaMissingException;
use WishKnish\KnishIO\Client\Exception\MoleculeAtomIndexException;
use WishKnish\KnishIO\Client\Exception\MoleculeAtomsMissingException;
use WishKnish\KnishIO\Client\Exception\MoleculeHashMismatchException;
use WishKnish\KnishIO\Client\Exception\MoleculeHashMissingException;
use WishKnish\KnishIO\Client\Exception\MoleculeSignatureMalformedException;
use WishKnish\KnishIO\Client\Exception\MoleculeSignatureMismatchException;
use WishKnish\KnishIO\Client\Exception\PolicyInvalidException;
use WishKnish\KnishIO\Client\Exception\TokenTypeException;
use WishKnish\KnishIO\Client\Exception\TransferBalanceException;
use WishKnish\KnishIO\Client\Exception\TransferMalformedException;
use WishKnish\KnishIO\Client\Exception\TransferMismatchedException;
use WishKnish\KnishIO\Client\Exception\TransferRemainderException;
use WishKnish\KnishIO\Client\Exception\TransferToSelfException;
use WishKnish\KnishIO\Client\Exception\TransferUnbalancedException;
use WishKnish\KnishIO\Client\Exception\WalletBatchException;
use WishKnish\KnishIO\Client\Libraries\Crypto\Shake256;
use WishKnish\KnishIO\Client\MoleculeStructure;
use WishKnish\KnishIO\Client\Meta;
use WishKnish\KnishIO\Client\Wallet;

/**
 * Class CheckMolecule
 *
 * @package WishKnish\KnishIO\Client\Libraries
 */
class CheckMolecule {

  /**
   * @param MoleculeStructure $molecule
   */
  public function __construct ( private readonly MoleculeStructure $molecule ) {

    // No molecular hash?
    if ( $molecule->molecularHash === null ) {
      throw new MoleculeHashMissingException();
    }

    // No atoms?
    if ( empty( $molecule->atoms ) ) {
      throw new MoleculeAtomsMissingException();
    }

    // Check atom indexes
    foreach ( $this->molecule->atoms as $atom ) {
      if ( null === $atom->index ) {
        throw new MoleculeAtomIndexException();
      }
    }
  }

  /**
   * @param Wallet|null $fromWallet
   *
   * @throws JsonException
   * @throws SodiumException
   */
  public function verify ( ?Wallet $fromWallet = null ): void {
    $this->molecularHash();
    $this->ots();
    $this->contents( $fromWallet );
  }

  /**
   * The checks that need no signature
   *
   * @param Wallet|null $fromWallet
   *
   * @throws JsonException
   */
  public function contents ( ?Wallet $fromWallet = null ): void {
    $this->continuId();
    $this->isotopeM();
    $this->isotopeR();
    $this->isotopeP();
    $this->isotopeA();
    $this->isotopeC();
    $this->isotopeF();
    $this->isotopeVB( $fromWallet );
    $this->isotopeT();
    $this->isotopeI();
    $this->isotopeU();
    $this->batchId();
  }

  /**
   * Check batch ID
   */
  public function batchId (): void {

    /** @var Atom $sourceAtom */
    $sourceAtom = $this->molecule->atoms[ 0 ];
    if ( $sourceAtom->isotope === 'V' && $sourceAtom->batchId !== null ) {

      /** @var Atom[] $atoms */
      $atoms = $this->molecule->getIsotopes( 'V' );
      $remainderAtom = $atoms[ count( $atoms ) - 1 ];

      if ( $sourceAtom->batchId !== $remainderAtom->batchId ) {
        throw new WalletBatchException( 'Source batch ID is not equal to the remainder one.' );
      }

      array_walk( $atoms, static function ( Atom $atom ) {
        if ( $atom->batchId === null ) {
          throw new WalletBatchException( 'Batch ID can not be null.' );
        }
      } );
    }
  }

  /**
   * @throws JsonException
   */
  public function isotopeR (): void {

    /** @var Atom $atom */
    foreach ( $this->molecule->getIsotopes( 'R' ) as $atom ) {

      $metas = $atom->aggregatedMeta();

      if ( array_key_exists( 'policy', $metas ) ) {
        $policy = json_decode( $metas[ 'policy' ], true, 512, JSON_THROW_ON_ERROR );

        if ( !array_every( array_keys( $policy ), static fn( $value ) => in_array( $value, [
          'read',
          'write'
        ], true ) ) ) {
          throw new MetaMissingException( 'Check::isotopeR() - Mixing rules with politics!' );
        }
      }

      if ( array_key_exists( 'rule', $metas ) && $metas[ 'rule' ] !== null && $metas[ 'rule' ] !== '' ) {

        // JS CheckMolecule.isotopeR(): a JSON array of rules, each one valid for Rule.toObject()
        $rules = json_decode( $metas[ 'rule' ], false, 512, JSON_THROW_ON_ERROR );

        if ( !is_array( $rules ) ) {
          throw new MetaMissingException( 'Check::isotopeR() - Incorrect rule format!' );
        }

        foreach ( $rules as $rule ) {
          Rule::normalize( $rule );
        }

        if ( count( $rules ) < 1 ) {
          throw new MetaMissingException( 'Check::isotopeR() - No rules!' );
        }
      }
    }
  }

  /**
   * Check isotope P (peering): USER token and a peerHost meta (JS CheckMolecule.isotopeP())
   */
  public function isotopeP (): void {

    /** @var Atom $atom */
    foreach ( $this->molecule->getIsotopes( 'P' ) as $atom ) {

      if ( $atom->token !== 'USER' ) {
        throw new TokenTypeException( 'Check::isotopeP() - "' . $atom->token . '" is not a valid Token slug for "' . $atom->isotope . '" isotope Atoms!' );
      }

      $metas = $atom->aggregatedMeta();

      if ( ( $metas[ 'peerHost' ] ?? null ) === null || $metas[ 'peerHost' ] === '' ) {
        throw new MetaMissingException( 'Check::isotopeP() - Required meta field "peerHost" is missing!' );
      }
    }
  }

  /**
   * Check isotope A (append request): USER token, metaType, metaId and an action meta
   * (JS CheckMolecule.isotopeA())
   */
  public function isotopeA (): void {

    /** @var Atom $atom */
    foreach ( $this->molecule->getIsotopes( 'A' ) as $atom ) {

      if ( $atom->token !== 'USER' ) {
        throw new TokenTypeException( 'Check::isotopeA() - "' . $atom->token . '" is not a valid Token slug for "' . $atom->isotope . '" isotope Atoms!' );
      }

      if ( $atom->metaType === null || $atom->metaType === '' ) {
        throw new MetaMissingException( 'Check::isotopeA() - Required field "metaType" is missing!' );
      }

      if ( $atom->metaId === null || $atom->metaId === '' ) {
        throw new MetaMissingException( 'Check::isotopeA() - Required field "metaId" is missing!' );
      }

      $metas = $atom->aggregatedMeta();

      if ( ( $metas[ 'action' ] ?? null ) === null || $metas[ 'action' ] === '' ) {
        throw new MetaMissingException( 'Check::isotopeA() - Required meta field "action" is missing!' );
      }
    }
  }

  /**
   * Check ContinuID
   */
  public function continuId (): void {

    /** @var Atom $atom */
    $atom = reset( $this->molecule->atoms );

    if ( $atom->token === 'USER' && count( $this->molecule->getIsotopes( 'I' ) ) < 1 ) {
      throw new MoleculeAtomsMissingException( 'Missing atom ContinuID' );
    }

  }

  /**
   * Check isotope T
   */
  public function isotopeT (): void {

    /** @var Atom $atom */
    foreach ( $this->molecule->getIsotopes( 'T' ) as $atom ) {

      $meta = $atom->aggregatedMeta();
      $metaType = strtolower( ( string ) $atom->metaType );

      // Check required meta keys closure
      $checkRequiredMetaKeys = static function ( array $keys ) use ( $meta ) {
        foreach ( $keys as $key ) {
          if ( !array_key_exists( $key, $meta ) || empty( $meta[ $key ] ) ) {
            throw new MetaMissingException( 'No or not defined "' . $key . '" in meta' );
          }
        }
      };

      if ( $metaType === 'wallet' ) {
        $checkRequiredMetaKeys( [
          'position',
          'bundle'
        ] );
      }

      $checkRequiredMetaKeys( [ 'token' ] );

      if ( $atom->token !== 'USER' ) {
        throw new TokenTypeException( 'Invalid token name for ' . $atom->isotope . ' isotope' );
      }

      if ( $atom->index !== 0 ) {
        throw new MoleculeAtomIndexException( 'Invalid isotope "' . $atom->isotope . '" index' );
      }
    }
  }

  /**
   * Check isotope C
   */
  public function isotopeC (): void {

    /** @var Atom $atom */
    foreach ( $this->molecule->getIsotopes( 'C' ) as $atom ) {

      if ( $atom->token !== 'USER' ) {
        throw new TokenTypeException( 'Invalid token name for ' . $atom->isotope . ' isotope' );
      }

      if ( $atom->index !== 0 ) {
        throw new MoleculeAtomIndexException( 'Invalid isotope "' . $atom->isotope . '" index' );
      }
    }
  }

  /**
   * Check isotope I
   */
  public function isotopeI (): void {

    /** @var Atom $atom */
    foreach ( $this->molecule->getIsotopes( 'I' ) as $atom ) {

      if ( $atom->token !== 'USER' ) {
        throw new TokenTypeException( 'Invalid token name for ' . $atom->isotope . ' isotope' );
      }

      if ( $atom->index === 0 ) {
        throw new MoleculeAtomIndexException( 'Invalid isotope "' . $atom->isotope . '" index' );
      }
    }
  }

  /**
   * Check isotope U
   */
  public function isotopeU (): void {

    /** @var Atom $atom */
    foreach ( $this->molecule->getIsotopes( 'U' ) as $atom ) {

      // AUTH: fresh-wallet authorization; USER: re-authorization signed from the ContinuID pointer.
      if ( !in_array( $atom->token, [ 'AUTH', 'USER' ], true ) ) {
        throw new TokenTypeException( 'Invalid token name for ' . $atom->isotope . ' isotope' );
      }

      if ( $atom->index !== 0 ) {
        throw new MoleculeAtomIndexException( 'Invalid isotope "' . $atom->isotope . '" index' );
      }
    }
  }

  /**
   * Check isotope M
   */
  public function isotopeM (): void {

    /** @var Atom $atom */
    foreach ( $this->molecule->getIsotopes( 'M' ) as $atom ) {

      if ( empty( $atom->meta ) ) {
        throw new MetaMissingException();
      }

      if ( $atom->token !== 'USER' ) {
        throw new TokenTypeException( 'Invalid token name for ' . $atom->isotope . ' isotope' );
      }

      // Read/write policies name meta keys of this atom and list bundle hashes, "all" or "self"
      // (JS CheckMolecule.isotopeM())
      $metas = $atom->aggregatedMeta();

      foreach ( [ 'readPolicy', 'writePolicy' ] as $key ) {
        $policy = $metas[ $key ] ?? null;

        if ( $policy === null || $policy === '' ) {
          continue;
        }

        $policy = json_decode( $policy, true, 512, JSON_THROW_ON_ERROR );

        if ( !is_array( $policy ) ) {
          continue;
        }

        foreach ( $policy as $policyName => $policyValue ) {
          $policyName = (string) $policyName;

          if ( in_array( $policyName, [ 'readPolicy', 'writePolicy' ], true ) ) {
            continue;
          }

          if ( !array_key_exists( $policyName, $metas ) ) {
            throw new PolicyInvalidException( $policyName . ' is missing from the meta.' );
          }

          if ( !is_array( $policyValue ) ) {
            throw new PolicyInvalidException( $policyName . ' policy is not a list.' );
          }

          foreach ( $policyValue as $value ) {
            if ( !( is_string( $value ) && Crypto::isBundleHash( $value ) ) && !in_array( $value, [ 'all', 'self' ], true ) ) {
              throw new PolicyInvalidException( ( is_scalar( $value ) ? (string) $value : json_encode( $value ) ) . ' does not correspond to the format of the policy.' );
            }
          }
        }
      }
    }
  }

  /**
   * Check isotope F (fusion): each F atom references a wallet bundle and carries a non-negative
   * value, and the V and F values together sum to zero. Mirrors JS CheckMolecule.isotopeF().
   */
  public function isotopeF (): void {

    $fAtoms = $this->molecule->getIsotopes( 'F' );
    if ( !$fAtoms ) {
      return;
    }

    /** @var Atom $atom */
    foreach ( $fAtoms as $atom ) {
      if ( $atom->metaType !== 'walletBundle' ) {
        throw new MetaMissingException( 'Check::isotopeF() - F-isotope atoms must have metaType "walletBundle"!' );
      }
      // Not empty(): "0" is a valid metaId, as JS `!atom.metaId` treats it (see isotopeVB()).
      if ( $atom->metaId === null || $atom->metaId === '' ) {
        throw new MetaMissingException( 'Check::isotopeF() - F-isotope atoms must have a metaId!' );
      }
      if ( !is_numeric( $atom->value ) ) {
        throw new TransferMalformedException( 'Check::isotopeF() - F-isotope atom value is not a valid number!' );
      }
      if ( $atom->getValue() < 0 ) {
        throw new TransferMalformedException( 'Check::isotopeF() - F-isotope atom value must not be negative!' );
      }
    }

    $vAtoms = $this->molecule->getIsotopes( 'V' );
    if ( $vAtoms ) {
      $values = array_map( static fn( Atom $atom ) => $atom->getValue(), array_merge( $vAtoms, $fAtoms ) );
      if ( self::signOfSum( $values ) !== 0 ) {
        throw new TransferUnbalancedException( 'Check::isotopeF() - V+F atom values do not balance to zero!' );
      }
    }
  }

  /**
   * Sign of the sum of atom values: exact for whole numbers, however large the sum gets. With a
   * fractional value among them they are added as floats, as JS does, and a whole number a float
   * cannot hold is malformed.
   *
   * @param array<int|float> $values
   *
   * @return int -1, 0 or 1
   */
  private static function signOfSum ( array $values ): int {
    if ( !array_filter( $values, is_float( ... ) ) ) {
      return Amount::sum( $values )->cmp( 0 ) <=> 0;
    }
    foreach ( $values as $value ) {
      if ( abs( $value ) > Amount::MAX_SAFE_FLOAT ) {
        throw new TransferMalformedException( 'Value ' . $value . ' cannot be added to a fractional value exactly.' );
      }
    }
    return array_sum( $values ) <=> 0;
  }

  /**
   * Verification of V, B isotope molecules checks to make sure that:
   * 1. we're sending and receiving the same token
   * 2. we're only subtracting on the first atom
   *
   * @param Wallet|null $senderWallet
   */
  public function isotopeVB ( ?Wallet $senderWallet = null ): void {

    // Get atoms with V OR B isotopes
    $atoms = $this->molecule->getIsotopes( [
      'V',
      'B'
    ] );

    // V & B isotopes does not found
    if ( !$atoms ) {
      return;
    }

    // B-isotope atoms must reference a wallet bundle (metaType 'walletBundle' + metaId).
    // Mirrors isotopeB() in JS/Python/Rust/Kotlin. The conservation loop below already
    // sums V+B together correctly, but it never validated a B atom's meta shape on its
    // own — a B atom with a bogus/missing metaType passed straight through unchecked.
    foreach ( $this->molecule->getIsotopes( 'B' ) as $bAtom ) {
      if ( $bAtom->metaType !== 'walletBundle' ) {
        throw new MetaMissingException( 'Check::isotopeVB() - B-isotope atoms must have metaType "walletBundle"!' );
      }
      // Deliberately not empty(): PHP's empty() is true for the string "0", so a metaId
      // of "0" would be rejected here while JS's `!atom.metaId` accepts it. Matching JS
      // exactly matters — a molecule valid in one SDK and invalid in another is the class
      // of divergence this whole check exists to prevent.
      if ( $bAtom->metaId === null || $bAtom->metaId === '' ) {
        throw new MetaMissingException( 'Check::isotopeVB() - B-isotope atoms must have a metaId!' );
      }
    }

    // Grabbing the first atom
    /** @var Atom $firstAtom */
    $firstAtom = $atoms[ 0 ];

    // Fusion: the V atoms alone are short by the F atom's value; isotopeF() checks V+F conservation.
    $hasFusion = count( $this->molecule->getIsotopes( 'F' ) ) > 0;

    // A 2-atom V molecule: same token, a non-negative credit, and the two values sum to zero.
    // Fusion molecules (2 V + 1 F) take the general rules below, as in JS CheckMolecule.isotopeV().
    if ( !$hasFusion && $firstAtom->isotope === 'V' && count( $atoms ) === 2 ) {

      /** @var Atom $endAtom */
      $endAtom = end( $atoms );

      if ( $firstAtom->token !== $endAtom->token ) {
        throw new TransferMismatchedException();
      }

      if ( $endAtom->getValue() < 0 ) {
        throw new TransferMalformedException();
      }

      // Conservation (JS CheckMolecule.isotopeV): the two values must sum to zero.
      if ( self::signOfSum( [ $firstAtom->getValue(), $endAtom->getValue() ] ) !== 0 ) {
        throw new TransferUnbalancedException();
      }

      return;
    }

    // Looping through each V-isotope atom
    $values = [];

    /** @var Atom $vAtom */
    foreach ( $atoms as $index => $vAtom ) {

      $value = $vAtom->getValue();

      // Making sure all V atoms of the same token
      if ( $vAtom->token !== $firstAtom->token ) {
        throw new TransferMismatchedException();
      }

      // Checking non-primary atoms
      if ( $index > 0 ) {

        // Negative V atom in a non-primary position?
        if ( $value < 0 ) {
          throw new TransferMalformedException();
        }

        // Cannot be sending and receiving from the same address
        if ( $vAtom->walletAddress === $firstAtom->walletAddress && // Check wallet address
          !( $firstAtom->isotope === 'B' && $vAtom->isotope === 'B' ) // BVB transaction, do not check wallet address
        ) {
          throw new TransferToSelfException();
        }
      }

      $values[] = $value;
    }

    // All atoms must sum to zero for a balanced transaction
    if ( !$hasFusion && self::signOfSum( $values ) !== 0 ) {
      throw new TransferUnbalancedException();
    }

    // If we're provided with a senderWallet argument, we can perform additional checks
    if ( $senderWallet ) {

      $remainder = self::signOfSum( [ $senderWallet->balance, $values[ 0 ] ] );

      // Is there enough balance to send?
      if ( $remainder < 0 ) {
        throw new TransferBalanceException();
      }

      // The source atom debits the whole balance
      if ( !$hasFusion && $remainder !== 0 ) {
        throw new TransferRemainderException();
      }

    }
    // Without a sender wallet only the conservation check above applies: the validator and
    // served-molecule checks verify transfers this way, and a transfer's last V atom is its
    // remainder, which is normally non-zero.
  }

  /**
   * Verifies if the hash of all the atoms matches the molecular hash to ensure content has not been messed with
   */
  public function molecularHash (): void {
    if ( $this->molecule->molecularHash !== Atom::hashAtoms( $this->molecule->atoms ) ) {
      throw new MoleculeHashMismatchException();
    }
  }

  /**
   * This section describes the function DecodeOtsFragments(Om, Hm), which is used to transform a collection
   * of signature fragments Om and a molecular hash Hm into a single-use wallet address to be matched against
   * the sender’s address.
   *
   * @throws CryptoException|MoleculeHashMissingException|MoleculeAtomsMissingException|MoleculeSignatureMalformedException|MoleculeSignatureMismatchException
   * @throws SodiumException
   */
  public function ots (): void {

    // Only a 64-symbol base-17 molecular hash can carry a signature
    if ( !Crypto::isSignableHash( $this->molecule->molecularHash ?? null ) ) {
      throw new MoleculeSignatureMalformedException();
    }

    // Determine first atom
    /** @var Atom $firstAtom */
    $firstAtom = reset( $this->molecule->atoms );

    // Rebuilding OTS out of all the atoms
    $ots = '';

    /** @var Atom $atom */
    foreach ( $this->molecule->atoms as $atom ) {
      $ots .= $atom->otsFragment ?? '';
    }

    // 2048 hex (v1) or 8192 hex (v2) as-is; anything else must be strict base64
    $length = strlen( $ots );
    if ( $length !== 2048 && $length !== 8192 ) {
      $raw = base64_decode( $ots, true );
      if ( $raw === false ) {
        throw new MoleculeSignatureMalformedException();
      }
      $ots = bin2hex( $raw );
      $length = strlen( $ots );
      if ( $length !== 2048 && $length !== 8192 ) {
        throw new MoleculeSignatureMalformedException();
      }
    }

    // Key fragments
    $keyFragments = $this->molecule->signatureFragments( $ots, false );

    // Absorb the hashed Kk into the sponge to receive the digest Dk
    $digest = bin2hex( Shake256::hash( $keyFragments, 1024 ) );

    // Squeeze the sponge to retrieve a 128 byte (64 character) string that should match the sender’s wallet address
    $address = bin2hex( Shake256::hash( $digest, 32 ) );

    // Check the first atom's wallet: is what the molecule must be signed with
    if ( $address !== $firstAtom->walletAddress ) {
      throw new MoleculeSignatureMismatchException();
    }
  }

  /**
   * Atom versions a molecule served without its atom versions may have been hashed with, in retry order.
   */
  private const UNSERVED_ATOM_VERSIONS = [ '4', '3' ];

  /**
   * Normalizes a served createdAt to the millisecond string the molecule was hashed with: an integer
   * becomes its decimal string, an RFC 3339 timestamp becomes epoch milliseconds (fraction truncated
   * to 3 digits, offset applied), null or "" becomes null, anything else is returned unchanged.
   *
   * @param mixed $value
   *
   * @return string|null
   */
  public static function toSignedTimestamp ( mixed $value ): ?string {
    if ( $value === null || $value === '' ) {
      return null;
    }
    if ( is_int( $value ) ) {
      return (string) $value;
    }
    if ( !is_string( $value ) ) {
      return static::scalarString( $value );
    }
    if ( !preg_match( '/^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2})(?:\.(\d+))?(Z|[+-]\d{2}:\d{2})$/D', $value, $parts ) ) {
      return $value;
    }
    try {
      $micros = substr( str_pad( $parts[ 2 ], 6, '0' ), 0, 6 );
      $date = new \DateTimeImmutable( $parts[ 1 ] . '.' . $micros . $parts[ 3 ] );
    }
    catch ( \Exception ) {
      return $value;
    }
    // An out-of-range field (month 13, February 30) parses with a warning instead of failing
    $errors = \DateTimeImmutable::getLastErrors();
    if ( $errors !== false && ( $errors[ 'warning_count' ] > 0 || $errors[ 'error_count' ] > 0 ) ) {
      return $value;
    }
    return (string) ( $date->getTimestamp() * 1000 + intdiv( (int) $date->format( 'u' ), 1000 ) );
  }

  /**
   * Builds a molecule from GraphQL `Molecule` data as a validator serves it (bundleHash, tokenSlug,
   * metasJson, RFC 3339 createdAt).
   *
   * @param array $data
   *
   * @return MoleculeStructure
   * @throws JsonException
   */
  public static function fromServerData ( array $data ): MoleculeStructure {
    $atoms = [];
    foreach ( $data[ 'atoms' ] ?? [] as $served ) {
      if ( !is_array( $served ) ) {
        throw new MoleculeAtomsMissingException( 'Served atom is not an object' );
      }
      $text = static fn( string $key ) => ( isset( $served[ $key ] ) && $served[ $key ] !== '' ) ? static::scalarString( $served[ $key ] ) : null;
      $index = $served[ 'index' ] ?? null;
      $atoms[] = [
        'position' => $text( 'position' ),
        'walletAddress' => $text( 'walletAddress' ),
        'isotope' => $text( 'isotope' ),
        'token' => $text( 'tokenSlug' ) ?? $text( 'token' ),
        'value' => isset( $served[ 'value' ] ) ? static::scalarString( $served[ 'value' ] ) : null,
        'batchId' => $text( 'batchId' ),
        'metaType' => $text( 'metaType' ),
        'metaId' => $text( 'metaId' ),
        'meta' => static::servedMeta( $served[ 'metasJson' ] ?? null ),
        'index' => is_numeric( $index ) ? (int) $index : null,
        'otsFragment' => $text( 'otsFragment' ),
        'createdAt' => static::toSignedTimestamp( $served[ 'createdAt' ] ?? null ),
        'version' => isset( $served[ 'version' ] ) ? static::scalarString( $served[ 'version' ] ) : null,
      ];
    }

    return MoleculeStructure::toObject( [
      'molecularHash' => $data[ 'molecularHash' ] ?? null,
      'bundle' => $data[ 'bundleHash' ] ?? null,
      'cellSlug' => $data[ 'cellSlug' ] ?? null,
      'status' => $data[ 'status' ] ?? null,
      'createdAt' => static::toSignedTimestamp( $data[ 'createdAt' ] ?? null ),
      'atoms' => $atoms,
    ] );
  }

  /**
   * Verifies a molecule exactly as a validator's GraphQL API serves it. A molecule served without its
   * atom versions whose hash does not match is rebuilt with atom version "4", then "3".
   *
   * @param mixed $data GraphQL `Molecule` data (decoded JSON object)
   *
   * @return array{molecularHash: string|null, verified: bool, error: string|null}
   */
  public static function verifyFromServerData ( mixed $data ): array {
    if ( !is_array( $data ) || !isset( $data[ 'atoms' ] ) || !is_array( $data[ 'atoms' ] ) ) {
      return [
        'molecularHash' => is_array( $data ) && is_string( $data[ 'molecularHash' ] ?? null ) ? $data[ 'molecularHash' ] : null,
        'verified' => false,
        'error' => 'Molecule data must be an object with an atoms array',
      ];
    }

    $molecularHash = is_string( $data[ 'molecularHash' ] ?? null ) ? $data[ 'molecularHash' ] : null;
    $attempt = static function ( array $molecule ) use ( $molecularHash ): array {
      try {
        ( new self( self::fromServerData( $molecule ) ) )->verify();
        return [ [ 'molecularHash' => $molecularHash, 'verified' => true, 'error' => null ], false ];
      }
      catch ( \Throwable $e ) {
        return [
          [ 'molecularHash' => $molecularHash, 'verified' => false, 'error' => $e->getMessage() ],
          $e instanceof MoleculeHashMismatchException,
        ];
      }
    };

    [ $result, $hashMismatch ] = $attempt( $data );
    $servedVersion = false;
    foreach ( $data[ 'atoms' ] as $atom ) {
      if ( is_array( $atom ) && isset( $atom[ 'version' ] ) ) {
        $servedVersion = true;
      }
    }
    if ( $result[ 'verified' ] || !$hashMismatch || $servedVersion ) {
      return $result;
    }

    foreach ( self::UNSERVED_ATOM_VERSIONS as $version ) {
      $retry = $data;
      foreach ( $retry[ 'atoms' ] as $i => $atom ) {
        $retry[ 'atoms' ][ $i ][ 'version' ] = $version;
      }
      [ $result ] = $attempt( $retry );
      if ( $result[ 'verified' ] ) {
        break;
      }
    }
    return $result;
  }

  /**
   * Served metasJson as [{key, value}] pairs: a JSON list is used as is, a JSON object becomes its
   * entries; anything unparseable gives no metas.
   *
   * @param mixed $metasJson
   *
   * @return array
   */
  private static function servedMeta ( mixed $metasJson ): array {
    if ( !is_string( $metasJson ) ) {
      return [];
    }
    try {
      $parsed = json_decode( $metasJson, false, 512, JSON_THROW_ON_ERROR );
    }
    catch ( JsonException ) {
      return [];
    }

    $entries = [];
    if ( is_array( $parsed ) ) {
      foreach ( $parsed as $entry ) {
        if ( $entry instanceof \stdClass ) {
          $entries[] = [ $entry->key ?? null, $entry->value ?? null ];
        }
      }
    }
    else if ( $parsed instanceof \stdClass ) {
      foreach ( get_object_vars( $parsed ) as $key => $value ) {
        $entries[] = [ $key, $value ];
      }
    }

    return array_map( static fn( array $entry ) => [
      'key' => $entry[ 0 ] === null ? null : static::scalarString( $entry[ 0 ] ),
      'value' => $entry[ 1 ] === null ? null : static::scalarString( $entry[ 1 ] ),
    ], $entries );
  }

  /**
   * A served scalar as the string JavaScript's String() gives: numbers in shortest form, booleans as
   * "true"/"false"; arrays and objects as compact JSON.
   *
   * @param mixed $value
   *
   * @return string
   */
  private static function scalarString ( mixed $value ): string {
    if ( is_string( $value ) ) {
      return $value;
    }
    if ( is_bool( $value ) ) {
      return $value ? 'true' : 'false';
    }
    if ( is_int( $value ) ) {
      return (string) $value;
    }
    if ( is_float( $value ) ) {
      return Meta::jsFloatString( $value );
    }
    return json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
  }

}
