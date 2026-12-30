<?php

namespace WishKnish\KnishIO\Client\Recovery;

use WishKnish\KnishIO\Client\Exception\UnknownOutcomeException;
use WishKnish\KnishIO\Client\Wallet;

/**
 * The molecules signed or sent by the clients of this process. Each one has used up the one-time key
 * at its signing position, whatever became of it, so no different molecule is signed there again; the
 * identical one may be sent again.
 *
 * The record belongs to the process, not to a client, and nothing removes an entry from it. Other
 * processes, PHP workers and requests have their own: there, a stored RecoveryHandle has to be given
 * to the client.
 *
 * @package WishKnish\KnishIO\Client\Recovery
 */
final class SignedProposals {

  /** No request with the molecule has left this process */
  public const SIGNED = 'signed';

  /** The validator refused the request (HTTP 4xx) without executing it */
  public const REFUSED = 'refused';

  /** What the guard says about an earlier molecule. A later fact never gives way to an earlier rank. */
  private const DESCRIPTIONS = [
    self::SIGNED => 'was signed but not sent',
    self::REFUSED => 'was refused by the validator without being executed',
    ProposalOutcome::UNKNOWN => 'was sent and its outcome is not known',
    ProposalOutcome::PENDING => 'is still pending',
    ProposalOutcome::REJECTED => 'was rejected by the ledger. If the reason was temporary (the validator was catching up, had stopped writing, or the cell was inactive), send that molecule again with resubmit(). Otherwise this process cannot use the position again',
    ProposalOutcome::ACCEPTED => 'was accepted by the ledger',
  ];

  /**
   * By signing position (see {@see key()}), then by molecular hash: the identity (null when it is not
   * known), what is known, and the handle. An accepted molecule has none, which keeps its entry small.
   *
   * @var array<string, array<string, array{bundle: string|null, state: string, handle: RecoveryHandle|null}>>
   */
  private static array $byPosition = [];

  /**
   * @var array<string, string> key of the signing position by molecular hash
   */
  private static array $positions = [];

  /**
   * Holds a position for the molecule about to be signed there
   *
   * @param string $bundle
   * @param string $position
   * @param string $molecularHash
   *
   * @return bool false when this very molecule already held it
   * @throws UnknownOutcomeException when a different molecule was signed at $position
   */
  public static function reserve ( string $bundle, string $position, string $molecularHash ): bool {
    self::claim( $bundle, $position, $molecularHash );
    if ( isset( self::$positions[ $molecularHash ] ) ) {
      return false;
    }
    self::add( $bundle, $position, $molecularHash, self::SIGNED );
    return true;
  }

  /**
   * Undoes reserve() for a molecule that could not be signed
   *
   * @param string $molecularHash
   */
  public static function release ( string $molecularHash ): void {
    unset( self::$byPosition[ self::$positions[ $molecularHash ] ][ $molecularHash ], self::$positions[ $molecularHash ] );
  }

  /**
   * Records what is known about a molecule. A refused or lost repetition does not take back what was
   * known before.
   *
   * @param RecoveryHandle $handle
   * @param string $state SIGNED, REFUSED or a ProposalOutcome status
   */
  public static function record ( RecoveryHandle $handle, string $state ): void {
    $hash = $handle->molecularHash();
    if ( !isset( self::$positions[ $hash ] ) ) {
      self::add( $handle->bundle(), (string) $handle->signingPosition(), $hash, $state );
    }
    $entry = &self::$byPosition[ self::$positions[ $hash ] ][ $hash ];
    $ranks = array_flip( array_keys( self::DESCRIPTIONS ) );
    if ( $ranks[ $state ] > $ranks[ $entry[ 'state' ] ] ) {
      $entry[ 'state' ] = $state;
    }
    $entry[ 'handle' ] = $entry[ 'state' ] === ProposalOutcome::ACCEPTED ? null : $entry[ 'handle' ] ?? $handle;
  }

  /**
   * Records a molecule signed elsewhere, unless more is known about it here
   *
   * @param RecoveryHandle $handle
   */
  public static function restore ( RecoveryHandle $handle ): void {
    if ( !isset( self::$positions[ $handle->molecularHash() ] ) ) {
      self::record( $handle, ProposalOutcome::UNKNOWN );
    }
  }

  /**
   * The sign-in of an identity whose outcome is not known, if any
   *
   * @param string $bundle
   *
   * @return RecoveryHandle|null
   */
  public static function undecidedSignIn ( string $bundle ): ?RecoveryHandle {
    foreach ( self::$byPosition as $entries ) {
      foreach ( $entries as [ 'bundle' => $signer, 'handle' => $handle, 'state' => $state ] ) {
        if ( $handle?->isSignIn() && $signer === strtolower( $bundle ) && in_array( $state, [ ProposalOutcome::UNKNOWN, ProposalOutcome::PENDING ], true ) ) {
          return $handle;
        }
      }
    }
    return null;
  }

  /**
   * @param string|null $molecularHash
   *
   * @return RecoveryHandle|null the handle of this very molecule, unless it is unknown here or accepted
   */
  public static function find ( ?string $molecularHash ): ?RecoveryHandle {
    $position = self::$positions[ $molecularHash ?? '' ] ?? null;
    return $position === null ? null : self::$byPosition[ $position ][ $molecularHash ][ 'handle' ];
  }

  /**
   * As {@see find()}, for a molecule about to be sent to the validator at $uri. The handle follows a
   * molecule that was never sent when the client has moved to another validator since it was signed.
   *
   * @param string $molecularHash
   * @param string $uri
   *
   * @return RecoveryHandle|null
   */
  public static function findFor ( string $molecularHash, string $uri ): ?RecoveryHandle {
    $handle = self::find( $molecularHash );
    if ( $handle === null || $handle->uri() === $uri ) {
      return $handle;
    }
    $entry = &self::$byPosition[ self::$positions[ $molecularHash ] ][ $molecularHash ];
    if ( $entry[ 'state' ] === self::SIGNED ) {
      $entry[ 'handle' ] = $handle->withUri( $uri );
    }
    return $entry[ 'handle' ];
  }

  /**
   * Refuses a position that a different molecule of the identity holds
   *
   * @param string|null $bundle the identity; null matches every one
   * @param string|null $position
   * @param string|null $molecularHash hash of the molecule to sign or send, or null when it is not built yet
   *
   * @throws UnknownOutcomeException when a different molecule was signed at $position
   */
  public static function claim ( ?string $bundle, ?string $position, ?string $molecularHash = null ): void {
    foreach ( $position ? self::$byPosition[ self::key( $position ) ] ?? [] : [] as $hash => $entry ) {
      if ( (string) $hash !== $molecularHash && ( $bundle === null || $entry[ 'bundle' ] === null || $entry[ 'bundle' ] === strtolower( $bundle ) ) ) {
        throw UnknownOutcomeException::forSpentPosition( (string) $hash, self::DESCRIPTIONS[ $entry[ 'state' ] ], $entry[ 'handle' ] );
      }
    }
  }

  /**
   * @param string|null $bundle
   * @param string $position
   * @param string $molecularHash
   * @param string $state
   */
  private static function add ( ?string $bundle, string $position, string $molecularHash, string $state ): void {
    $key = self::key( $position );
    self::$positions[ $molecularHash ] = $key;
    self::$byPosition[ $key ][ $molecularHash ] = [ 'bundle' => $bundle === null ? null : strtolower( $bundle ), 'state' => $state, 'handle' => null ];
  }

  /**
   * The key derivation reads a position as a number, so letter case and leading zeros do not make
   * another one
   *
   * @param string $position
   *
   * @return string
   */
  private static function key ( string $position ): string {
    return $position === '' ? '' : ( ltrim( strtolower( Wallet::positionHex( $position ) ), '0' ) ?: '0' );
  }

}
