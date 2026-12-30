<?php
/*
        Powered by Knish.IO: Connecting a Decentralized World

Please visit https://github.com/WishKnish/KnishIO-Client-PHP for information.

License: https://github.com/WishKnish/KnishIO-Client-PHP/blob/master/LICENSE
 */

namespace WishKnish\KnishIO\Client {

  /**
   * Stands in for the built-in ceil() that Molecule::sign() calls once its one-time signature exists,
   * so that every signature is seen, also of molecules that are never sent. It has to be loaded before
   * the first molecule is signed: TestCase.php does that.
   */
  function ceil ( int|float $num ): float {
    $caller = debug_backtrace( DEBUG_BACKTRACE_PROVIDE_OBJECT, 2 )[ 1 ] ?? [];
    if ( ( $caller[ 'function' ] ?? null ) === 'sign' && ( $caller[ 'object' ] ?? null ) instanceof Molecule ) {
      Tests\SignatureLog::$signatures[] = [ $caller[ 'object' ]->atoms[ 0 ]->position, $caller[ 'object' ]->molecularHash ];
      if ( Tests\SignatureLog::$onSignature !== null ) {
        ( Tests\SignatureLog::$onSignature )();
      }
    }
    return \ceil( $num );
  }
}

namespace WishKnish\KnishIO\Client\Tests {

  /** Position and molecular hash of every signature made in this process */
  final class SignatureLog {

    /** @var array<int, array{0: string, 1: string}> */
    public static array $signatures = [];

    /** Runs inside sign(), when the signature exists and sign() has not returned */
    public static ?\Closure $onSignature = null;

    /**
     * @return array<string, string[]> the different molecules signed at each position
     */
    public static function hashesByPosition (): array {
      $hashes = [];
      foreach ( self::$signatures as [ $position, $hash ] ) {
        $hashes[ $position ][ $hash ] = $hash;
      }
      return array_map( 'array_values', $hashes );
    }
  }
}
