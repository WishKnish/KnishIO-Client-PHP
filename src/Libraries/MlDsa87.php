<?php

namespace WishKnish\KnishIO\Client\Libraries;

use Exception;
use WishKnish\KnishIO\Client\Exception\CryptoException;

/**
 * ML-DSA-87 (FIPS 204), pure variant, external interface with an optional context string of at
 * most 255 bytes; see docs/ML_DSA_SPECIFICATION.md. A library-level primitive, not a ledger
 * signature scheme.
 *
 * The private key is the 32-byte key-generation seed. sign() is hedged (fresh randomness per
 * signature); signDeterministic() is the FIPS 204 deterministic variant. Backends: libkcore 0.3.0+
 * through FFI when it is loaded and exports ML-DSA, else the Node helper running
 * @noble/post-quantum. All values are raw byte strings.
 *
 * @package WishKnish\KnishIO\Client\Libraries
 */
final class MlDsa87 {

  public const SEED_BYTES = 32;
  public const PUBLIC_KEY_BYTES = 2592;
  public const SIGNATURE_BYTES = 4627;
  public const CONTEXT_MAX_BYTES = 255;

  /**
   * @throws CryptoException
   */
  public static function publicKeyFromSeed ( string $seed ): string {
    self::checkSeed( $seed );
    $pair = Kcore::mldsa87Keypair( $seed );
    if ( $pair !== null ) {
      $publicKey = $pair[ 'publicKey' ];
      $secretKey = $pair[ 'secretKey' ];
      unset( $pair );
      sodium_memzero( $secretKey );
      return $publicKey;
    }
    try {
      return self::decode( NobleMLKEMBridge::mldsaPublicKey( bin2hex( $seed ) ), self::PUBLIC_KEY_BYTES );
    }
    catch ( CryptoException $e ) {
      throw $e;
    }
    catch ( Exception $e ) {
      throw new CryptoException( 'ML-DSA-87 key generation failed: ' . $e->getMessage(), 1, $e );
    }
  }

  /**
   * Hedged signature: 32 fresh random bytes per call.
   *
   * @throws CryptoException for a wrong-length seed or a context over 255 bytes
   */
  public static function sign ( string $seed, string $message, string $context = '' ): string {
    return self::signWithRnd( $seed, $message, $context, null );
  }

  /**
   * FIPS 204 deterministic signature (rnd = 32 zero bytes): the same inputs always give the same
   * signature. FIPS 204 recommends hedged signing (sign()) where side channels are a concern.
   *
   * @throws CryptoException for a wrong-length seed or a context over 255 bytes
   */
  public static function signDeterministic ( string $seed, string $message, string $context = '' ): string {
    return self::signWithRnd( $seed, $message, $context, str_repeat( "\0", 32 ) );
  }

  /**
   * False for any invalid signature, including wrong-length keys or signatures and contexts over
   * 255 bytes.
   *
   * @throws CryptoException when no backend can run
   */
  public static function verify ( string $publicKey, string $message, string $signature, string $context = '' ): bool {
    if ( strlen( $publicKey ) !== self::PUBLIC_KEY_BYTES || strlen( $signature ) !== self::SIGNATURE_BYTES || strlen( $context ) > self::CONTEXT_MAX_BYTES ) {
      return false;
    }
    $valid = Kcore::mldsa87Verify( $publicKey, $message, $signature, $context );
    if ( $valid !== null ) {
      return $valid;
    }
    try {
      return NobleMLKEMBridge::mldsaVerify( base64_encode( $publicKey ), base64_encode( $message ), base64_encode( $signature ), base64_encode( $context ) );
    }
    catch ( Exception $e ) {
      throw new CryptoException( 'ML-DSA-87 verification failed to run: ' . $e->getMessage(), 1, $e );
    }
  }

  /**
   * @param string|null $rnd 32 bytes of signing randomness; null signs hedged
   *
   * @throws CryptoException
   */
  private static function signWithRnd ( string $seed, string $message, string $context, ?string $rnd ): string {
    self::checkSeed( $seed );
    if ( strlen( $context ) > self::CONTEXT_MAX_BYTES ) {
      throw new CryptoException( 'ML-DSA-87 context must be at most ' . self::CONTEXT_MAX_BYTES . ' bytes, got ' . strlen( $context ) );
    }
    $pair = Kcore::mldsa87Keypair( $seed );
    if ( $pair !== null ) {
      $secretKey = $pair[ 'secretKey' ];
      unset( $pair );
      $signature = Kcore::mldsa87Sign( $secretKey, $message, $rnd, $context );
      sodium_memzero( $secretKey );
      if ( $signature === null ) {
        throw new CryptoException( 'ML-DSA-87 signing failed in libkcore' );
      }
      return $signature;
    }
    try {
      return self::decode( NobleMLKEMBridge::mldsaSign( bin2hex( $seed ), base64_encode( $message ), $rnd === null ? null : bin2hex( $rnd ), base64_encode( $context ) ), self::SIGNATURE_BYTES );
    }
    catch ( CryptoException $e ) {
      throw $e;
    }
    catch ( Exception $e ) {
      throw new CryptoException( 'ML-DSA-87 signing failed: ' . $e->getMessage(), 1, $e );
    }
  }

  /**
   * @throws CryptoException
   */
  private static function checkSeed ( string $seed ): void {
    if ( strlen( $seed ) !== self::SEED_BYTES ) {
      throw new CryptoException( 'ML-DSA-87 seed must be ' . self::SEED_BYTES . ' bytes, got ' . strlen( $seed ) );
    }
  }

  /**
   * @throws CryptoException
   */
  private static function decode ( string $base64, int $length ): string {
    $raw = base64_decode( $base64, true );
    if ( $raw === false || strlen( $raw ) !== $length ) {
      throw new CryptoException( 'Invalid ML-DSA-87 value from the Noble helper' );
    }
    return $raw;
  }
}
