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

namespace WishKnish\KnishIO\Client\Mutation;

use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Exception\GuzzleException;
use JetBrains\PhpStorm\Pure;
use JsonException;
use Throwable;
use WishKnish\KnishIO\Client\Exception\InvalidRequestException;
use WishKnish\KnishIO\Client\Exception\InvalidResponseException;
use WishKnish\KnishIO\Client\Exception\MoleculeHashMissingException;
use WishKnish\KnishIO\Client\Exception\UnknownOutcomeException;
use WishKnish\KnishIO\Client\HttpClient\Dispatch;
use WishKnish\KnishIO\Client\HttpClient\HttpClient;
use WishKnish\KnishIO\Client\HttpClient\HttpClientInterface;
use WishKnish\KnishIO\Client\MoleculeStructure;
use WishKnish\KnishIO\Client\Query\Query;
use WishKnish\KnishIO\Client\Recovery\ProposalOutcome;
use WishKnish\KnishIO\Client\Recovery\RecoveryHandle;
use WishKnish\KnishIO\Client\Recovery\SignedProposals;
use WishKnish\KnishIO\Client\Response\Response;
use WishKnish\KnishIO\Client\Response\ResponseMolecule;

/**
 * Class MutationProposeMoleculeStructure
 * @package WishKnish\KnishIO\Client\Mutation
 */
class MutationProposeMoleculeStructure extends Query {

  /** HTTP statuses with which a validator refuses a request before executing it */
  private const REFUSED_STATUSES = [ 400, 401, 403, 404, 413, 429 ];

  /** Start of the rejection reason that only says a copy of the molecule is already stored */
  private const DUPLICATE_REASON = 'Molecule with this hash already exists';

  // Query
  protected static string $defaultQuery = 'mutation( $molecule: MoleculeInput! ) { ProposeMolecule( molecule: $molecule )
		@fields
	}';

  // Fields
  protected array $fields = [
    'molecularHash',
    'height',
    'depth',
    'status',
    'reason',
    'payload',
    'createdAt'
  ];

  // Molecule
  protected MoleculeStructure $moleculeStructure;

  /**
   * @var bool
   */
  protected bool $isMutation = true;

  /**
   * @var RecoveryHandle|null
   */
  private ?RecoveryHandle $recoveryHandle = null;

  /**
   * @var bool Whether the molecule of the recovery handle is sent, byte for byte as before
   */
  private bool $isResubmission = false;

  /**
   * MutationProposeMoleculeStructure constructor.
   *
   * @param HttpClientInterface $client
   * @param MoleculeStructure $moleculeStructure
   * @param string|null $query
   *
   * @noinspection PhpPureAttributeCanBeAddedInspection
   */
  public function __construct ( HttpClientInterface $client, MoleculeStructure $moleculeStructure, ?string $query = null ) {
    parent::__construct( $client, $query );

    // Create a molecule
    $this->moleculeStructure = $moleculeStructure;
  }

  /**
   * The mutation that sends the molecule of $handle again, identical and with the same receipt. An
   * authorization needs no session; for any other molecule $client must have one with the validator
   * the molecule was first sent to.
   *
   * @param HttpClientInterface $client
   * @param RecoveryHandle $handle
   *
   * @return self
   * @throws JsonException
   */
  public static function fromHandle ( HttpClientInterface $client, RecoveryHandle $handle ): self {
    $mutation = new self( $client, MoleculeStructure::toObject( $handle->molecule() ) );
    $mutation->recoveryHandle = $handle;
    $mutation->isResubmission = true;

    if ( $handle->isSignIn() ) {
      $mutation->withoutSession( $handle->uri() );
    }
    elseif ( $handle->uri() !== $client->getUri() ) {
      throw new InvalidRequestException( 'The molecule was first sent to another validator than the one of this client.' );
    }

    return $mutation;
  }

  /**
   * The handle to find out what happened to this molecule, should its reply be lost. It can be
   * stored before execute() sends the molecule.
   *
   * @return RecoveryHandle
   * @throws JsonException
   */
  public function recoveryHandle (): RecoveryHandle {
    $molecularHash = $this->isResubmission ? $this->recoveryHandle->molecularHash() : $this->moleculeStructure->molecularHash;
    if ( $molecularHash === null ) {
      throw new MoleculeHashMissingException();
    }
    if ( !$this->isResubmission ) {
      $known = SignedProposals::findFor( $molecularHash, (string) $this->uri() );
      if ( $known !== null ) {
        $this->recoveryHandle = $known;
      }
      elseif ( $this->recoveryHandle?->molecularHash() !== $molecularHash ) {
        $this->recoveryHandle = RecoveryHandle::forMolecule( (string) $this->uri(), $this->moleculeStructure );
      }
    }
    return $this->recoveryHandle;
  }

  /**
   * @return array
   * @throws JsonException
   */
  protected function extensions (): array {
    return [ 'extensions' => [ 'knishioRecovery' => $this->recoveryHandle()->digest() ] ];
  }

  /**
   * Sends the signed molecule once. A returned response is the ledger's verdict, accepted or
   * rejected. Whatever happens, its signing position is spent: only the identical molecule can be sent
   * from there again. RecoveryHandle::of() gives the molecule to resubmit for every exception.
   *
   * @param array|null $variables
   * @param array|null $fields
   *
   * @return Response
   * @throws UnknownOutcomeException when the molecule may have been stored but the reply does not say
   * @throws InvalidResponseException when the validator refused the request without executing it
   * @throws GuzzleException when the request could not be sent
   * @throws JsonException
   */
  public function execute ( ?array $variables = null, ?array $fields = null ): Response {
    $this->response = null;
    $handle = $this->recoveryHandle();

    // An earlier attempt with this very molecule keeps its receipt
    SignedProposals::claim( $handle->bundle(), $handle->signingPosition(), $handle->molecularHash() );
    $handle = SignedProposals::find( $handle->molecularHash() ) ?? $handle;
    $this->recoveryHandle = $handle;
    SignedProposals::record( $handle, SignedProposals::SIGNED );

    try {
      $this->request = $this->createRequest( $variables, $fields );
      if ( $this->client instanceof HttpClient ) {
        $this->client->setLastProposal( $this );
      }
      [ $status, $body ] = $this->dispatch();
      if ( in_array( $status, self::REFUSED_STATUSES, true ) ) {
        SignedProposals::record( $handle, SignedProposals::REFUSED );
        if ( $status === 401 && !$handle->isSignIn() && $this->client instanceof HttpClient ) {
          // The validator does not know this session any more: resubmit() signs in for itself
          $this->client->clearAuthData();
        }
        throw static::httpError( $status, $body );
      }
      $doubt = self::doubt( $handle->molecularHash(), $status, $body );
      if ( $doubt !== null ) {
        throw UnknownOutcomeException::forHandle( $handle, $doubt );
      }
    }
    catch ( UnknownOutcomeException $e ) {
      SignedProposals::record( $handle, ProposalOutcome::UNKNOWN );
      throw $e;
    }
    catch ( Throwable $e ) {
      throw $handle->attachTo( $e );
    }

    SignedProposals::record( $handle, json_decode( $body, true )[ 'data' ][ 'ProposeMolecule' ][ 'status' ] );
    $this->response = $this->createResponse( $body );
    if ( $this->response instanceof ResponseMolecule && !$this->response->success() ) {
      $this->response->setRecoveryHandle( $handle );
    }
    return $this->response;
  }

  /**
   * @return array{0: int, 1: string} HTTP status and body of the reply
   * @throws UnknownOutcomeException
   * @throws GuzzleException
   */
  private function dispatch (): array {
    $dispatch = new Dispatch();
    try {
      try {
        $reply = $this->client->send( $this->request, $this->requestOptions( $dispatch ) );
      }
      catch ( BadResponseException $e ) {
        // Guzzle's http_errors option turns a reply into an exception
        $reply = $e->getResponse();
      }
      return [ $reply->getStatusCode(), $reply->getBody()->getContents() ];
    }
    catch ( Throwable $e ) {
      // The refusal of an encrypted request need not be encrypted itself
      if ( in_array( $dispatch->status, self::REFUSED_STATUSES, true ) ) {
        return [ $dispatch->status, '' ];
      }
      if ( !$dispatch->mayHaveArrived() ) {
        throw $e;
      }
      throw UnknownOutcomeException::forHandle( $this->recoveryHandle, 'the reply was lost or unreadable (' . $e::class . ')', $e );
    }
  }

  /**
   * Why a reply does not state the ledger's verdict on the molecule, or null when it does
   *
   * @param string $molecularHash
   * @param int $status
   * @param string $body
   *
   * @return string|null
   */
  private static function doubt ( string $molecularHash, int $status, string $body ): ?string {
    if ( $status < 200 || $status > 299 ) {
      return 'the server answered with HTTP status ' . $status;
    }
    $reply = json_decode( $body, true );
    $result = is_array( $reply ) ? array_get( $reply, 'data.ProposeMolecule' ) : null;
    if ( !is_array( $result ) ) {
      return 'the reply has no result';
    }
    if ( ( $result[ 'molecularHash' ] ?? null ) !== $molecularHash ) {
      return 'the reply does not name this molecule';
    }
    if ( !in_array( $result[ 'status' ] ?? null, [ 'accepted', 'rejected' ], true ) ) {
      return 'the reply has no final status';
    }
    if ( $result[ 'status' ] === 'rejected' && is_string( $result[ 'reason' ] ?? null ) && str_starts_with( $result[ 'reason' ], self::DUPLICATE_REASON ) ) {
      return 'the validator already has a copy, whose status is not in the reply';
    }
    return null;
  }

  /**
   * @param array $variables
   *
   * @return array
   */
  #[Pure]
  public function compiledVariables ( array $variables ): array {
    // Default variables
    $variables = parent::compiledVariables( $variables );

    // Merge variables with a molecule key
    return array_merge( $variables, [ 'molecule' => $this->isResubmission ? $this->recoveryHandle->molecule() : $this->moleculeStructure ] );
  }

  /**
   * @return MoleculeStructure
   */
  public function moleculeStructure (): MoleculeStructure {
    return $this->moleculeStructure;
  }

  /**
   * @param string $response
   *
   * @return ResponseMolecule
   * @throws JsonException
   */
  public function createResponse ( string $response ): ResponseMolecule {
    return new ResponseMolecule( $this, $response );
  }

}
