<?php

namespace WishKnish\KnishIO\Client\Recovery;

/**
 * What is known about a signed molecule after KnishIOClient::resolveOutcome()
 *
 * @package WishKnish\KnishIO\Client\Recovery
 */
final class ProposalOutcome {

  public const ACCEPTED = 'accepted';
  public const REJECTED = 'rejected';
  public const PENDING = 'pending';
  /** The validator gave no answer about the molecule: not a rejection */
  public const UNKNOWN = 'unknown';

  /**
   * @param string $molecularHash
   * @param string $status one of the constants above
   * @param string|null $reason
   */
  public function __construct (
    public readonly string $molecularHash,
    public readonly string $status,
    public readonly ?string $reason = null
  ) {
  }

  /**
   * @param string $molecularHash
   * @param mixed $data a `{ molecularHash status reason }` reply
   *
   * @return self|null null when the reply does not state the status of that molecule
   */
  public static function fromReply ( string $molecularHash, mixed $data ): ?self {
    if ( !is_array( $data ) || ( $data[ 'molecularHash' ] ?? null ) !== $molecularHash
      || !in_array( $data[ 'status' ] ?? null, [ self::ACCEPTED, self::REJECTED, self::PENDING ], true ) ) {
      return null;
    }
    $reason = $data[ 'reason' ] ?? null;
    return new self( $molecularHash, $data[ 'status' ], is_string( $reason ) && $reason !== '' ? $reason : null );
  }

  /**
   * @return bool whether the ledger has decided: accepted or rejected
   */
  public function isFinal (): bool {
    return $this->status === self::ACCEPTED || $this->status === self::REJECTED;
  }

}
