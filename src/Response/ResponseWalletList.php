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
use WishKnish\KnishIO\Client\Exception\InvalidResponseException;
use WishKnish\KnishIO\Client\Exception\TransferAmountException;
use WishKnish\KnishIO\Client\Libraries\Amount;
use WishKnish\KnishIO\Client\TokenUnit;
use WishKnish\KnishIO\Client\Wallet;

/**
 * Class ResponseWalletList
 * @package WishKnish\KnishIO\Client\Response
 */
class ResponseWalletList extends Response {

  /**
   * @var string
   */
  protected string $dataKey = 'data.Wallet';

  /**
   * @param array $data
   * @param string|null $secret
   *
   * @return Wallet
   * @throws SodiumException
   * @throws JsonException
   * @throws InvalidResponseException when the balance is not a whole number in the signed 64-bit range
   */
  public static function toClientWallet ( array $data, ?string $secret = null ): Wallet {

    // Shadow wallet
    if ( $data[ 'position' ] === null ) {
      $wallet = Wallet::create( $data[ 'bundleHash' ], $data[ 'tokenSlug' ], $data[ 'batchId' ], $data[ 'characters' ] );
    }

    // Regular wallet
    else {
      // With a secret, the wallet is keyed at the OTS version its ledger address was derived at;
      // it stays keyless when neither version derives that address from the secret
      $otsVersion = $secret
        ? Wallet::detectOtsVersion( $secret, $data[ 'tokenSlug' ], $data[ 'position' ], $data[ 'address' ] ?? null )
        : null;
      $wallet = new Wallet( $otsVersion ? $secret : null, $data[ 'tokenSlug' ], $data[ 'position' ], $data[ 'batchId' ], $data[ 'characters' ], otsVersion: $otsVersion ?? 1 );
      $wallet->address = $data[ 'address' ];
      $wallet->bundle = $data[ 'bundleHash' ];
    }

    // Bind token data
    if ( $token = array_get( $data, 'token' ) ) {
      $wallet->tokenName = array_get( $token, 'name' );
      $wallet->tokenAmount = (int) array_get( $token, 'amount' );
      $wallet->tokenSupply = array_get( $token, 'supply' );
      $wallet->tokenFungibility = array_get( $token, 'fungibility' );
    }

    // Get token units from the response
    $tokenUnits = array_get( $data, 'tokenUnits', [] );
    foreach ( $tokenUnits as $tokenUnit ) {
      $wallet->tokenUnits[] = TokenUnit::createFromGraphQL( $tokenUnit );
    }

    // Set trade rates
    $tradeRates = array_get( $data, 'tradeRates', [] );
    foreach ( $tradeRates as $tradeRate ) {
      $wallet->tradeRates[ $tradeRate[ 'tokenSlug' ] ] = $tradeRate[ 'amount' ];
    }

    $wallet->type = $data[ 'type' ];
    try {
      $wallet->balance = Amount::exact( $data[ 'amount' ] );
    }
    catch ( TransferAmountException $e ) {
      throw new InvalidResponseException( 'The wallet balance in the response cannot be used: ' . $e->getMessage(), 2, $e );
    }
    $wallet->pubkey = $data[ 'pubkey' ];
    $wallet->createdAt = $data[ 'createdAt' ];

    return $wallet;
  }

  /**
   * @param string|null $secret
   *
   * @return array|null
   * @throws SodiumException
   */
  public function getWallets ( ?string $secret = null ): ?array {
    // Get data
    $list = $this->data();
    if ( !$list ) {
      return [];
    }

    // Get a list of client wallets
    $wallets = [];
    foreach ( $list as $item ) {
      $wallets[] = static::toClientWallet( $item, $secret );
    }

    // Return a wallets list
    return $wallets;
  }

  /**
   * @return array|null
   * @throws SodiumException
   */
  public function payload (): ?array {
    return $this->getWallets();
  }

}
