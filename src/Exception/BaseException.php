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

namespace WishKnish\KnishIO\Client\Exception;

use JetBrains\PhpStorm\Pure;
use LogicException;
use Throwable;
use WishKnish\KnishIO\Client\Recovery\RecoveryHandle;

/**
 * Class BaseException
 * @package WishKnish\KnishIO\Client\Exception
 *
 * @property string $message
 * @property integer $code
 * @property string $file
 * @property integer $line
 */
abstract class BaseException extends LogicException implements BaseExceptionInterface {
  protected $message = 'Unknown exception';
  protected $code = 0;

  /**
   * @var RecoveryHandle|null
   */
  private ?RecoveryHandle $recoveryHandle = null;

  /**
   * BaseException constructor.
   *
   * @param string $message
   * @param int $code
   * @param Throwable|null $previous
   *
   * @noinspection PhpPureAttributeCanBeAddedInspection
   */
  public function __construct ( string $message, int $code = 0, ?Throwable $previous = null ) {
    parent::__construct( $message, $code, $previous );
  }

  /**
   * The signed molecule this exception is about, when there is one: the way to send it again with
   * KnishIOClient::resubmit(). Nothing else can be signed at its position.
   *
   * @return RecoveryHandle|null
   */
  public function recoveryHandle (): ?RecoveryHandle {
    return $this->recoveryHandle;
  }

  /**
   * @param RecoveryHandle $recoveryHandle
   *
   * @return static
   */
  public function withRecoveryHandle ( RecoveryHandle $recoveryHandle ): static {
    $this->recoveryHandle = $recoveryHandle;
    return $this;
  }

  /**
   * @return array what var_dump() and print_r() show. The objects in the arguments of the stack trace
   *   are left out: they lead to signed molecules and secrets.
   */
  public function __debugInfo (): array {
    return [
      'message' => $this->message,
      'code' => $this->code,
      'file' => $this->file,
      'line' => $this->line,
      'previous' => $this->getPrevious() === null ? null : $this->getPrevious()::class,
      'recoveryHandle' => $this->recoveryHandle,
      'trace' => $this->getTraceAsString(),
    ];
  }

  /**
   * @return string
   */
  #[Pure]
  public function __toString (): string {
    return static::class . " '" . $this->message . "' in " . $this->file . ' (' . $this->line . ')' . PHP_EOL . $this->getTraceAsString();
  }
}
