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

namespace WishKnish\KnishIO\Client\Response;

use JsonException;
use SodiumException;
use TypeError;
use WishKnish\KnishIO\Client\Exception\InvalidResponseException;
use WishKnish\KnishIO\Client\Wallet;

/**
 * Class ResponseContinuId
 * @package WishKnish\KnishIO\Client\Response
 */
class ResponseContinuId extends Response {

  /**
   * @var string
   */
  protected string $dataKey = 'data.ContinuId';

  /**
   * The wallet at the identity's ContinuID head, or null when the validator states that there is
   * none. Molecules are signed on the strength of this answer, so anything else is an exception.
   *
   * @return Wallet|null
   * @throws InvalidResponseException
   * @throws SodiumException|JsonException
   */
  public function payload (): ?Wallet {
    $data = $this->data();

    if ( !empty( $this->response[ 'errors' ] ) ) {
      throw new InvalidResponseException( json_encode( $this->response[ 'errors' ] ) );
    }
    if ( $data === null ) {
      return null;
    }

    $asked = $this->query?->variables() ?? [];
    $isHex = static fn( mixed $value ): bool => is_string( $value ) && preg_match( '/^[0-9a-fA-F]{64}$/D', $value ) === 1;
    if ( !is_array( $data )
      || !$isHex( $data[ 'position' ] ?? null )
      || !$isHex( $data[ 'address' ] ?? null )
      || !is_string( $data[ 'bundleHash' ] ?? null )
      || $data[ 'bundleHash' ] !== ( $asked[ 'bundle' ] ?? $data[ 'bundleHash' ] )
      || ( $data[ 'tokenSlug' ] ?? null ) !== ( $asked[ 'token' ] ?? 'USER' ) ) {
      throw new InvalidResponseException( 'The ContinuID wallet in the response is malformed or not the requested one.' );
    }

    try {
      return ResponseWalletList::toClientWallet( $data + [ 'type' => 'regular', 'batchId' => null, 'characters' => null, 'pubkey' => null, 'amount' => '0', 'createdAt' => null ] );
    }
    catch ( TypeError $e ) {
      throw new InvalidResponseException( 'The ContinuID wallet in the response is malformed.', 2, $e );
    }
  }
}
