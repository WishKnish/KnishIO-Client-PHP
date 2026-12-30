<?php
/*
        Powered by Knish.IO: Connecting a Decentralized World

Please visit https://github.com/WishKnish/KnishIO-Client-PHP for information.

License: https://github.com/WishKnish/KnishIO-Client-PHP/blob/master/LICENSE
 */

namespace WishKnish\KnishIO\Client\Tests;

use Fiber;
use GuzzleHttp\Psr7\Uri;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use WishKnish\KnishIO\Client\HttpClient\HttpClient;

/**
 * The real HTTP client of a validator that goes down between the head read and the molecule: while
 * $isDown, molecules are sent to a port where nothing listens, and the operating system refuses them.
 */
final class UnreachableHttpClient extends HttpClient {

  public bool $isDown = false;

  /** Hands over to the other fibers once the head is read */
  public bool $suspendsAfterHeadRead = false;

  public function send ( RequestInterface $request, array $options = [] ): ResponseInterface {
    $body = (string) $request->getBody();
    $request->getBody()->rewind();
    if ( $this->isDown && str_contains( $body, 'ProposeMolecule(' ) ) {
      $listener = stream_socket_server( 'tcp://127.0.0.1:0' );
      $request = $request->withUri( new Uri( 'http://' . stream_socket_get_name( $listener, false ) . '/graphql' ) );
      fclose( $listener );
    }
    $response = parent::send( $request, $options );
    if ( $this->suspendsAfterHeadRead && str_contains( $body, 'ContinuId(' ) ) {
      Fiber::suspend();
    }
    return $response;
  }
}
