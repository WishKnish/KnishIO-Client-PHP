<?php
/*
 * Loopback GraphQL server for FakeValidator: keep-alive HTTP/1.1, one process, faults by mode.
 * Usage: php fake-validator-server.php STATE_FILE LOG_FILE (prints its host:port).
 * It models what the client can observe of a validator: the ContinuID head moves with the I atom of
 * every accepted molecule (of an AUTH-signed one only when there is no head), a stored hash is refused as a duplicate, and a recovery receipt finishes a pending molecule.
 */

require __DIR__ . '/../vendor/autoload.php';

use WishKnish\KnishIO\Client\Libraries\Crypto\Shake256;
use WishKnish\KnishIO\Client\Wallet;

[ , $stateFile, $logFile ] = $argv;
$ledger = [ 'molecules' => [], 'head' => json_decode( file_get_contents( $stateFile ), true )[ 'head' ] ?? null ];
$clientKey = null;
$serverWallet = static function (): Wallet {
  static $wallet = null;
  return $wallet ??= new Wallet( str_repeat( 'a55a', 512 ), 'AUTH', str_repeat( 'cd', 32 ) );
};

/** Marks a stored molecule accepted and moves the head */
$accept = static function ( string $hash ) use ( &$ledger ): void {
  $ledger[ 'molecules' ][ $hash ][ 'status' ] = 'accepted';
  // An authorization from an AUTH wallet is unproven: it leaves an existing head alone
  if ( $ledger[ 'head' ] !== null && $ledger[ 'molecules' ][ $hash ][ 'atoms' ][ 0 ][ 'token' ] === 'AUTH' ) {
    return;
  }
  foreach ( $ledger[ 'molecules' ][ $hash ][ 'atoms' ] as $atom ) {
    if ( $atom[ 'isotope' ] === 'I' ) {
      $ledger[ 'head' ] = [ 'position' => $atom[ 'position' ], 'address' => $atom[ 'walletAddress' ], 'bundleHash' => $atom[ 'metaId' ] ];
    }
  }
};

/** @return array{0: int, 1: mixed}|string status and body, or 'drop', 'hang' or 'truncate' */
$answer = static function ( array $request, string $token, array $state, array &$entry ) use ( &$ledger, &$clientKey, $serverWallet, $accept ): array|string {
  $query = $request[ 'query' ];
  $variables = $request[ 'variables' ];
  $modes = $state[ 'modes' ] ?? [];
  $errors = [ [ 'message' => 'Internal error' ] ];

  if ( str_contains( $query, 'ContinuId(' ) ) {
    $entry[ 'op' ] = 'ContinuId';
    $head = $ledger[ 'head' ] === null ? null : $ledger[ 'head' ] + [
      'type' => 'regular', 'tokenSlug' => 'USER', 'batchId' => null, 'characters' => 'BASE64', 'pubkey' => null, 'amount' => '0', 'createdAt' => '1700000000000',
    ];
    return match ( $modes[ 'ContinuId' ] ?? 'ok' ) {
      'ok' => [ 200, [ 'data' => [ 'ContinuId' => $head ] ] ],
      'first head' => [ 200, [ 'data' => [ 'ContinuId' => $state[ 'head' ] + $head ] ] ], // a node that lags behind
      'head in upper case' => [ 200, [ 'data' => [ 'ContinuId' => [ 'position' => strtoupper( $head[ 'position' ] ) ] + $head ] ] ],
      'head with leading zeros' => [ 200, [ 'data' => [ 'ContinuId' => [ 'position' => '00' . $head[ 'position' ] ] + $head ] ] ],
      'no head' => [ 200, [ 'data' => [ 'ContinuId' => null ] ] ],
      'null and errors' => [ 200, [ 'data' => [ 'ContinuId' => null ], 'errors' => $errors ] ],
      'head and errors' => [ 200, [ 'data' => [ 'ContinuId' => $head ], 'errors' => $errors ] ],
      'data null and errors' => [ 200, [ 'data' => null, 'errors' => $errors ] ],
      'errors only' => [ 200, [ 'errors' => $errors ] ],
      'HTTP 500 with a clean null' => [ 500, [ 'data' => [ 'ContinuId' => null ] ] ],
      'HTTP 403 with a clean null' => [ 403, [ 'data' => [ 'ContinuId' => null ] ] ],
      'redirect with a clean null' => [ 302, [ 'data' => [ 'ContinuId' => null ] ] ],
      'field missing' => [ 200, [ 'data' => [ 'Other' => null ] ] ],
      'empty data' => [ 200, [ 'data' => [] ] ],
      'JSON null' => [ 200, 'null' ],
      'JSON number' => [ 200, '5' ],
      'malformed JSON' => [ 200, '{"data":{"ContinuId":null' ],
      'empty list' => [ 200, [ 'data' => [ 'ContinuId' => [] ] ] ],
      'false' => [ 200, [ 'data' => [ 'ContinuId' => false ] ] ],
      'empty string' => [ 200, [ 'data' => [ 'ContinuId' => '' ] ] ],
      'another bundle' => [ 200, [ 'data' => [ 'ContinuId' => [ 'bundleHash' => str_repeat( 'e', 64 ) ] + $head ] ] ],
      'another token' => [ 200, [ 'data' => [ 'ContinuId' => [ 'tokenSlug' => 'AUTH' ] + $head ] ] ],
      'no position' => [ 200, [ 'data' => [ 'ContinuId' => [ 'position' => null ] + $head ] ] ],
      'short position' => [ 200, [ 'data' => [ 'ContinuId' => [ 'position' => 'abc' ] + $head ] ] ],
      'no address' => [ 200, [ 'data' => [ 'ContinuId' => [ 'address' => null ] + $head ] ] ],
      'an address of another secret' => [ 200, [ 'data' => [ 'ContinuId' => [ 'address' => str_repeat( 'b', 64 ) ] + $head ] ] ],
      default => $modes[ 'ContinuId' ],
    };
  }

  if ( str_contains( $query, 'ProposeMolecule(' ) ) {
    $molecule = $variables[ 'molecule' ];
    $hash = $molecule[ 'molecularHash' ];
    $first = $molecule[ 'atoms' ][ 0 ];
    $entry += [
      'op' => 'ProposeMolecule', 'hash' => $hash, 'cellSlug' => $molecule[ 'cellSlug' ], 'isotope' => $first[ 'isotope' ], 'signingToken' => $first[ 'token' ],
      'position' => $first[ 'position' ], 'values' => array_values( array_filter( array_column( $molecule[ 'atoms' ], 'value' ), 'is_string' ) ),
      'digest' => $request[ 'extensions' ][ 'knishioRecovery' ] ?? null, 'molecule' => hash( 'sha256', json_encode( $molecule ) ),
    ];
    foreach ( $first[ 'meta' ] as $meta ) {
      if ( $meta[ 'key' ] === 'walletPubkey' ) {
        $clientKey = $meta[ 'value' ];
      }
    }
    $mode = $modes[ $first[ 'isotope' ] ] ?? 'ok';
    $result = static fn( ?string $status, ?string $reason = null, ?string $payload = null ): array => [ 200, [ 'data' => [ 'ProposeMolecule' => [
      'molecularHash' => $hash, 'height' => 0, 'depth' => 0, 'status' => $status, 'reason' => $reason, 'payload' => $payload, 'createdAt' => $molecule[ 'createdAt' ],
    ] ] ] ];
    if ( $mode === 'forget the rejection' ) {
      unset( $ledger[ 'molecules' ][ $hash ] );
      $mode = 'ok';
    }
    if ( isset( $ledger[ 'molecules' ][ $hash ] ) ) {
      return $result( 'rejected', 'Molecule with this hash already exists in the ledger' );
    }
    if ( $mode === 'reject' || $mode === 'reject and move the head' ) {
      $ledger[ 'molecules' ][ $hash ] = [ 'status' => 'pending', 'digest' => $entry[ 'digest' ], 'atoms' => $molecule[ 'atoms' ] ];
      if ( $mode === 'reject and move the head' ) {
        $accept( $hash );
      }
      $ledger[ 'molecules' ][ $hash ][ 'status' ] = 'rejected';
      return $result( 'rejected', 'ContinuID chain violation' );
    }
    if ( preg_match( '/^HTTP (4\d\d)$/', $mode, $parts ) && $parts[ 1 ] !== '408' ) {
      return [ (int) $parts[ 1 ], 'refused' ];
    }
    if ( $mode === 'lost before commit' ) {
      return 'drop';
    }
    $ledger[ 'molecules' ][ $hash ] = [ 'status' => 'pending', 'digest' => $entry[ 'digest' ], 'atoms' => $molecule[ 'atoms' ] ];
    if ( $mode === 'pending, reply lost' ) {
      return 'drop';
    }
    $accept( $hash );
    $payload = $first[ 'isotope' ] === 'U'
      ? json_encode( [ 'token' => 'session-' . substr( $hash, 0, 8 ), 'expiresAt' => (string) ( time() + 3600 ), 'pubkey' => $serverWallet()->pubkey, 'encrypt' => false ] )
      : null;
    $wrongHash = $result( 'accepted' );
    $wrongHash[ 1 ][ 'data' ][ 'ProposeMolecule' ][ 'molecularHash' ] = str_repeat( '0', 64 );
    return match ( $mode ) {
      'ok' => $result( 'accepted', null, $payload ),
      'accepted with errors' => [ 200, $result( 'accepted' )[ 1 ] + [ 'errors' => $errors ] ],
      'malformed payload' => $result( 'accepted', null, '{"token":' ),
      'null payload' => $result( 'accepted' ),
      'accepted, reply lost' => 'drop',
      'timeout' => 'hang',
      'truncated' => 'truncate',
      'HTTP 408', 'HTTP 500', 'HTTP 503' => [ (int) substr( $mode, 5 ), $result( 'accepted' )[ 1 ] ],
      'redirect' => [ 307, '' ],
      'not JSON' => [ 200, '<html>' ],
      'errors' => [ 200, [ 'data' => null, 'errors' => $errors ] ],
      'wrong hash' => $wrongHash,
      'no status' => $result( null ),
      'status pending' => $result( 'pending' ),
      'undecryptable' => [ 200, [ 'data' => [ 'CipherHash' => [ 'hash' => '{"x":{"cipherText":"","encryptedMessage":""}}' ] ] ] ],
    };
  }

  if ( str_contains( $query, 'RecoverMolecule(' ) || str_contains( $query, 'moleculeStatus(' ) ) {
    $isRecovery = str_contains( $query, 'RecoverMolecule(' );
    $field = $isRecovery ? 'RecoverMolecule' : 'moleculeStatus';
    $entry[ 'op' ] = $field;
    $mode = $modes[ $field ] ?? 'ok';
    if ( $mode === 'old validator' ) {
      return [ 200, [ 'data' => null, 'errors' => [ [ 'message' => 'Unknown field "' . $field . '" on type "' . ( $isRecovery ? 'Mutation' : 'Query' ) . '"' ] ] ] ];
    }
    if ( $mode === 'drop' ) {
      return 'drop';
    }
    $hash = $variables[ $isRecovery ? 'molecularHash' : 'hash' ];
    $stored = $ledger[ 'molecules' ][ $hash ] ?? null;
    if ( $isRecovery ) {
      $digest = bin2hex( Shake256::hash( 'knishio-recovery:v1:' . $hash . ':' . $variables[ 'recoverySecret' ], 32 ) );
      if ( $stored === null || $stored[ 'digest' ] !== $digest ) {
        return [ 200, [ 'data' => [ $field => null ] ] ];
      }
      if ( $stored[ 'status' ] === 'pending' && $mode === 'ok' ) {
        $accept( $hash );
      }
    }
    elseif ( $token === '' ) {
      return [ 200, [ 'data' => null, 'errors' => [ [ 'message' => 'Unauthenticated' ] ] ] ];
    }
    if ( $stored !== null && $mode === 'rejected' ) {
      $ledger[ 'molecules' ][ $hash ][ 'status' ] = 'rejected';
    }
    $status = $ledger[ 'molecules' ][ $hash ][ 'status' ] ?? null;
    return [ 200, [ 'data' => [ $field => $status === null ? null : [ 'molecularHash' => $hash, 'status' => $status, 'reason' => $status === 'rejected' ? 'Balance changed' : null ] ] ] ];
  }

  if ( str_contains( $query, 'Balance(' ) ) {
    $entry[ 'op' ] = 'Balance';
    return match ( $modes[ 'Balance' ] ?? 'ok' ) {
      'ok' => [ 200, [ 'data' => [ 'Balance' => $state[ 'balance' ] ?? null ] ] ],
      'null and errors' => [ 200, [ 'data' => [ 'Balance' => null ], 'errors' => $errors ] ],
      'HTTP 500 with a clean null' => [ 500, [ 'data' => [ 'Balance' => null ] ] ],
    };
  }

  if ( str_contains( $query, 'AccessToken(' ) ) {
    $entry += [ 'op' => 'AccessToken', 'cellSlug' => $variables[ 'cellSlug' ] ];
    if ( ( $modes[ 'AccessToken' ] ?? 'ok' ) !== 'ok' ) {
      return [ 403, 'refused' ];
    }
    return [ 200, [ 'data' => [ 'AccessToken' => [ 'token' => 'guest-token', 'expiresAt' => (string) ( time() + 3600 ), 'pubkey' => $serverWallet()->pubkey, 'time' => 1, 'key' => '', 'encrypt' => false ] ] ] ];
  }

  $entry[ 'op' ] = 'Token';
  return [ 200, [ 'data' => [ 'Token' => [ [ 'slug' => 'TOK', 'fungibility' => 'fungible' ] ] ] ] ];
};

$server = stream_socket_server( 'tcp://127.0.0.1:0' );
echo stream_socket_get_name( $server, false ), "\n";
$connections = [];
$buffers = [];

while ( true ) {
  $ready = [ $server, ...$connections ];
  $none = null;
  if ( !stream_select( $ready, $none, $none, 60 ) ) {
    exit; // the test process is gone
  }
  foreach ( $ready as $connection ) {
    if ( $connection === $server ) {
      $accepted = stream_socket_accept( $server );
      $connections[ (int) $accepted ] = $accepted;
      $buffers[ (int) $accepted ] = '';
      continue;
    }
    $id = (int) $connection;
    $close = static function () use ( &$connections, $connection, $id ): void {
      stream_socket_shutdown( $connection, STREAM_SHUT_RDWR );
      unset( $connections[ $id ] );
    };
    $data = fread( $connection, 65536 );
    if ( $data === '' || $data === false ) {
      $close();
      continue;
    }
    $buffers[ $id ] .= $data;
    $split = strpos( $buffers[ $id ], "\r\n\r\n" );
    if ( $split === false ) {
      continue;
    }
    $headers = substr( $buffers[ $id ], 0, $split );
    $body = substr( $buffers[ $id ], $split + 4 );
    if ( stripos( $headers, 'Transfer-Encoding: chunked' ) !== false ) {
      if ( !str_ends_with( $body, "0\r\n\r\n" ) ) {
        continue;
      }
      $raw = '';
      while ( ( $size = hexdec( substr( $body, 0, strpos( $body, "\r\n" ) ) ) ) > 0 ) {
        $start = strpos( $body, "\r\n" ) + 2;
        $raw .= substr( $body, $start, $size );
        $body = substr( $body, $start + $size + 2 );
      }
      $body = $raw;
    }
    elseif ( preg_match( '/Content-Length: (\d+)/i', $headers, $parts ) && strlen( $body ) < (int) $parts[ 1 ] ) {
      continue;
    }
    $buffers[ $id ] = '';

    $request = json_decode( $body, true );
    $token = preg_match( '/^x-auth-token: ?(\S+)/mi', $headers, $parts ) ? $parts[ 1 ] : '';
    $isEncrypted = str_contains( $request[ 'query' ], 'CipherHash' );
    if ( $isEncrypted ) {
      $request = $serverWallet()->decryptMyMessageML( json_decode( $request[ 'variables' ][ 'Hash' ], true ) );
    }
    $entry = [ 'connection' => $id, 'open' => count( $connections ), 'token' => $token, 'encrypted' => $isEncrypted ];
    $reply = $answer( $request, $token, json_decode( file_get_contents( $stateFile ), true ), $entry );
    file_put_contents( $logFile, json_encode( $entry ) . "\n", FILE_APPEND );

    if ( $reply === 'drop' ) {
      $close();
      continue;
    }
    if ( $reply === 'hang' ) {
      continue;
    }
    if ( $reply === 'truncate' ) {
      fwrite( $connection, "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: 5000\r\n\r\n{\"data\":{\"ProposeMolecule\":{" );
      $close();
      continue;
    }
    [ $status, $body ] = $reply;
    if ( $isEncrypted && is_array( $body ) && !isset( $body[ 'data' ][ 'CipherHash' ] ) ) {
      $body = [ 'data' => [ 'CipherHash' => [ 'hash' => json_encode( $serverWallet()->encryptStringML( $body, $clientKey ) ) ] ] ];
    }
    $body = is_string( $body ) ? $body : json_encode( $body );
    fwrite( $connection, "HTTP/1.1 $status X\r\nContent-Type: application/json\r\n" . ( $status === 307 || $status === 302 ? "Location: /graphql\r\n" : '' ) . 'Content-Length: ' . strlen( $body ) . "\r\n\r\n" . $body );
  }
}
