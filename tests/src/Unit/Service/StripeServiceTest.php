<?php

declare(strict_types=1);

namespace Drupal\Tests\esn_membership_manager\Unit\Service;

use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\esn_membership_manager\Config\MembershipSettings;
use Drupal\esn_membership_manager\Service\MembershipStripeService;
use Drupal\omnia\Config\OmniaSettings;
use Drupal\Tests\esn_membership_manager\Unit\MembershipManagerTestCase;
use Exception;
use Stripe\PaymentLink;
use Stripe\Price;

/**
 * Tests for MembershipStripeService.
 *
 * @covers       \Drupal\esn_membership_manager\Service\MembershipStripeService
 * @uses         \Drupal\esn_membership_manager\Config\MembershipSettings
 * @group esn_membership_manager
 * @noinspection PhpUnnecessaryFullyQualifiedNameInspection
 */
class StripeServiceTest extends MembershipManagerTestCase {

  /**
   * @throws Exception
   */
  public function testCreateApplicationPaymentLinkFailsWhenPriceNotConfigured(): void {
    $configFactory = $this->getConfigFactoryStub([
      OmniaSettings::getConfigName() => [],
      MembershipSettings::getConfigName() => [
        'stripe_price_esncard' => NULL,
      ],
    ]);

    $logger = $this->createMock(LoggerChannelInterface::class);
    $logger->expects($this->once())
      ->method('error')
      ->with('Stripe Price ID for ESNcard is not configured.');
    $loggerFactory = $this->getLoggerFactoryMock($logger);

    $service = new MembershipStripeService($configFactory, $loggerFactory);
    $result = $service->createApplicationPaymentLink(123, FALSE);

    $this->assertNull($result);
  }

  /**
   * @throws Exception
   */
  public function testCreateApplicationPaymentLinkSuccessWithProcessingFee(): void {
    $configFactory = $this->getConfigFactoryStub([
      OmniaSettings::getConfigName() => [],
      MembershipSettings::getConfigName() => [
        'stripe_price_esncard' => 'price_card_regular',
        'stripe_price_processing' => 'price_proc_regular',
      ],
    ]);
    $loggerFactory = $this->getLoggerFactoryMock();

    $mockPaymentLink = new PaymentLink('plink_test123');

    $service = $this->getMockBuilder(MembershipStripeService::class)
      ->setConstructorArgs([$configFactory, $loggerFactory])
      ->onlyMethods(['createPaymentLink'])
      ->getMock();

    $service->expects($this->once())
      ->method('createPaymentLink')
      ->with(
        [
          ['price' => 'price_card_regular', 'quantity' => 1],
          ['price' => 'price_proc_regular', 'quantity' => 1],
        ],
        'esn_membership_manager',
        ['application_id' => '456'],
      )
      ->willReturn($mockPaymentLink);

    $result = $service->createApplicationPaymentLink(456, FALSE);
    $this->assertSame($mockPaymentLink, $result);
  }

  /**
   * @throws Exception
   */
  public function testCreateApplicationPaymentLinkForEsnerFallback(): void {
    $configFactory = $this->getConfigFactoryStub([
      OmniaSettings::getConfigName() => [],
      MembershipSettings::getConfigName() => [
        'stripe_price_esncard' => 'price_card_fallback',
        'stripe_price_esncard_esner' => NULL,
        'stripe_price_processing' => NULL,
        'stripe_price_processing_esner' => NULL,
      ],
    ]);
    $loggerFactory = $this->getLoggerFactoryMock();

    $mockPaymentLink = new PaymentLink('plink_esner');

    $service = $this->getMockBuilder(MembershipStripeService::class)
      ->setConstructorArgs([$configFactory, $loggerFactory])
      ->onlyMethods(['createPaymentLink'])
      ->getMock();

    $service->expects($this->once())
      ->method('createPaymentLink')
      ->with(
        [
          ['price' => 'price_card_fallback', 'quantity' => 1],
        ],
        'esn_membership_manager',
        ['application_id' => '789'],
      )
      ->willReturn($mockPaymentLink);

    $result = $service->createApplicationPaymentLink('789', TRUE);
    $this->assertSame($mockPaymentLink, $result);
  }

  /**
   * @throws Exception
   */
  public function testGetPriceAmountCalculatesCorrectTotal(): void {
    $configFactory = $this->getConfigFactoryStub([
      OmniaSettings::getConfigName() => [],
      MembershipSettings::getConfigName() => [
        'stripe_price_esncard' => 'price_esn_15',
        'stripe_price_processing' => 'price_fee_1_5',
      ],
    ]);
    $loggerFactory = $this->getLoggerFactoryMock();

    $service = $this->getMockBuilder(MembershipStripeService::class)
      ->setConstructorArgs([$configFactory, $loggerFactory])
      ->onlyMethods(['getPrice'])
      ->getMock();

    $esnPrice = new Price('price_esn_15');
    $esnPrice->unit_amount = 1500;

    $procPrice = new Price('price_fee_1_5');
    $procPrice->unit_amount = 150;

    $service->expects($this->exactly(2))
      ->method('getPrice')
      ->willReturnMap([
        ['price_esn_15', $esnPrice],
        ['price_fee_1_5', $procPrice],
      ]);

    $amount = $service->getPriceAmount(FALSE);
    $this->assertEquals(16.5, $amount);
  }

  /**
   * @throws Exception
   */
  public function testGetPriceAmountReturnsNullWhenEsnCardPriceNotFound(): void {
    $configFactory = $this->getConfigFactoryStub([
      OmniaSettings::getConfigName() => [],
      MembershipSettings::getConfigName() => [
        'stripe_price_esncard' => 'price_missing',
      ],
    ]);
    $loggerFactory = $this->getLoggerFactoryMock();

    $service = $this->getMockBuilder(MembershipStripeService::class)
      ->setConstructorArgs([$configFactory, $loggerFactory])
      ->onlyMethods(['getPrice'])
      ->getMock();

    $service->expects($this->once())
      ->method('getPrice')
      ->with('price_missing')
      ->willReturn(NULL);

    $amount = $service->getPriceAmount(FALSE);
    $this->assertNull($amount);
  }

  /**
   * @throws Exception
   */
  public function testGetPriceAmountReturnsNullWhenProcessingFeeNotFound(): void {
    $configFactory = $this->getConfigFactoryStub([
      OmniaSettings::getConfigName() => [],
      MembershipSettings::getConfigName() => [
        'stripe_price_esncard' => 'price_card_exists',
        'stripe_price_processing' => 'price_proc_missing',
      ],
    ]);
    $loggerFactory = $this->getLoggerFactoryMock();

    $service = $this->getMockBuilder(MembershipStripeService::class)
      ->setConstructorArgs([$configFactory, $loggerFactory])
      ->onlyMethods(['getPrice'])
      ->getMock();

    $esnPrice = new Price('price_card_exists');
    $esnPrice->unit_amount = 1000;

    $service->expects($this->exactly(2))
      ->method('getPrice')
      ->willReturnMap([
        ['price_card_exists', $esnPrice],
        ['price_proc_missing', NULL],
      ]);

    $amount = $service->getPriceAmount(FALSE);
    $this->assertNull($amount);
  }

}
