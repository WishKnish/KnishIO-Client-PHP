<?php

namespace WishKnish\KnishIO\Client\Recovery;

use JsonException;
use SensitiveParameter;
use Throwable;
use WeakMap;
use WishKnish\KnishIO\Client\Exception\BaseException;
use WishKnish\KnishIO\Client\Exception\InvalidRequestException;
use WishKnish\KnishIO\Client\Libraries\Crypto\Shake256;
use WishKnish\KnishIO\Client\MoleculeStructure;

/**
 * What a caller needs to find out later what happened to one signed molecule: its hash, the secret
 * of its recovery receipt, the validator and cell it was sent to, and the exact proposal input.
 *
 * Store it as {@see toJson()} somewhere protected: whoever holds the secret can ask the validator to
 * finish the molecule. var_dump() and print_r() hide the secret and the molecule.
 *
 * @package WishKnish\KnishIO\Client\Recovery
 */
final class RecoveryHandle {

  /**
   * @var WeakMap<Throwable, RecoveryHandle>|null handles of exceptions that are not the SDK's own
   */
  private static ?WeakMap $attached = null;

  /**
   * @param string $molecularHash
   * @param string $recoverySecret 32 random bytes as 64 lowercase hex characters
   * @param string $uri
   * @param string|null $cellSlug
   * @param array $molecule the signed `MoleculeInput` as sent
   */
  public function __construct (
    private readonly string $molecularHash,
    #[SensitiveParameter] private readonly string $recoverySecret,
    private readonly string $uri,
    private readonly ?string $cellSlug,
    #[SensitiveParameter] private readonly array $molecule
  ) {
    if ( $molecularHash === '' || ( $molecule[ 'molecularHash' ] ?? null ) !== $molecularHash ) {
      throw new InvalidRequestException( 'RecoveryHandle - the molecule does not carry the molecular hash of the handle.' );
    }
    if ( !preg_match( '/^[0-9a-f]{64}$/D', $recoverySecret ) ) {
      throw new InvalidRequestException( 'RecoveryHandle - the recovery secret must be 64 lowercase hex characters.' );
    }
  }

  /**
   * A handle with a new random recovery secret
   *
   * @param string $uri
   * @param array $molecule the signed `MoleculeInput` to be sent
   *
   * @return self
   */
  public static function issue ( string $uri, #[SensitiveParameter] array $molecule ): self {
    return new self( (string) ( $molecule[ 'molecularHash' ] ?? '' ), bin2hex( random_bytes( 32 ) ), $uri, $molecule[ 'cellSlug' ] ?? null, $molecule );
  }

  /**
   * A handle for a signed molecule
   *
   * @param string $uri
   * @param MoleculeStructure $molecule
   *
   * @return self
   * @throws JsonException
   */
  public static function forMolecule ( string $uri, MoleculeStructure $molecule ): self {
    return self::issue( $uri, json_decode( json_encode( $molecule, JSON_THROW_ON_ERROR ), true, 512, JSON_THROW_ON_ERROR ) );
  }

  /**
   * The signed molecule an exception is about, also for the exceptions of the HTTP library, such as a
   * refused connection
   *
   * @param Throwable $exception
   *
   * @return self|null
   */
  public static function of ( Throwable $exception ): ?self {
    return $exception instanceof BaseException ? $exception->recoveryHandle() : self::$attached[ $exception ] ?? null;
  }

  /**
   * @template T of Throwable
   *
   * @param T $exception
   *
   * @return T the same exception, about the molecule of this handle
   */
  public function attachTo ( Throwable $exception ): Throwable {
    if ( $exception instanceof BaseException ) {
      return $exception->withRecoveryHandle( $this );
    }
    self::$attached ??= new WeakMap();
    self::$attached[ $exception ] = $this;
    return $exception;
  }

  /**
   * @param string $uri
   *
   * @return self the same molecule and secret, for another validator
   */
  public function withUri ( string $uri ): self {
    return new self( $this->molecularHash, $this->recoverySecret, $uri, $this->cellSlug, $this->molecule );
  }

  /**
   * @param string $molecularHash
   * @param string $recoverySecret
   *
   * @return string the digest sent with the proposal, 64 lowercase hex characters
   */
  public static function digestOf ( string $molecularHash, #[SensitiveParameter] string $recoverySecret ): string {
    return bin2hex( Shake256::hash( 'knishio-recovery:v1:' . $molecularHash . ':' . $recoverySecret, 32 ) );
  }

  /**
   * @return string
   */
  public function digest (): string {
    return self::digestOf( $this->molecularHash, $this->recoverySecret );
  }

  /**
   * @return string
   */
  public function molecularHash (): string {
    return $this->molecularHash;
  }

  /**
   * @return string
   */
  public function recoverySecret (): string {
    return $this->recoverySecret;
  }

  /**
   * @return string
   */
  public function uri (): string {
    return $this->uri;
  }

  /**
   * @return string|null
   */
  public function cellSlug (): ?string {
    return $this->cellSlug;
  }

  /**
   * @return array the signed `MoleculeInput` as sent
   */
  public function molecule (): array {
    return $this->molecule;
  }

  /**
   * @return string|null the one-time position the molecule is signed with
   */
  public function signingPosition (): ?string {
    return $this->molecule[ 'atoms' ][ 0 ][ 'position' ] ?? null;
  }

  /**
   * @return string|null the identity the molecule is signed by
   */
  public function bundle (): ?string {
    return $this->molecule[ 'bundle' ] ?? null;
  }

  /**
   * @return bool whether the molecule is an authorization, which needs no session
   */
  public function isSignIn (): bool {
    return ( $this->molecule[ 'atoms' ][ 0 ][ 'isotope' ] ?? null ) === 'U';
  }

  /**
   * @return array{molecularHash: string, recoverySecret: string, uri: string, cellSlug: string|null, molecule: array}
   */
  public function toArray (): array {
    return [
      'molecularHash' => $this->molecularHash,
      'recoverySecret' => $this->recoverySecret,
      'uri' => $this->uri,
      'cellSlug' => $this->cellSlug,
      'molecule' => $this->molecule,
    ];
  }

  /**
   * @param array $data as from {@see toArray()}
   *
   * @return self
   */
  public static function fromArray ( #[SensitiveParameter] array $data ): self {
    foreach ( [ 'molecularHash', 'recoverySecret', 'uri' ] as $key ) {
      if ( !is_string( $data[ $key ] ?? null ) ) {
        throw new InvalidRequestException( 'RecoveryHandle - "' . $key . '" is missing.' );
      }
    }
    if ( !is_array( $data[ 'molecule' ] ?? null ) ) {
      throw new InvalidRequestException( 'RecoveryHandle - "molecule" is missing.' );
    }
    return new self( $data[ 'molecularHash' ], $data[ 'recoverySecret' ], $data[ 'uri' ], $data[ 'cellSlug' ] ?? null, $data[ 'molecule' ] );
  }

  /**
   * @return string
   * @throws JsonException
   */
  public function toJson (): string {
    return json_encode( $this->toArray(), JSON_THROW_ON_ERROR );
  }

  /**
   * @param string $json as from {@see toJson()}
   *
   * @return self
   * @throws JsonException
   */
  public static function fromJson ( #[SensitiveParameter] string $json ): self {
    $data = json_decode( $json, true, 512, JSON_THROW_ON_ERROR );
    return self::fromArray( is_array( $data ) ? $data : [] );
  }

  /**
   * @return array what var_dump() and print_r() show
   */
  public function __debugInfo (): array {
    return [
      'molecularHash' => $this->molecularHash,
      'recoverySecret' => '(hidden)',
      'uri' => $this->uri,
      'cellSlug' => $this->cellSlug,
      'molecule' => '(hidden)',
    ];
  }

}
