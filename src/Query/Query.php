<?php
/*
                               (
                              (/(
                              (//(
                              (///(
                             (/////(
                             (//////(                          )
                            (////////(                        (/)
                            (////////(                       (///)
                           (//////////(                      (////)
                           (//////////(                     (//////)
                          (////////////(                    (///////)
                         (/////////////(                   (/////////)
                        (//////////////(                  (///////////)
                        (///////////////(                (/////////////)
                       (////////////////(               (//////////////)
                      (((((((((((((((((((              (((((((((((((((
                     (((((((((((((((((((              ((((((((((((((
                     (((((((((((((((((((            ((((((((((((((
                    ((((((((((((((((((((           (((((((((((((
                    ((((((((((((((((((((          ((((((((((((
                    (((((((((((((((((((         ((((((((((((
                    (((((((((((((((((((        ((((((((((
                    ((((((((((((((((((/      (((((((((
                    ((((((((((((((((((     ((((((((
                    (((((((((((((((((    (((((((
                   ((((((((((((((((((  (((((
                   #################  ##
                   ################  #
                  ################# ##
                 %################  ###
                 ###############(   ####
                ###############      ####
               ###############       ######
              %#############(        (#######
             %#############           #########
            ############(              ##########
           ###########                  #############
          #########                      ##############
        %######

        Powered by Knish.IO: Connecting a Decentralized World

Please visit https://github.com/WishKnish/KnishIO-Client-PHP for information.

License: https://github.com/WishKnish/KnishIO-Client-PHP/blob/master/LICENSE
 */

namespace WishKnish\KnishIO\Client\Query;

use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\RequestOptions;
use JsonException;
use Psr\Http\Message\ResponseInterface;
use WishKnish\KnishIO\Client\Exception\BaseException;
use WishKnish\KnishIO\Client\Exception\InvalidResponseException;
use WishKnish\KnishIO\Client\Exception\UnauthenticatedException;
use WishKnish\KnishIO\Client\HttpClient\Dispatch;
use WishKnish\KnishIO\Client\HttpClient\HttpClientInterface;
use WishKnish\KnishIO\Client\Response\Response;

/**
 * Class Query
 * @package WishKnish\KnishIO\Client\Query
 */
abstract class Query {
  /**
   * @var HttpClientInterface
   */
  protected HttpClientInterface $client;

  /**
   * @var string
   */
  protected string $query;

  /**
   * @var Request
   */
  protected Request $request;

  /**
   * @var Response|null
   */
  protected ?Response $response = null;

  /**
   * @var string
   */
  protected static string $defaultQuery;

  /**
   * @var array
   */
  protected array $variables;

  /**
   * @var array
   */
  protected array $fields;

  /**
   * @var bool
   */
  protected bool $isMutation = false;

  /**
   * @var string|null URI of a request sent in the clear and without the session's token
   */
  private ?string $sessionlessUri = null;

  /**
   * Query constructor.
   *
   * @param HttpClientInterface $client
   * @param string|null $query
   */
  public function __construct ( HttpClientInterface $client, ?string $query = null ) {
    $this->client = $client;
    $this->query = $query ?? static::$defaultQuery;
  }

  /**
   * @return Request
   */
  public function request (): Request {
    return $this->request;
  }

  /**
   * @return Response|null
   */
  public function response (): ?Response {
    return $this->response;
  }

  /**
   * @param array|null $variables
   * @param array|null $fields
   * @param array $headers
   *
   * @return Request
   * @throws JsonException
   */
  public function createRequest ( ?array $variables = null, ?array $fields = null, array $headers = [] ): Request {

    // Default value of variables
    $this->variables = $this->compiledVariables( $variables ?? [] );

    // Create a request
    return new Request( 'POST', $this->uri(), array_merge( $headers, [
      'Content-Type' => 'application/json',
      'x-auth-token' => $this->sessionlessUri === null ? $this->client->getAuthToken() : null,
    ] ), json_encode( [
      'query' => $this->compiledQuery( $fields ),
      'variables' => empty($this->variables) ? (object)[] : $this->variables,
    ] + $this->extensions(), JSON_THROW_ON_ERROR ) );
  }

  /**
   * Request body members next to `query` and `variables`
   *
   * @return array
   */
  protected function extensions (): array {
    return [];
  }

  /**
   * Sends this request to $uri in the clear and without the session's token
   *
   * @param string $uri
   *
   * @return static
   */
  public function withoutSession ( string $uri ): static {
    $this->sessionlessUri = $uri;
    return $this;
  }

  /**
   * Guzzle options of this request. No request follows a redirect: tokens, recovery secrets and
   * signing positions stay with the host they are meant for. A mutation also reaches the wire at most
   * once: it uses a new connection, because libcurl resends a request whose reused connection dies
   * before the reply. That connection is closed afterwards, not left in the pool: after a restart of
   * the validator, Guzzle gives up on a query that meets a few dead ones.
   *
   * @param Dispatch $dispatch
   *
   * @return array
   */
  protected function requestOptions ( Dispatch $dispatch ): array {
    $options = [ RequestOptions::ALLOW_REDIRECTS => false ];
    if ( $this->sessionlessUri !== null ) {
      $options[ 'encrypt' ] = false;
    }
    if ( $this->isMutation ) {
      $options[ Dispatch::OPTION ] = $dispatch;
      if ( defined( 'CURLOPT_FRESH_CONNECT' ) ) {
        $options[ 'curl' ] = [ CURLOPT_FRESH_CONNECT => true, CURLOPT_FORBID_REUSE => true ];
      }
    }
    return $options;
  }

  /**
   * @param array|null $variables
   * @param array|null $fields
   *
   * @return Response
   * @throws GuzzleException
   * @throws JsonException
   */
  public function execute ( ?array $variables = null, ?array $fields = null ): Response {

    // Set a request
    $this->response = null;
    $this->request = $this->createRequest( $variables, $fields );

    // Make a request
    $response = $this->client->send( $this->request, $this->requestOptions( new Dispatch() ) );

    // Create & save a response
    $this->response = $this->createResponseRaw( $response );

    // Return a response
    return $this->response;

  }

  /**
   * @param array|null $fields
   *
   * @return array|string
   */
  public function compiledQuery ( ?array $fields = null ): array|string {
    // Overwrite default fields value
    if ( $fields ) {
      $this->fields = $fields;
    }

    // Compiled query
    return str_replace( [ '@fields' ], [ $this->compiledFields( $this->fields ) ], $this->query );
  }

  /**
   * @param array $fields
   *
   * @return string
   */
  public function compiledFields ( array $fields ): string {
    foreach ( $fields as $key => $field ) {
      if ( is_array( $field ) ) {
        $fields[ $key ] = $key . ' ' . $this->compiledFields( $field );
      } elseif ( $field === null ) {
        // When field value is null, just use the field name
        $fields[ $key ] = $key;
      }
    }
    return '{' . implode( ', ', $fields ) . '}';
  }

  /**
   * @param array $variables
   *
   * @return array
   */
  public function compiledVariables ( array $variables ): array {
    return $variables;
  }

  /**
   * @param string $response
   *
   * @return Response
   * @throws JsonException
   */
  public function createResponse ( string $response ): Response {
    return new Response( $this, $response );
  }

  /**
   * @param ResponseInterface $response
   *
   * @return Response
   * @throws JsonException|InvalidResponseException|UnauthenticatedException
   */
  public function createResponseRaw ( ResponseInterface $response ): Response {
    $body = $response->getBody()
      ->getContents();
    $status = $response->getStatusCode();

    // Whatever the body of a failed request looks like, it is not an answer
    if ( $status < 200 || $status > 299 ) {
      throw static::httpError( $status, $body );
    }

    return $this->createResponse( $body );
  }

  /**
   * The exception for a reply with a failure status, with the errors the server states. Its code is
   * the HTTP status.
   *
   * @param int $status
   * @param string $body
   *
   * @return BaseException
   */
  protected static function httpError ( int $status, string $body ): BaseException {
    $reply = json_decode( $body, true );
    $message = array_get( is_array( $reply ) ? $reply : null, 'message' );
    if ( array_has( is_array( $reply ) ? $reply : null, 'exception' ) && is_string( $message ) && stripos( $message, 'Unauthenticated' ) !== false ) {
      return new UnauthenticatedException( $message, $status );
    }
    $detail = $reply[ 'errors' ] ?? $message;
    return new InvalidResponseException( 'The server answered with HTTP status ' . $status . ( $detail === null ? '.' : ': ' . json_encode( $detail ) ), $status );
  }

  /**
   * @return string|null
   */
  public function uri (): ?string {
    return $this->sessionlessUri ?? $this->client()
      ->getUri();
  }

  /**
   * @return array
   */
  public function variables (): array {
    return $this->variables;
  }

  /**
   * @return HttpClientInterface
   */
  public function client (): HttpClientInterface {
    return $this->client;
  }

  /**
   * @return array
   */
  public function fields (): array {
    return $this->fields;
  }

  /**
   * @return bool
   */
  public function isMutation (): bool {
    return $this->isMutation;
  }

}
