#!/usr/bin/env php
<?php

/**
 * ML-DSA-87 CLI for the cross-SDK matrix (scripts/mldsa-matrix.sh in the monorepo).
 *
 * Byte arguments are lowercase hex, '-' meaning empty; one output line; exit 0 on success
 * (including a false verdict), 2 on bad usage, 1 on any other failure with the reason on stderr.
 *
 * Test helper, not shipped in the Composer archive: secrets and seeds are command-line arguments.
 * Use test vectors only.
 */

require_once __DIR__ . '/../vendor/autoload.php';

use WishKnish\KnishIO\Client\Libraries\Kcore;
use WishKnish\KnishIO\Client\Libraries\MlDsa87;
use WishKnish\KnishIO\Client\Wallet;

const USAGE = <<<TXT
Usage: mldsa-cli.php <command> [args...]
  backend
  pubkey <seed>
  sign <seed> <message> <context>
  sign-deterministic <seed> <message> <context>
  verify <publicKey> <message> <signature> <context>
  wallet-pubkey <secret> <token> <position> <otsVersion>
  wallet-sign <secret> <token> <position> <otsVersion> <message>
Byte arguments are hex; '-' means empty.

TXT;

final class UsageError extends Exception {}

function bytesArg ( string $value ): string {
  if ( $value === '-' ) {
    return '';
  }
  if ( strlen( $value ) % 2 !== 0 || !ctype_xdigit( $value ) ) {
    throw new UsageError( "not a hex byte string: $value" );
  }
  return (string) hex2bin( $value );
}

function wallet ( array $args ): Wallet {
  if ( !in_array( $args[ 3 ], [ '1', '2' ], true ) ) {
    throw new UsageError( 'otsVersion must be 1 or 2' );
  }
  return new Wallet( $args[ 0 ], $args[ 1 ], $args[ 2 ], otsVersion: (int) $args[ 3 ] );
}

/**
 * @throws UsageError
 */
function run ( string $command, array $args ): string {
  $arity = [ 'backend' => 0, 'pubkey' => 1, 'sign' => 3, 'sign-deterministic' => 3, 'verify' => 4, 'wallet-pubkey' => 4, 'wallet-sign' => 5 ];
  if ( !isset( $arity[ $command ] ) ) {
    throw new UsageError( "unknown command: $command" );
  }
  if ( count( $args ) !== $arity[ $command ] ) {
    throw new UsageError( "$command takes {$arity[ $command ]} arguments, got " . count( $args ) );
  }
  switch ( $command ) {
    case 'backend':
      return Kcore::hasMlDsa() ? 'kcore' : 'noble';
    case 'pubkey':
      return bin2hex( MlDsa87::publicKeyFromSeed( bytesArg( $args[ 0 ] ) ) );
    case 'sign':
      return bin2hex( MlDsa87::sign( bytesArg( $args[ 0 ] ), bytesArg( $args[ 1 ] ), bytesArg( $args[ 2 ] ) ) );
    case 'sign-deterministic':
      return bin2hex( MlDsa87::signDeterministic( bytesArg( $args[ 0 ] ), bytesArg( $args[ 1 ] ), bytesArg( $args[ 2 ] ) ) );
    case 'verify':
      return MlDsa87::verify( bytesArg( $args[ 0 ] ), bytesArg( $args[ 1 ] ), bytesArg( $args[ 2 ] ), bytesArg( $args[ 3 ] ) ) ? 'true' : 'false';
    case 'wallet-pubkey':
      $publicKey = wallet( $args )->getMlDsaPublicKey();
      if ( $publicKey === null ) {
        throw new RuntimeException( 'wallet has no ML-DSA key' );
      }
      return bin2hex( base64_decode( $publicKey, true ) );
    default:
      $message = bytesArg( $args[ 4 ] );
      return bin2hex( wallet( $args )->signMlDsa( $message ) );
  }
}

try {
  if ( $argc < 2 ) {
    throw new UsageError( 'missing command' );
  }
  echo run( $argv[ 1 ], array_slice( $argv, 2 ) ) . "\n";
  exit( 0 );
}
catch ( UsageError $e ) {
  fwrite( STDERR, 'mldsa-cli: ' . $e->getMessage() . "\n" . USAGE );
  exit( 2 );
}
catch ( Throwable $e ) {
  fwrite( STDERR, 'mldsa-cli: ' . get_class( $e ) . ': ' . $e->getMessage() . "\n" );
  exit( 1 );
}
