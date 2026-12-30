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

use JsonException;
use WishKnish\KnishIO\Client\Exception\InvalidResponseException;
use WishKnish\KnishIO\Client\Response\ResponseContinuId;

/**
 * Class QueryContinuId
 * @package WishKnish\KnishIO\Client\Query
 */
class QueryContinuId extends Query {
  // Query
  /**
   * @var string
   */
  protected static string $defaultQuery = 'query ($bundle: String!, $token: String) { ContinuId(bundle: $bundle, token: $token)
    	@fields
    }';

  // Fields
  protected array $fields = [
    'type',
    'address',
    'bundleHash',
    'tokenSlug',
    'position',
    'batchId',
    'characters',
    'pubkey',
    'amount',
    'createdAt',
  ];

  /**
   * Create a response
   *
   * @param string $response
   *
   * @return ResponseContinuId
   * @throws InvalidResponseException
   */
  public function createResponse ( string $response ): ResponseContinuId {
    try {
      return new ResponseContinuId( $this, $response );
    }
    catch ( JsonException $e ) {
      throw new InvalidResponseException( 'The ContinuID response is not valid JSON.', 2, $e );
    }
  }
}
