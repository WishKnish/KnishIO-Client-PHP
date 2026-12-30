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
use WishKnish\KnishIO\Client\Exception\InvalidResponseException;
use WishKnish\KnishIO\Client\MoleculeStructure;
use WishKnish\KnishIO\Client\Recovery\RecoveryHandle;

/**
 * Class ResponseMolecule
 * @package WishKnish\KnishIO\Client\Response
 */
class ResponseMolecule extends Response {

  /**
   * @var string
   */
  protected string $dataKey = 'data.ProposeMolecule';

  /**
   * @var mixed
   */
  protected mixed $payload = null;

  /**
   * @var JsonException|null Why the payload could not be decoded
   */
  private ?JsonException $payloadError = null;

  /**
   * @var RecoveryHandle|null
   */
  private ?RecoveryHandle $recoveryHandle = null;

  /**
   * The molecule the ledger rejected, or null when it was accepted. When the reason was temporary
   * (the validator was catching up, had stopped writing, or the cell was inactive), send it again with
   * KnishIOClient::resubmit(): as long as the ledger reports the same head, nothing else can be signed
   * there.
   *
   * @return RecoveryHandle|null
   */
  public function recoveryHandle (): ?RecoveryHandle {
    return $this->recoveryHandle;
  }

  /**
   * @param RecoveryHandle $recoveryHandle
   */
  public function setRecoveryHandle ( RecoveryHandle $recoveryHandle ): void {
    $this->recoveryHandle = $recoveryHandle;
  }

  /**
   * Initialization. An unreadable payload is kept for payload() to report: the ledger's verdict
   * stands without it.
   */
  public function init (): void {

    // Get a json payload
    $payload_json = array_get( $this->data(), 'payload' );

    // A rejected molecule carries no payload
    if ( !is_string( $payload_json ) ) {
      return;
    }

    // Decode payload
    try {
      $this->payload = json_decode( $payload_json, true, 512, JSON_THROW_ON_ERROR );
    }
    catch ( JsonException $e ) {
      $this->payloadError = $e;
    }
  }

  /**
   * @return MoleculeStructure|null
   */
  public function molecule (): ?MoleculeStructure {
    if ( !$data = $this->data() ) {
      return null;
    }

    $molecule = new MoleculeStructure();
    $molecule->molecularHash = array_get( $data, 'molecularHash' );
    $molecule->status = array_get( $data, 'status' );
    $molecule->createdAt = array_get( $data, 'createdAt' );

    return $molecule;
  }

  /**
   * @return string
   * @throws InvalidResponseException
   */
  public function getMolecularHash (): string {
    $molecularHash = array_get( $this->data(), 'molecularHash' );

    if ( $molecularHash === null ) {
      throw new InvalidResponseException( 'ResponseMolecule::getMolecularHash() - the response has no molecularHash.' );
    }

    return $molecularHash;
  }

  /**
   * Success?
   *
   * @return bool
   */
  public function success (): bool {
    return ( $this->status() === 'accepted' );
  }

  /**
   * @return string
   */
  public function status (): string {
    return array_get( $this->data(), 'status' ) ?? 'rejected';
  }

  /**
   * @return string
   */
  public function reason (): string {
    return array_get( $this->data(), 'reason' ) ?? 'Invalid response from server';
  }

  /**
   * @return mixed
   * @throws InvalidResponseException when the validator sent a payload that is not valid JSON
   */
  public function payload (): mixed {
    if ( $this->payloadError !== null ) {
      throw new InvalidResponseException( 'The payload of the molecule is not valid JSON. Its ledger status is "' . $this->status() . '".', 2, $this->payloadError );
    }
    return $this->payload;
  }

}
