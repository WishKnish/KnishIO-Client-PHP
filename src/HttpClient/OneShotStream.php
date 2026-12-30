<?php

namespace WishKnish\KnishIO\Client\HttpClient;

use GuzzleHttp\Psr7\StreamDecoratorTrait;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * A request body that can be sent once: it cannot be rewound, so no transport layer can replay it,
 * and it records on its Dispatch when the transport takes data from it.
 *
 * @package WishKnish\KnishIO\Client\HttpClient
 */
final class OneShotStream implements StreamInterface {
  use StreamDecoratorTrait;

  /**
   * @param StreamInterface $stream
   * @param Dispatch $dispatch
   */
  public function __construct ( private StreamInterface $stream, private readonly Dispatch $dispatch ) {
    $stream->rewind();
  }

  /**
   * @return bool
   */
  public function isSeekable (): bool {
    return false;
  }

  /**
   * @param int $offset
   * @param int $whence
   */
  public function seek ( $offset, $whence = SEEK_SET ): void {
    throw new RuntimeException( 'The body of a one-shot request cannot be sent again.' );
  }

  /**
   * @param int $length
   *
   * @return string
   */
  public function read ( $length ): string {
    $this->dispatch->bodyRead = true;
    return $this->stream->read( $length );
  }

}
