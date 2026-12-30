<?php

namespace WishKnish\KnishIO\Client\Mutation;

use JsonException;
use WishKnish\KnishIO\Client\Response\Response;

/**
 * Asks the validator to finish an already admitted molecule and report its status, proven by the
 * secret of its recovery receipt instead of a session
 *
 * @package WishKnish\KnishIO\Client\Mutation
 */
class MutationRecoverMolecule extends Mutation {
  // Query
  protected static string $defaultQuery = 'mutation( $molecularHash: String!, $recoverySecret: String! ) { RecoverMolecule( molecularHash: $molecularHash, recoverySecret: $recoverySecret ) @fields }';

  // Fields
  protected array $fields = [
    'molecularHash',
    'status',
    'reason',
  ];

  /**
   * @param string $response
   *
   * @return Response
   * @throws JsonException
   */
  public function createResponse ( string $response ): Response {
    return new Response( $this, $response, 'data.RecoverMolecule' );
  }
}
