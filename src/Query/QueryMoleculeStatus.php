<?php

namespace WishKnish\KnishIO\Client\Query;

use JsonException;
use WishKnish\KnishIO\Client\Response\Response;

/**
 * Status of one molecule, for a signed-in session; null when it is absent or not visible to it
 *
 * @package WishKnish\KnishIO\Client\Query
 */
class QueryMoleculeStatus extends Query {
  // Query
  protected static string $defaultQuery = 'query( $hash: String! ) { moleculeStatus( hash: $hash ) @fields }';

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
    return new Response( $this, $response, 'data.moleculeStatus' );
  }
}
