<?php

namespace WishKnish\KnishIO\Client\Libraries;

use BI\BigInteger;
use WishKnish\KnishIO\Client\Exception\TransferAmountException;

/**
 * Exact token amounts: whole numbers in the signed 64-bit range the ledger stores per atom. Nothing
 * here goes through a float, which cannot hold every whole number above 2^53.
 *
 * @package WishKnish\KnishIO\Client\Libraries
 */
final class Amount {

  /** Above this magnitude a float no longer identifies one whole number (2^53 - 1) */
  public const MAX_SAFE_FLOAT = 9007199254740991;

  /**
   * The whole number $value stands for: an int, a decimal string such as "9007199254740993" (an
   * all-zero fraction is allowed), or a float that is whole and at most 2^53 - 1.
   *
   * @param mixed $value
   *
   * @return int
   * @throws TransferAmountException for a fraction, a value outside the signed 64-bit range, a float
   *   too large to be exact, or anything that is not a number
   */
  public static function exact ( mixed $value ): int {
    if ( is_int( $value ) ) {
      return $value;
    }
    if ( is_float( $value ) ) {
      if ( abs( $value ) > self::MAX_SAFE_FLOAT ) {
        throw new TransferAmountException( 'An amount above 2^53 - 1 must be an integer or a string, not a float.' );
      }
      if ( floor( $value ) !== $value ) {
        throw new TransferAmountException( 'An amount must be a whole number.' );
      }
      return (int) $value;
    }
    $parsed = is_string( $value ) ? self::parseWhole( $value ) : null;
    if ( $parsed === null ) {
      throw new TransferAmountException( 'An amount must be a whole number.' );
    }
    return $parsed;
  }

  /**
   * {@see exact()}, refusing negative amounts
   *
   * @param mixed $value
   *
   * @return int
   * @throws TransferAmountException
   */
  public static function credit ( mixed $value ): int {
    $amount = self::exact( $value );
    if ( $amount < 0 ) {
      throw new TransferAmountException( 'An amount must not be negative.' );
    }
    return $amount;
  }

  /**
   * The exact total of non-negative amounts, itself within the signed 64-bit range
   *
   * @param array $values
   *
   * @return int
   * @throws TransferAmountException
   */
  public static function total ( array $values ): int {
    return self::exact( self::sum( array_map( self::credit( ... ), $values ) )->toDec() );
  }

  /**
   * The exact sum of any integers, however large it gets
   *
   * @param int[] $values
   *
   * @return BigInteger
   */
  public static function sum ( array $values ): BigInteger {
    return array_reduce( $values, static fn( BigInteger $sum, int $value ): BigInteger => $sum->add( $value ), new BigInteger( 0 ) );
  }

  /**
   * @param string $value
   *
   * @return int|null the number a whole decimal string stands for, or null when it is not one
   * @throws TransferAmountException when it is one, outside the signed 64-bit range
   */
  public static function parseWhole ( string $value ): ?int {
    if ( !preg_match( '/^(-?)0*(\d+)(?:\.0+)?$/D', $value, $parts ) ) {
      return null;
    }
    $canonical = ( $parts[ 2 ] === '0' ? '' : $parts[ 1 ] ) . $parts[ 2 ];
    // An out-of-range string saturates when cast, so it does not survive the round trip
    $amount = (int) $canonical;
    if ( (string) $amount !== $canonical ) {
      throw new TransferAmountException( 'An amount must fit a signed 64-bit integer.' );
    }
    return $amount;
  }

}
