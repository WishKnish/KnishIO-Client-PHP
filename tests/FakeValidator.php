<?php
/*
        Powered by Knish.IO: Connecting a Decentralized World

Please visit https://github.com/WishKnish/KnishIO-Client-PHP for information.

License: https://github.com/WishKnish/KnishIO-Client-PHP/blob/master/LICENSE
 */

namespace WishKnish\KnishIO\Client\Tests;

/**
 * A validator stand-in on 127.0.0.1, in its own process, that records every request it receives. The
 * real HTTP stack talks to it, so a request resent by any layer shows up. See fake-validator-server.php.
 */
final class FakeValidator {

  public readonly string $uri;

  /** @var resource */
  private $process;

  private string $stateFile;

  private string $logFile;

  /**
   * @param array $state `head` (position, address, bundleHash), `balance` (a Balance row), `modes` (fault by operation or first isotope)
   */
  public function __construct ( private array $state = [] ) {
    $this->stateFile = tempnam( sys_get_temp_dir(), 'knishio-fake-state' );
    $this->logFile = tempnam( sys_get_temp_dir(), 'knishio-fake-log' );
    $this->set( $state );
    $this->process = proc_open( [ PHP_BINARY, __DIR__ . '/fake-validator-server.php', $this->stateFile, $this->logFile ], [ 1 => [ 'pipe', 'w' ] ], $pipes );
    $this->uri = 'http://' . trim( (string) fgets( $pipes[ 1 ] ) ) . '/graphql';
  }

  public function set ( array $state ): void {
    $this->state = $state + $this->state;
    file_put_contents( $this->stateFile, json_encode( $this->state, JSON_THROW_ON_ERROR ) );
  }

  /**
   * @param array<string, string> $modes
   */
  public function setModes ( array $modes ): void {
    $this->set( [ 'modes' => $modes ] );
  }

  /**
   * @return array<int, array<string, mixed>> the requests received, optionally of one operation only
   */
  public function requests ( ?string $operation = null ): array {
    $entries = array_map( static fn( string $line ) => json_decode( $line, true ), file( $this->logFile, FILE_IGNORE_NEW_LINES ) );
    return array_values( array_filter( $entries, static fn( array $entry ) => $operation === null || $entry[ 'op' ] === $operation ) );
  }

  public function stop (): void {
    proc_terminate( $this->process );
    proc_close( $this->process );
    @unlink( $this->stateFile );
    @unlink( $this->logFile );
  }

}
