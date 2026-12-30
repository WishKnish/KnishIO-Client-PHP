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

namespace WishKnish\KnishIO\Client\HttpClient;

use ArrayObject;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Promise;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use WishKnish\KnishIO\Client\Libraries\Cipher;
use WishKnish\KnishIO\Client\Query\Query;
use WishKnish\KnishIO\Client\Wallet;

/**
 * Class HttpClient
 * @package WishKnish\KnishIO\HttpClient
 */
class HttpClient extends Client implements HttpClientInterface {

  /**
   * @var string|null
   */
  private ?string $authToken;

  /**
   * @var string
   */
  protected string $uri;

  /**
   * @var Cipher
   */
  private Cipher $cipher;

  /**
   * @var array
   */
  private array $config;

  /**
   * @var Query|null
   */
  private ?Query $lastProposal = null;

  /**
   * HttpClient constructor.
   *
   * @param string $uri
   * @param array $config
   * @param bool $encrypt
   */
  public function __construct ( string $uri, array $config = [], bool $encrypt = false ) {
    $this->setUri( $uri );
    $this->cipher = new Cipher();
    $this->authToken = null;
    $this->config = [
      'base_uri' => $uri,
      'handler' => $this->cipher->stack(),
      'encrypt' => $encrypt,
      RequestOptions::TIMEOUT => 60,         // 60 seconds for complete request (debug)
      RequestOptions::CONNECT_TIMEOUT => 30, // 30 seconds to establish connection (debug)
      RequestOptions::VERIFY => true,
      RequestOptions::HTTP_ERRORS => false,
      RequestOptions::HEADERS => [
        'User-Agent' => 'KnishIO/0.1',
        'Accept' => 'application/json',
      ],
    ];

    // Merge config. The merged array is the one stored: send() and __call() re-apply it to every
    // request, so a caller's option (e.g. verify => false) must be part of it.
    $this->config = array_replace_recursive( $this->config, $config );

    // Guzzle constructor
    parent::__construct( $this->config );
  }

  /**
   * @param bool $encrypt
   *
   * @return void
   */
  public function setEncryption ( bool $encrypt ): void {
    $this->config[ 'encrypt' ] = $encrypt;
  }

  /**
   * @return bool
   */
  public function hasEncryption (): bool {
    return $this->config[ 'encrypt' ];
  }

  /**
   * Whether requests verify the server's TLS certificate (Guzzle's `verify` option is not false).
   *
   * @return bool
   */
  public function verifiesTls (): bool {
    return $this->config[ RequestOptions::VERIFY ] !== false;
  }

  /**
   * @param Wallet $wallet
   */
  public function setWallet ( Wallet $wallet ): void {
    $this->cipher->setWallet( $wallet );
  }

  /**
   * @return Wallet
   */
  public function wallet (): Wallet {
    return $this->cipher->wallet();
  }

  /**
   * @param string $pubkey
   */
  public function setPubkey ( string $pubkey ): void {
    $this->cipher->setPubkey( $pubkey );
  }

  /**
   * @return string
   */
  public function getPubkey (): string {
    return $this->cipher->getPubkey();
  }

  /**
   * @return string
   */
  public function getUri (): string {
    return $this->uri;
  }

  /**
   * @param string $uri
   */
  public function setUri ( string $uri ): void {
    $this->uri = $uri;
  }

  /**
   * @param string $authToken
   */
  public function setAuthToken ( string $authToken ): void {
    $this->authToken = $authToken;
  }

  /**
   * @return string|null
   */
  public function getAuthToken (): ?string {
    return $this->authToken;
  }

  /**
   * Sets the authorization data
   *
   * @param string $token
   * @param string $pubkey
   * @param Wallet $wallet
   */
  public function setAuthData ( string $token, string $pubkey, Wallet $wallet ): void {
    $this->setAuthToken( $token );
    $this->setPubkey( $pubkey );
    $this->setWallet( $wallet );
  }

  /**
   * Forgets the session: its token, wallet and validator key
   */
  public function clearAuthData (): void {
    $this->authToken = null;
    $this->cipher->setKeys( null, null );
  }

  /**
   * @return array{0: string, 1: string|null, 2: Wallet|null, 3: string|null} URI, token, wallet and
   *   validator key, for restoreSession()
   */
  public function session (): array {
    return [ $this->uri, $this->authToken, ...$this->cipher->keys() ];
  }

  /**
   * @param array $session from session()
   */
  public function restoreSession ( array $session ): void {
    [ $this->uri, $this->authToken, $wallet, $pubkey ] = $session;
    $this->cipher->setKeys( $wallet, $pubkey );
  }

  /**
   * The mutation that last sent a molecule through this client, whoever built it
   *
   * @return Query|null
   */
  public function lastProposal (): ?Query {
    return $this->lastProposal;
  }

  /**
   * @param Query $proposal
   */
  public function setLastProposal ( Query $proposal ): void {
    $this->lastProposal = $proposal;
  }

  /**
   * Whether requests go out encrypted, with a session that has the keys for it
   *
   * @return bool
   */
  public function canEncrypt (): bool {
    return $this->hasEncryption() && $this->cipher->hasKeys();
  }

  /**
   * @param RequestInterface $request
   * @param array $options
   *
   * @return ResponseInterface
   * @throws GuzzleException
   */
  public function send ( RequestInterface $request, array $options = [] ): ResponseInterface {
    $config = array_replace_recursive( $this->config, $options );

    return parent::send( $request, $config );
  }

  /**
   * @param string $method
   * @param array $args
   *
   * @return Promise\PromiseInterface
   */
  public function __call ( $method, $args ) {

    $opts = ( new ArrayObject( $args ) )->getArrayCopy();
    $opts[ 1 ] = array_replace_recursive( $this->config, $opts[ 1 ] ?? [] );

    return parent::__call( $method, $opts );
  }

}
