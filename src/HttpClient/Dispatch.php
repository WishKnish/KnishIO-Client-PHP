<?php

namespace WishKnish\KnishIO\Client\HttpClient;

/**
 * What the transport observed about one request that must reach the wire at most once. Passed to the
 * HTTP client as the `knishio_dispatch` request option and filled in by the Cipher middleware.
 *
 * @package WishKnish\KnishIO\Client\HttpClient
 */
final class Dispatch {

  /** Request option name */
  public const OPTION = 'knishio_dispatch';

  /** The request went through the middleware, so $bodyRead can be trusted */
  public bool $observed = false;

  /** The transport took (part of) the request body, so the server may have it */
  public bool $bodyRead = false;

  /** HTTP status of the reply, once there is one */
  public ?int $status = null;

  /**
   * Whether the server can have received the request. Without its body a request cannot be executed,
   * so a failure to resolve, connect or negotiate TLS is a definite no; when in doubt, yes.
   *
   * @return bool
   */
  public function mayHaveArrived (): bool {
    return !$this->observed || $this->bodyRead;
  }

}
