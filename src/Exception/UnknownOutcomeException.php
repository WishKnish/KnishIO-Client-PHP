<?php

namespace WishKnish\KnishIO\Client\Exception;

use Throwable;
use WishKnish\KnishIO\Client\Recovery\RecoveryHandle;

/**
 * A signed molecule may have reached the validator, but the reply does not say whether the ledger
 * accepted it. This is neither a success nor a rejection: do not build the write again. Keep
 * {@see handle()} and ask KnishIOClient::resolveOutcome().
 *
 * Also thrown instead of signing a molecule at the one-time position of an earlier one. The handle is
 * then that of the earlier molecule, and the message says what became of it; one that was accepted has
 * no handle, only its {@see molecularHash()}.
 *
 * @package WishKnish\KnishIO\Client\Exception
 */
class UnknownOutcomeException extends BaseException {

  /**
   * @var string
   */
  private string $molecularHash = '';

  /**
   * @param RecoveryHandle $handle
   * @param string $cause
   * @param Throwable|null $previous
   *
   * @return self
   */
  public static function forHandle ( RecoveryHandle $handle, string $cause, ?Throwable $previous = null ): self {
    $exception = new self( 'The outcome of molecule ' . $handle->molecularHash() . ' is unknown: ' . $cause . '.', 2, $previous );
    $exception->molecularHash = $handle->molecularHash();
    return $exception->withRecoveryHandle( $handle );
  }

  /**
   * @param string $molecularHash the earlier molecule
   * @param string $fate what became of it
   * @param RecoveryHandle|null $handle its handle, if there still is one
   *
   * @return self
   */
  public static function forSpentPosition ( string $molecularHash, string $fate, ?RecoveryHandle $handle ): self {
    $exception = new self( 'Nothing was signed: molecule ' . $molecularHash . ' already used this signing position, and it ' . $fate . '.', 2 );
    $exception->molecularHash = $molecularHash;
    return $handle === null ? $exception : $exception->withRecoveryHandle( $handle );
  }

  /**
   * @return string
   */
  public function molecularHash (): string {
    return $this->molecularHash;
  }

  /**
   * @return RecoveryHandle|null null only when an accepted molecule holds the position, or one that is
   *   being signed at this moment
   */
  public function handle (): ?RecoveryHandle {
    return $this->recoveryHandle();
  }

}
