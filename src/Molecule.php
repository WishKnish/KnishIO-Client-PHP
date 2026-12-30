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

use JsonException;
use SodiumException;
use Throwable;
use WishKnish\KnishIO\Client\Exception\MetaMissingException;
use WishKnish\KnishIO\Client\Exception\MoleculeAtomsMissingException;
use WishKnish\KnishIO\Client\Exception\MoleculeSignatureMalformedException;
use WishKnish\KnishIO\Client\Exception\StackableUnitAmountException;
use WishKnish\KnishIO\Client\Exception\TransferAmountException;
use WishKnish\KnishIO\Client\Exception\TransferBalanceException;
use WishKnish\KnishIO\Client\Exception\TransferWalletException;
use WishKnish\KnishIO\Client\Exception\UnknownOutcomeException;
use WishKnish\KnishIO\Client\Exception\WalletSignatureException;
use WishKnish\KnishIO\Client\HttpClient\HttpClientInterface;
use WishKnish\KnishIO\Client\Libraries\Amount;
use WishKnish\KnishIO\Client\Libraries\CheckMolecule;
use WishKnish\KnishIO\Client\Libraries\Crypto;
use WishKnish\KnishIO\Client\Libraries\Rule;
use WishKnish\KnishIO\Client\Libraries\Strings;
use WishKnish\KnishIO\Client\Recovery\RecoveryHandle;
use WishKnish\KnishIO\Client\Recovery\SignedProposals;
use WishKnish\KnishIO\Client\Versions\Versions;

/**
 * Class Molecule
 * @package WishKnish\KnishIO\Client
 *
 * @property string|null $molecularHash
 * @property string|null $cellSlug
 * @property string|null $bundle
 * @property string|null $status
 * @property string $createdAt
 * @property array $atoms
 */
class Molecule extends MoleculeStructure {
  /** The all-zeros bundle: burned value and units go here and can never be spent. */
  public const ZERO_BUNDLE = '0000000000000000000000000000000000000000000000000000000000000000';

  public int $mlKemParameterSet = 1024;

  /** Lowest OTS version of the wallets this molecule creates for its signer; see successorOtsVersion() */
  private int $minOtsVersion = 1;

  /** The cell slug the molecule was created with (JS cellSlugOrigin) */
  private ?string $cellSlugOrigin = null;

  /** False for a molecule read from JSON without cellSlugOrigin, which JS toJSON then omits (undefined) */
  private bool $hasCellSlugOrigin = true;

  /** The client this molecule is signed for; without one, sign() does not watch the signing position */
  private ?HttpClientInterface $signingClient = null;


  /**
   * @param string $secret
   * @param Wallet|null $sourceWallet
   * @param Wallet|null $remainderWallet
   * @param string|null $cellSlug
   * @param string|null $version
   * @param int|null $mlKemParameterSet
   * @param int $minOtsVersion lowest OTS version (1 or 2) of the wallets this molecule creates for its signer
   *
   * @throws SodiumException
   */
  public function __construct (
    private readonly string $secret,
    private ?Wallet $sourceWallet = null,
    private ?Wallet $remainderWallet = null,
    ?string $cellSlug = null,
    private ?string $version = null,
    ?int $mlKemParameterSet = null,
    int $minOtsVersion = 1
  ) {
    parent::__construct( $cellSlug );
    $this->cellSlugOrigin = $cellSlug;
    $this->mlKemParameterSet = $mlKemParameterSet ?? ($sourceWallet ? $sourceWallet->mlKemParameterSet : 1024);
    $this->minOtsVersion = Wallet::checkedOtsVersion( $minOtsVersion );

    // Only a hash version the SDK knows is kept, as in JS Molecule (versions/index.js)
    $this->version = ( $version !== null && isset( ( new Versions() )->{$version} ) ) ? $version : null;

    // Generates remainder wallet if source wallet is provided
    if ( $remainderWallet || $sourceWallet ) {
      $this->remainderWallet = $remainderWallet ?: Wallet::create( $secret, $sourceWallet->token, $sourceWallet->batchId, $sourceWallet->characters, $this->mlKemParameterSet, $this->successorOtsVersion() );
    }

    $this->clear();
  }

  /**
   * @param MoleculeStructure $moleculeStructure
   */
  public function fill ( MoleculeStructure $moleculeStructure ): void {
    foreach ( get_object_vars( $moleculeStructure ) as $key => $value ) {
      $this->$key = $value;
    }
  }

  /**
   * @return string
   */
  public function secret (): string {
    return $this->secret;
  }

  /**
   * Source wallet
   */
  public function sourceWallet (): ?Wallet {
    return $this->sourceWallet;
  }

  /**
   * OTS version this molecule signs with: the source wallet's, or 1 without a source wallet
   *
   * @return int
   */
  public function signingOtsVersion (): int {
    return $this->sourceWallet?->otsVersion ?? 1;
  }

  /**
   * OTS version of the wallets this molecule creates for its signer (remainder, ContinuID, buffer):
   * the higher of the signing version and minOtsVersion
   *
   * @return int
   */
  public function successorOtsVersion (): int {
    return max( $this->signingOtsVersion(), $this->minOtsVersion );
  }

  /**
   * @return Wallet
   */
  public function remainderWallet (): Wallet {
    return $this->remainderWallet;
  }

  /**
   * Clears the instance of the data, leads the instance to a state equivalent to that after new Molecule()
   *
   * @return self
   */
  public function clear (): Molecule {
    $this->molecularHash = null;
    $this->bundle = null;
    $this->status = null;
    // Support deterministic testing with KNISHIO_FIXED_TIMESTAMP environment variable
    $fixedTimestamp = getenv('KNISHIO_FIXED_TIMESTAMP');
    if ($fixedTimestamp !== false) {
      $this->createdAt = strval(intval($fixedTimestamp) * 1000);
    } else {
      $this->createdAt = Strings::currentTimeMillis();
    }
    $this->atoms = [];

    return $this;
  }

  /**
   * @param Atom $atom
   *
   * @return $this
   * @throws SodiumException
   */
  public function addAtom ( Atom $atom ): Molecule {

    // Reset molecular hash
    $this->molecularHash = null;

    // Set atom's index
    $atom->index = $this->generateIndex();
    $atom->version = ($this->version !== null) ? (string) $this->version : null;
    // Add source wallet if not already set when adding first atom
    if ( !$this->sourceWallet && ( count( $this->atoms ) === 0 ) ) {
      $this->sourceWallet = new Wallet( $this->secret(), $atom->token, $atom->position, $atom->batchId, mlKemParameterSet: $this->mlKemParameterSet );
    }

    // Add atom
    $this->atoms[] = $atom;

    // Sort atoms
    $this->atoms = Atom::sortAtoms( $this->atoms );

    return $this;
  }

  /**
   * Add continuID atom
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function addContinuIdAtom (): Molecule {

    // Creating a remainder wallet if needed (guard FIRST so pubkey/position below
    // come from the post-guard remainder, matching JS Molecule.addContinuIdAtom).
    if( !$this->remainderWallet || $this->remainderWallet->token !== 'USER' ) {
      $this->remainderWallet = new Wallet( $this->secret(), mlKemParameterSet: $this->mlKemParameterSet, otsVersion: $this->successorOtsVersion() );
    }

    // ContinuID metadata for chain-integrity validation (mirrors JS Molecule.addContinuIdAtom
    // + the Rust validator's i_isotope requirement). Key ORDER is load-bearing for the
    // molecular hash: previousPosition, pubkey, characters.
    $continuIdMeta = [];

    // previousPosition: the current ContinuID position being consumed (source wallet position).
    if ( $this->sourceWallet && $this->sourceWallet->position ) {
      $continuIdMeta[ 'previousPosition' ] = $this->sourceWallet->position;
    }

    // pubkey: ML-KEM public key (base64) for encrypted communication.
    if ( $this->remainderWallet->pubkey ) {
      $continuIdMeta[ 'pubkey' ] = $this->remainderWallet->pubkey;
    }

    // characters: encoding format for the wallet.
    if ( $this->remainderWallet->characters ) {
      $continuIdMeta[ 'characters' ] = $this->remainderWallet->characters;
    }

    $this->addAtom( Atom::create(
      'I',
      $this->remainderWallet,
      null,
      'walletBundle',
      $this->remainderWallet->bundle,
      new AtomMeta( $continuIdMeta )
    ) );

    return $this;
  }

  /**
   * @param string $metaType
   * @param string $metaId
   * @param array $metas
   * @param array $policy
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function addPolicyAtom(
    string $metaType,
    string $metaId,
    array $metas = [],
    array $policy = []
  ): self {

    // AtomMeta object initialization
    $atomMeta = new AtomMeta( $metas );
    $atomMeta->addPolicy( $policy );

    // F-3 (cross-SDK parity, 2026-06-03): sign the policy (R-isotope) atom from the
    // established ContinuID source wallet, NOT a freshly-created Wallet::create() at a
    // random position. As the signing atom in createPolicy(), a fresh-wallet position
    // is unknown to the validator -> "ContinuID chain validation failed: signing
    // position ... not found as wallet". Mirrors createRule(), which uses $this->sourceWallet.
    $this->addAtom( Atom::create(
      'R',
      $this->sourceWallet,
      null,
      $metaType,
      $metaId,
      $atomMeta
    ) );

    return $this;
  }

  /**
   * Rule (R-isotope) atom in the JS form: the `rule` meta is the JSON list of rules
   * `[{condition: [{key, value, comparison}], callback: [{action, ...}]}]` (JS Molecule.createRule()).
   *
   * @param string $metaType
   * @param string $metaId
   * @param array $rule list of rules (associative arrays or objects)
   * @param array $policy
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function createRule (
    string $metaType,
    string $metaId,
    array $rule,
    array $policy = []
  ): Molecule {

    // Rule meta exactly as JS JSON.stringify()s its Rule objects, then the policy
    $atomMeta = new AtomMeta( [ 'rule' => Rule::toJson( $rule ) ] );
    $atomMeta->addPolicy( $policy );

    // Create rule isotope atom
    $this->addAtom( Atom::create(
      'R',
      $this->sourceWallet,
      null,
      $metaType,
      $metaId,
      $atomMeta
    ) );

    // Add continuID atom
    $this->addContinuIdAtom();

    return $this;
  }

  /**
   * Replenish an existing token (contract 9.1): a C atom signed by the identity's USER wallet, as in
   * initTokenCreation(), that mints `value` into the credited wallet, then the ContinuID atom.
   * Metas, in order: action=add, the credited wallet's address/position/pubkey, its batchId (only
   * when it has one) and the new units (stackable/non-fungible only).
   *
   * @param Wallet $creditedWallet the identity's existing wallet for the token, or a new one
   * @param int|float|string $amount fungible amount; with units it must be 0 or equal to the unit count
   * @param array $tokenUnits new units as [id, name, metas] triples (stackable/non-fungible)
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function replenishToken ( Wallet $creditedWallet, int|float|string $amount, array $tokenUnits = [] ): Molecule {

    $amount = Amount::exact( $amount );
    $units = Wallet::getTokenUnits( $tokenUnits );

    if ( $units ) {
      if ( $amount !== 0 && $amount !== count( $units ) ) {
        throw new StackableUnitAmountException();
      }
      $value = count( $units );
    }
    else {
      if ( $amount <= 0 ) {
        throw new TransferAmountException( 'Number of tokens being replenished must be a positive value.' );
      }
      $value = $amount;
    }

    $metas = [
      'action' => 'add',
      'address' => $creditedWallet->address,
      'position' => $creditedWallet->position,
    ];
    if ( $creditedWallet->pubkey ) {
      $metas[ 'pubkey' ] = $creditedWallet->pubkey;
    }
    if ( $creditedWallet->batchId ) {
      $metas[ 'batchId' ] = $creditedWallet->batchId;
    }
    if ( $units ) {
      $metas[ 'tokenUnits' ] = TokenUnit::encodeList( $units );
    }

    $this->addAtom( Atom::create(
      'C',
      $this->sourceWallet,
      $value,
      'token',
      $creditedWallet->token,
      new AtomMeta( $metas ),
      $creditedWallet->batchId,
    ) );

    $this->addContinuIdAtom();

    return $this;
  }

  /**
   * Fuse M >= 2 units of the source wallet's stackable token into one new unit (contract 9.2).
   * Atoms: V source -B (the fused units, source order), V burn +(M-1) (all fused units but the
   * last, caller order), F recipient +1 (the new unit, whose `fusedTokenUnits` meta lists every
   * fused unit in caller order), V remainder +(B-M) (the kept units). No ContinuID atom: the
   * source token wallet signs at its own position, as in transfers and burns. When the source
   * has a batch ID the burn and the recipient each get a fresh one and the remainder keeps the
   * source's.
   *
   * @param Wallet $recipientWallet wallet that receives the new unit
   * @param TokenUnit $newTokenUnit the new unit; `fusedTokenUnits` is added to its metas
   * @param string[] $fusedTokenUnitIds ids of the source units to fuse, caller order
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function fuseToken ( Wallet $recipientWallet, TokenUnit $newTokenUnit, array $fusedTokenUnitIds ): Molecule {

    $fusedTokenUnitIds = array_values( $fusedTokenUnitIds );
    $fusedCount = count( $fusedTokenUnitIds );
    if ( $fusedCount < 2 ) {
      throw new TransferBalanceException( 'Token fusion requires at least two token units' );
    }

    /** @var TokenUnit[] $sourceUnits id => unit */
    $sourceUnits = [];
    foreach ( $this->sourceWallet->tokenUnits as $tokenUnit ) {
      $sourceUnits[ $tokenUnit->id ] = $tokenUnit;
    }
    foreach ( $fusedTokenUnitIds as $fusedTokenUnitId ) {
      if ( !isset( $sourceUnits[ $fusedTokenUnitId ] ) ) {
        throw new TransferWalletException( 'Fused token unit ID = "' . $fusedTokenUnitId . '" does not found in the source wallet.' );
      }
    }
    if ( isset( $sourceUnits[ $newTokenUnit->id ] ) ) {
      throw new TransferBalanceException( 'Token fusion unit id already exists in the source wallet' );
    }

    $balance = $this->sourceWallet->balance;
    if ( $balance < $fusedCount ) {
      throw new TransferBalanceException();
    }

    // SENT (fused, source order) and KEPT (the rest, source order)
    $sent = [];
    $kept = [];
    foreach ( $this->sourceWallet->tokenUnits as $tokenUnit ) {
      if ( in_array( $tokenUnit->id, $fusedTokenUnitIds, true ) ) {
        $sent[] = $tokenUnit;
      }
      else {
        $kept[] = $tokenUnit;
      }
    }
    $fused = array_map( static fn( string $id ) => $sourceUnits[ $id ], $fusedTokenUnitIds );

    $burnWallet = Wallet::create( self::ZERO_BUNDLE, $this->sourceWallet->token, mlKemParameterSet: $this->mlKemParameterSet );
    $burnWallet->initBatchId( $this->sourceWallet );
    $burnWallet->tokenUnits = array_slice( $fused, 0, $fusedCount - 1 );

    $newTokenUnit->metas[ 'fusedTokenUnits' ] = array_map( static fn( TokenUnit $tokenUnit ) => $tokenUnit->toData(), $fused );
    $recipientWallet->initBatchId( $this->sourceWallet );
    $recipientWallet->tokenUnits = [ $newTokenUnit ];

    $this->sourceWallet->tokenUnits = $sent;
    $this->remainderWallet->tokenUnits = $kept;

    $this->addAtom( Atom::create(
      'V',
      $this->sourceWallet,
      -$balance,
    ) );

    $this->addAtom( Atom::create(
      'V',
      $burnWallet,
      $fusedCount - 1,
      'walletBundle',
      $burnWallet->bundle,
    ) );

    $this->addAtom( Atom::create(
      'F',
      $recipientWallet,
      1,
      'walletBundle',
      $recipientWallet->bundle,
    ) );

    $this->addAtom( Atom::create(
      'V',
      $this->remainderWallet,
      $balance - $fusedCount,
      'walletBundle',
      $this->remainderWallet->bundle,
    ) );

    return $this;
  }

  /**
   * @param int|float|string $amount
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function burnToken ( int|float|string $amount ): Molecule {

    $amount = Amount::exact( $amount );
    if ( $amount < 0 ) {
      throw new TransferAmountException( 'Number of tokens being burned must be a positive value.' );
    }

    if ( !$this->sourceWallet->hasEnoughBalance( $amount ) ) {
      throw new TransferBalanceException();
    }

    // Burn-address wallet: the all-zeros bundle = token destruction. No secret, so it has
    // no position/address (the wire + hash coerce null -> ""); the validator credits the burn
    // amount to this unspendable bundle, satisfying V-isotope conservation (sum == 0) while
    // permanently destroying the tokens. Mirrors JS burnToken.
    $burnWallet = Wallet::create(
      self::ZERO_BUNDLE,
      $this->sourceWallet->token,
      mlKemParameterSet: $this->mlKemParameterSet
    );

    // V-atom 1: debit the ENTIRE source balance (UTXO model). Must be -balance (not -amount):
    // the burn target gets +amount and the remainder +(balance-amount), so the three V-atoms
    // sum to zero. -amount left the molecule unbalanced (validator: 3-atom + sum==0 required).
    $this->addAtom( Atom::create(
      'V',
      $this->sourceWallet,
      -$this->sourceWallet->balance,
    ) );

    // V-atom 2: credit the burn amount to the all-zeros burn address (destruction)
    $this->addAtom( Atom::create(
      'V',
      $burnWallet,
      $amount,
      'walletBundle',
      $burnWallet->bundle,
    ) );

    // V-atom 3: remainder back to the source identity
    $this->addAtom( Atom::create(
      'V',
      $this->remainderWallet,
      $this->sourceWallet->balance - $amount,
      'walletBundle',
      $this->remainderWallet->bundle,
    ) );

    return $this;
  }

  /**
   * Initialize a V-type molecule to transfer value from one wallet to another, with a third,
   * regenerated wallet receiving the remainder
   *
   * @param Wallet $recipientWallet
   * @param int|float|string $amount
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function initValue ( Wallet $recipientWallet, int|float|string $amount ): Molecule {

    $amount = Amount::credit( $amount );
    if ( !$this->sourceWallet->hasEnoughBalance( $amount ) ) {
      throw new TransferBalanceException();
    }

    // Initializing a new Atom to remove entire balance from source (UTXO model)
    $this->addAtom( Atom::create(
      'V',
      $this->sourceWallet,
      -$this->sourceWallet->balance,
    ) );

    // Initializing a new Atom to add tokens to recipient
    $this->addAtom( Atom::create(
      'V',
      $recipientWallet,
      $amount,
      'walletBundle',
      $recipientWallet->bundle,
    ) );

    // Initializing a new Atom to deposit remainder in a new wallet
    $this->addAtom( Atom::create(
      'V',
      $this->remainderWallet,
      $this->sourceWallet->balance - $amount,
      'walletBundle',
      $this->remainderWallet->bundle,
    ) );

    return $this;
  }

  /**
   * Initialize a MULTI-recipient V-type molecule: one source debits its FULL balance to fund
   * N recipients (each its own amount + stackable units) plus a remainder back to the sender.
   * Multi-recipient sibling of initValue (WP line 544). $recipientWallets is parallel to $amounts.
   *
   * @param Wallet[] $recipientWallets
   * @param array<int|float|string> $amounts
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function initValues ( array $recipientWallets, array $amounts ): Molecule {

    $amounts = array_map( Amount::credit( ... ), $amounts );
    $total = Amount::total( $amounts );

    if ( !$this->sourceWallet->hasEnoughBalance( $total ) ) {
      throw new TransferBalanceException();
    }

    // Source atom: debit the ENTIRE balance (UTXO drain); carries the SENT union of token units
    $this->addAtom( Atom::create(
      'V',
      $this->sourceWallet,
      -$this->sourceWallet->balance,
    ) );

    // One atom per recipient: +amount_i, walletBundle -> recipient bundle, its own SENT units
    foreach ( $recipientWallets as $i => $recipientWallet ) {
      $this->addAtom( Atom::create(
        'V',
        $recipientWallet,
        $amounts[ $i ],
        'walletBundle',
        $recipientWallet->bundle,
      ) );
    }

    // Remainder atom: +(balance - total), walletBundle -> sender bundle, KEPT units
    $this->addAtom( Atom::create(
      'V',
      $this->remainderWallet,
      $this->sourceWallet->balance - $total,
      'walletBundle',
      $this->remainderWallet->bundle,
    ) );

    return $this;
  }

  /**
   * @param int|float|string $amount
   * @param array $tradeRates
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function initDepositBuffer ( int|float|string $amount, array $tradeRates ): Molecule {

    $amount = Amount::credit( $amount );
    if ( !$this->sourceWallet->hasEnoughBalance( $amount ) ) {
      throw new TransferBalanceException();
    }

    // Create a buffer wallet
    $bufferWallet = Wallet::create( $this->secret, $this->sourceWallet->token, $this->sourceWallet->batchId, mlKemParameterSet: $this->mlKemParameterSet, otsVersion: $this->successorOtsVersion() );
    $bufferWallet->tradeRates = $tradeRates;

    // Initializing a new Atom to remove tokens from source (full balance debit for UTXO conservation)
    $this->addAtom( Atom::create(
      'V',
      $this->sourceWallet,
      -$this->sourceWallet->balance,
    ) );

    // Initializing a new Atom to add tokens to recipient
    $this->addAtom( Atom::create(
      'B',
      $bufferWallet,
      $amount,
      'walletBundle',
      $bufferWallet->bundle,
    ) );

    // Initializing a new Atom to deposit remainder in a new wallet
    $this->addAtom( Atom::create(
      'V',
      $this->remainderWallet,
      $this->sourceWallet->balance - $amount,
      'walletBundle',
      $this->remainderWallet->bundle,
    ) );

    return $this;
  }

  /**
   * Initialize withdraw buffer (BVB molecule OR BV..VB combination)
   *
   * @param array $recipients
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function initWithdrawBuffer ( array $recipients ): Molecule {

    // Get the final sum of the recipients amount
    $recipients = array_map( Amount::credit( ... ), $recipients );
    $amount = Amount::total( $recipients );

    // Check sender's wallet balance
    if ( !$this->sourceWallet->hasEnoughBalance( $amount ) ) {
      throw new TransferBalanceException();
    }

    // Initializing a new Atom to remove tokens from source (full balance debit for UTXO conservation)
    $this->addAtom( Atom::create(
      'B',
      $this->sourceWallet,
      -$this->sourceWallet->balance,
      'walletBundle',
      $this->sourceWallet->bundle,
    ) );

    // Initializing a new Atom to add tokens to recipient
    foreach ( $recipients as $recipientBundle => $recipientAmount ) {
      $this->addAtom( new Atom(
        null,
        null,
        'V',
        $this->sourceWallet->token,
        $recipientAmount,
        $this->sourceWallet->batchId ? Crypto::generateBatchId() : null,
        'walletBundle',
        $recipientBundle,
      ) );
    }

    // Initializing a new Atom to withdraw remainder in a new wallet
    $this->addAtom( Atom::create(
      'B',
      $this->remainderWallet,
      $this->sourceWallet->balance - $amount,
      'walletBundle',
      $this->remainderWallet->bundle,
    ) );

    return $this;
  }

  /**
   * @param Wallet $wallet
   * @param AtomMeta|null $atomMeta
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function initWalletCreation ( Wallet $wallet, ?AtomMeta $atomMeta = null ): Molecule {

    // Create an atom metadata
    $atomMeta = $atomMeta ?? new AtomMeta;
    $atomMeta->setMetaWallet( $wallet );

    // Create an 'C' atom
    $this->addAtom( Atom::create(
      'C',
      $this->sourceWallet,
      null,
      'wallet',
      $wallet->address,
      $atomMeta,
      $wallet->batchId
    ) );

    // Add continuID atom
    $this->addContinuIdAtom();

    return $this;
  }

  /**
   * @param Wallet $wallet
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function initShadowWalletClaim ( Wallet $wallet ): Molecule {
    $atomMeta = ( new AtomMeta )->setShadowWalletClaim( true );
    return $this->initWalletCreation( $wallet, $atomMeta );
  }

  /**
   * @param string $slug
   * @param string $host
   * @param string|null $peerId
   * @param string|null $name
   * @param array $cellSlugs
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function initPeerCreation ( string $slug, string $host, ?string $peerId = null, ?string $name = null, array $cellSlugs = [] ): Molecule {

    // Metas
    $atomMeta = new AtomMeta( [
      'host' => $host,
      'name' => $name,
      'cellSlugs' => json_encode( $cellSlugs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR ),
      'peerId' => $peerId,
    ] );

    // Create an 'C' atom
    $this->addAtom( Atom::create(
      'C',
      $this->sourceWallet,
      null,
      'peer',
      $slug,
      $atomMeta,
    ) );

    // Add continuID atom
    $this->addContinuIdAtom();

    return $this;
  }

  /**
   * Initialize a C-type molecule to issue a new type of token
   *
   * @param Wallet $recipientWallet - wallet receiving the tokens. Needs to be initialized for the new token beforehand.
   * @param int|float|string $amount - how many of the token we are initially issuing (for fungible tokens only)
   * @param array $metas - additional fields to configure the token
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function initTokenCreation ( Wallet $recipientWallet, int|float|string $amount, array $metas ): Molecule {

    $amount = Amount::exact( $amount );

    // Atom meta with new wallet data
    $meta = new AtomMeta( $metas );
    $meta->setMetaWallet( $recipientWallet );

    // The primary atom tells the ledger that a certain amount of the new token is being issued.
    $this->addAtom( Atom::create(
      'C',
      $this->sourceWallet,
      $amount,
      'token',
      $recipientWallet->token,
      $meta,
      $recipientWallet->batchId,
    ) );

    // Add continuID atom
    $this->addContinuIdAtom();

    return $this;
  }

  /**
   * Initialize a C-type molecule to issue a new type of identifier
   *
   * @param string $type
   * @param string $contact
   * @param string $code
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function initIdentifierCreation ( string $type, string $contact, string $code ): Molecule {

    $atomMeta = new AtomMeta( [
      'code' => $code,
      'hash' => Crypto::generateBundleHash( trim( $contact ) ),
    ] );

    // Create an 'C' atom
    $this->addAtom( Atom::create(
      'C',
      $this->sourceWallet,
      null,
      'identifier',
      $type,
      $atomMeta,
    ) );

    // Add continuID atom
    $this->addContinuIdAtom();

    return $this;
  }

  /**
   * Initialize an M-type molecule with the given data
   *
   * @param array $meta
   * @param string $metaType
   * @param string $metaId
   * @param array $policy
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function initMeta ( array $meta, string $metaType, string $metaId, array $policy = [] ): Molecule {

    $this->addAtom( Atom::create(
      'M',
      $this->sourceWallet,
      null,
      $metaType,
      $metaId,
      new AtomMeta( $meta )
    ) );

    // Only add policy atom if policy is provided and not empty (matches JavaScript SDK)
    if (!empty($policy)) {
      $this->addPolicyAtom( $metaType, $metaId, $meta, $policy );
    }

    // Add continuID atom
    $this->addContinuIdAtom();

    return $this;
  }

  /**
   * Initialize meta append molecule
   *
   * @param array $meta
   * @param string $metaType
   * @param string $metaId
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function initMetaAppend ( array $meta, string $metaType, string $metaId ): Molecule {

    // Set molecule as local
    $this->local = 1;

    $this->addAtom( Atom::create(
      'A',
      $this->sourceWallet,
      null,
      $metaType,
      $metaId,
      new AtomMeta( $meta )
    ) );

    // Add continuID atom
    $this->addContinuIdAtom();

    return $this;

  }

  /**
   * @param string $token
   * @param int|float|string $amount
   * @param string $recipientBundle
   * @param array $meta
   * @param string|null $batchId
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function initTokenRequest ( string $token, int|float|string $amount, string $recipientBundle, array $meta = [], ?string $batchId = null ): Molecule {

    $amount = Amount::exact( $amount );

    // Set molecule as local
    $this->local = 1;

    // Set meta token and amount
    $meta[ 'token' ] = $token;
    $meta[ 'amount' ] = (string) $amount;

    $this->addAtom( Atom::create(
      'T',
      $this->sourceWallet,
      $amount,
      'walletBundle',
      $recipientBundle,
      new AtomMeta( $meta ),
      $batchId,
    ) );

    // Add continuID atom
    $this->addContinuIdAtom();

    return $this;
  }

  /**
   * @param array $meta
   *
   * @return $this
   * @throws JsonException
   * @throws SodiumException
   */
  public function initAuthorization ( array $meta = [] ): Molecule {

    $this->addAtom( Atom::create(
      'U',
      $this->sourceWallet,
      null,
      null,
      null,
      new AtomMeta( $meta ),
    ) );

    // Add continuID atom
    $this->addContinuIdAtom();

    return $this;
  }

  /**
   * Has sign() reserve the signing position: from then on the clients of this process sign and send
   * nothing else there. The molecules of a client, and those given to a mutation, have this set.
   *
   * @param HttpClientInterface $client the one that is to send the molecule
   *
   * @return $this
   */
  public function signFor ( HttpClientInterface $client ): static {
    $this->signingClient = $client;
    return $this;
  }

  /**
   * Signs the molecule after its contents have passed the checks, so that invalid input does not use
   * up the signing position
   *
   * @param Wallet|null $senderWallet as for check()
   *
   * @throws JsonException
   * @throws SodiumException
   */
  public function signChecked ( ?Wallet $senderWallet = null ): void {
    $this->atoms = Atom::sortAtoms( $this->atoms );
    $this->molecularHash = Atom::hashAtoms( $this->atoms );
    ( new CheckMolecule( $this ) )->contents( $senderWallet );
    $this->sign();
    $this->check( $senderWallet );
  }

  /**
   * @param Wallet|null $senderWallet
   *
   * @throws JsonException
   */
  public function check ( ?Wallet $senderWallet = null ): void {
    try {
      parent::check( $senderWallet );
    }
    catch ( Throwable $e ) {
      throw ( $this->signingClient ? SignedProposals::find( $this->molecularHash ) : null )?->attachTo( $e ) ?? $e;
    }
  }

  /**
   * Creates a one-time signature for a molecule and breaks it up across multiple atoms within that
   * molecule. The key is derived at signingOtsVersion(); the signature is then compressed.
   *
   * @param bool $anonymous
   * @param bool $compressed
   * @throws SodiumException
   * @throws JsonException
   * @throws UnknownOutcomeException when signFor() is set and another molecule was signed at this position
   */
  public function sign ( bool $anonymous = false, bool $compressed = true ): void {
    if ( empty( $this->atoms ) || !empty( array_filter( $this->atoms, static function ( $atom ) {
        return !( $atom instanceof Atom );
      } ) ) ) {
      throw new MoleculeAtomsMissingException();
    }

    if ( !$anonymous ) {
      $this->bundle = Crypto::generateBundleHash( $this->secret );
    }

    $this->atoms = Atom::sortAtoms( $this->atoms );
    $this->molecularHash = Atom::hashAtoms( $this->atoms );

    // Only a 64-symbol base-17 molecular hash can be signed
    if ( !Crypto::isSignableHash( $this->molecularHash ) ) {
      throw new MoleculeSignatureMalformedException();
    }

    // Determine first atom
    /** @var Atom $firstAtom */
    $firstAtom = reset( $this->atoms );

    // Set signing position from the first atom
    $signingPosition = $firstAtom->position;

    // Signing position is required
    if ( !$signingPosition ) {
      throw new WalletSignatureException();
    }

    // The position is held before the signature exists: another fiber may run in between
    $isReserved = false;
    if ( $this->signingClient !== null ) {
      // What cannot be sent is not signed either
      json_encode( $this, JSON_THROW_ON_ERROR );
      $isReserved = SignedProposals::reserve( Crypto::generateBundleHash( $this->secret ), $signingPosition, $this->molecularHash );
    }

    try {
      // Generate the private signing key for this molecule
      $key = Wallet::generateKey( $this->secret, $firstAtom->token, $signingPosition, $this->signingOtsVersion() );

      // Building a one-time-signature
      $signatureFragments = $this->signatureFragments( $key );

      // Compressing the OTS
      if ( $compressed ) {
        $signatureFragments = Strings::hexToBase64( $signatureFragments );
      }

      // Chunking the signature across multiple atoms
      $chunkedSignature = Strings::chunkSubstr( $signatureFragments, ceil( mb_strlen( $signatureFragments ) / count( $this->atoms ) ) );
    }
    catch ( Throwable $e ) {
      if ( $isReserved ) {
        SignedProposals::release( $this->molecularHash );
      }
      throw $e;
    }
    foreach ( $chunkedSignature as $chunkCount => $chunk ) {
      $this->atoms[ $chunkCount ]->otsFragment = $chunk;
    }

    if ( $this->signingClient !== null ) {
      SignedProposals::record( RecoveryHandle::forMolecule( $this->signingClient->getUri(), $this ), SignedProposals::SIGNED );
    }
  }

  /**
   * @return int
   */
  public function generateIndex (): int {
    return static::generateNextAtomIndex( $this->atoms );
  }

  /**
   * @param array $atoms
   *
   * @return int
   */
  public static function generateNextAtomIndex ( array $atoms = [] ): int {
    return count( $atoms );
  }

  /**
   * Convert molecule to JSON for cross-SDK validation
   * Matches JavaScript SDK toJSON method - excludes sensitive fields but keeps wallet data
   *
   * @return string
   */
  public function toJSON(): string {
    $data = [];
    
    // Get public properties via reflection
    $reflection = new \ReflectionClass($this);
    foreach ($reflection->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
      $name = $property->getName();
      $data[$name] = $property->getValue($this);
    }

    // The cell slug the molecule was created with travels with the validation context, as in JS toJSON
    if ( $this->hasCellSlugOrigin ) {
      $data['cellSlugOrigin'] = $this->cellSlugOrigin;
    }

    // A hash version the SDK knows travels with the validation context, as in JS toJSON
    if ( $this->version !== null ) {
      $data['version'] = $this->version;
    }

    // Explicitly add wallet data for cross-SDK validation (private properties)
    if ($this->sourceWallet) {
      $data['sourceWallet'] = [
        'address' => $this->sourceWallet->address,
        'position' => $this->sourceWallet->position,
        'token' => $this->sourceWallet->token,
        'balance' => $this->sourceWallet->balance
      ];
    }
    
    if ($this->remainderWallet) {
      $data['remainderWallet'] = [
        'address' => $this->remainderWallet->address,
        'position' => $this->remainderWallet->position,
        'token' => $this->remainderWallet->token,
        'balance' => $this->remainderWallet->balance ?? 0
      ];
    }
    
    // Remove PHP-specific fields and sensitive data for compatibility
    $excludeFields = ['secret', 'counterparty', 'local'];
    foreach ($excludeFields as $field) {
      unset($data[$field]);
    }
    
    return json_encode($data);
  }

  /**
   * Get source wallet for cross-SDK validation
   * @return Wallet|null
   */
  public function getSourceWallet(): ?Wallet {
    return $this->sourceWallet;
  }

  /**
   * Get remainder wallet for cross-SDK validation  
   * @return Wallet|null
   */
  public function getRemainderWallet(): ?Wallet {
    return $this->remainderWallet;
  }

  /**
   * Creates a Molecule instance from JSON data (PHP best practices)
   * 
   * Handles cross-SDK deserialization with robust error handling following
   * JavaScript canonical patterns for perfect cross-platform compatibility.
   *
   * @param string $json JSON string to deserialize
   * @param bool $includeValidationContext Reconstruct sourceWallet/remainderWallet (default: true)
   * @param bool $validateStructure Validate required fields (default: true)
   * @return Molecule Reconstructed molecule instance
   * @throws Exception If JSON is invalid or required fields are missing
   */
  public static function fromJSON(
    string $json, 
    bool $includeValidationContext = true, 
    bool $validateStructure = true
  ): Molecule {
    try {
      // Parse JSON safely
      $data = json_decode($json, true);
      if ($data === null) {
        throw new \Exception("Invalid JSON string");
      }

      // Validate required fields if requested
      if ($validateStructure) {
        if (empty($data['molecularHash']) || !isset($data['atoms']) || !is_array($data['atoms'])) {
          throw new \Exception('Invalid molecule data: missing molecularHash or atoms array');
        }
      }

      // Create minimal molecule instance (never include secret from JSON)
      $molecule = new Molecule(
        secret: '',  // Empty string for security (PHP requires non-null)
        sourceWallet: null,
        remainderWallet: null,
        cellSlug: $data['cellSlug'] ?? null,
        version: isset($data['version']) && $data['version'] !== '' ? (string) $data['version'] : null
      );

      // Populate core properties
      $molecule->status = $data['status'] ?? null;
      $molecule->molecularHash = $data['molecularHash'] ?? null;
      // Without a createdAt the molecule keeps its own default, as each atom does
      if (isset($data['createdAt']) && $data['createdAt'] !== '') {
        $molecule->createdAt = (string) $data['createdAt'];
      }
      $molecule->bundle = $data['bundle'] ?? null;
      $molecule->hasCellSlugOrigin = array_key_exists('cellSlugOrigin', $data);
      $molecule->cellSlugOrigin = $data['cellSlugOrigin'] ?? null;

      // Reconstruct atoms array with proper Atom instances
      if (isset($data['atoms']) && is_array($data['atoms'])) {
        $molecule->atoms = [];
        
        foreach ($data['atoms'] as $index => $atomData) {
          try {
            // Create atom with required fields
            $atom = new Atom(
              position: $atomData['position'] ?? '',
              walletAddress: $atomData['walletAddress'] ?? '',
              isotope: $atomData['isotope'] ?? 'V',
              token: $atomData['token'] ?? '',
              value: $atomData['value'] ?? null,
              batchId: $atomData['batchId'] ?? null,
              metaType: $atomData['metaType'] ?? null,
              metaId: $atomData['metaId'] ?? null,
              meta: $atomData['meta'] ?? [],
              version: isset($atomData['version']) ? (string) $atomData['version'] : null
            );
            
            // Set additional properties
            if (isset($atomData['index'])) {
              $atom->index = $atomData['index'];
            }
            if (isset($atomData['otsFragment'])) {
              $atom->otsFragment = $atomData['otsFragment'];
            }
            if (isset($atomData['createdAt'])) {
              $atom->createdAt = $atomData['createdAt'];
            }
            
            $molecule->atoms[] = $atom;
            
          } catch (\Exception $e) {
            throw new \Exception("Failed to reconstruct atom $index: " . $e->getMessage());
          }
        }
      }

      // Reconstruct validation context if available and requested
      if ($includeValidationContext) {
        if (isset($data['sourceWallet']) && $data['sourceWallet']) {
          $swData = $data['sourceWallet'];
          
          // Create source wallet for validation (without secret for security)
          $sourceWallet = new Wallet(
            secret: '',  // Empty string for security (PHP requires non-null)
            token: $swData['token'] ?? 'TEST',
            position: $swData['position'] ?? null,
            mlKemParameterSet: $molecule->mlKemParameterSet
          );
          
          // Set additional properties for validation context
          $sourceWallet->balance = Amount::exact($swData['balance'] ?? 0);
          $sourceWallet->address = $swData['address'] ?? null;
          $sourceWallet->bundle = $swData['bundle'] ?? null;
          
          $molecule->sourceWallet = $sourceWallet;
        }

        if (isset($data['remainderWallet']) && $data['remainderWallet']) {
          $rwData = $data['remainderWallet'];
          
          // Create remainder wallet for validation (without secret for security)
          $remainderWallet = new Wallet(
            secret: '',  // Empty string for security (PHP requires non-null)
            token: $rwData['token'] ?? 'TEST',
            position: $rwData['position'] ?? null,
            mlKemParameterSet: $molecule->mlKemParameterSet
          );
          
          // Set additional properties for validation context
          $remainderWallet->balance = Amount::exact($rwData['balance'] ?? 0);
          $remainderWallet->address = $rwData['address'] ?? null;
          $remainderWallet->bundle = $rwData['bundle'] ?? null;
          
          $molecule->remainderWallet = $remainderWallet;
        }
      }

      return $molecule;

    } catch (\Exception $e) {
      throw new \Exception("Molecule deserialization failed: " . $e->getMessage());
    }
  }

}
