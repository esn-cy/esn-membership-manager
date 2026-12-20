<?php

declare(strict_types=1);

namespace Drupal\Tests\esn_membership_manager\Unit\EventSubscriber;

use Drupal\Core\Action\ActionManager;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\esn_membership_manager\Entity\Application\Application;
use Drupal\esn_membership_manager\Entity\Application\ApplicationInterface;
use Drupal\esn_membership_manager\Entity\Application\ApplicationStorage;
use Drupal\esn_membership_manager\EventSubscriber\StripeWebhookSubscriber;
use Drupal\esn_membership_manager\Plugin\Action\MarkApplicationAsPaid;
use Drupal\omnia\Event\StripeWebhookEvent;
use Drupal\omnia\Event\StripeWebhookEventType;
use Drupal\omnia\Service\StripeService;
use Drupal\Tests\esn_membership_manager\Unit\MembershipManagerTestCase;
use Exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use Stripe\Event;

/**
 * @covers       \Drupal\esn_membership_manager\EventSubscriber\StripeWebhookSubscriber
 * @uses         \Drupal\esn_membership_manager\Entity\Application\Application
 * @group esn_membership_manager
 * @noinspection PhpUnnecessaryFullyQualifiedNameInspection
 */
#[CoversClass(StripeWebhookSubscriber::class)]
#[UsesClass(Application::class)]
#[Group('esn_membership_manager')]
class StripeWebhookSubscriberTest extends MembershipManagerTestCase {

  private ActionManager&MockObject $actionManager;
  private MarkApplicationAsPaid&MockObject $markApplicationAsPaid;
  private EntityTypeManagerInterface&MockObject $entityTypeManager;
  private ApplicationStorage&MockObject $applicationStorage;
  private LoggerChannelInterface&MockObject $logger;

  protected function setUp(): void {
    parent::setUp();

    $this->actionManager = $this->createMock(ActionManager::class);
    $this->markApplicationAsPaid = $this->createMock(MarkApplicationAsPaid::class);
    $this->actionManager->method('createInstance')
      ->with('esn_membership_manager_mark_paid')
      ->willReturn($this->markApplicationAsPaid);

    $this->applicationStorage = $this->createMock(ApplicationStorage::class);
    $this->entityTypeManager = $this->createEntityTypeManagerMock([
      'membership_application' => $this->applicationStorage,
    ]);

    $this->logger = $this->createMock(LoggerChannelInterface::class);
  }

  public function testGetSubscribedEvents(): void {
    $this->assertSame([
      StripeWebhookEventType::CheckoutSessionCompleted->value => 'onCheckoutSessionCompleted',
    ], StripeWebhookSubscriber::getSubscribedEvents());
  }

  public function testIgnoresEventTaggedForAnotherModule(): void {
    $stripeEvent = Event::constructFrom([
      'id' => 'evt_other_module',
      'object' => 'event',
      'type' => Event::CHECKOUT_SESSION_COMPLETED,
      'data' => [
        'object' => [
          'id' => 'cs_other',
          'object' => 'checkout.session',
          'payment_link' => 'plink_other',
          'metadata' => [
            StripeService::METADATA_MODULE_KEY => 'omnia_shop',
            'application_id' => '42',
          ],
        ],
      ],
    ]);

    $this->applicationStorage->expects($this->never())->method('load');
    $this->applicationStorage->expects($this->never())->method('getByPaymentLinkID');
    $this->markApplicationAsPaid->expects($this->never())->method('execute');

    $event = new StripeWebhookEvent(StripeWebhookEventType::CheckoutSessionCompleted, $stripeEvent);
    $subscriber = $this->createSubscriber();
    $subscriber->onCheckoutSessionCompleted($event);

    $this->assertSame([], $event->getHandledBy());
    $this->assertFalse($event->hasFailed());
    $this->assertFalse($event->isPropagationStopped());
  }

  public function testIgnoresEventMissingPaymentLink(): void {
    $stripeEvent = Event::constructFrom([
      'id' => 'evt_no_link',
      'object' => 'event',
      'type' => Event::CHECKOUT_SESSION_COMPLETED,
      'data' => [
        'object' => [
          'id' => 'cs_no_link',
          'object' => 'checkout.session',
          'payment_link' => NULL,
          'metadata' => [
            StripeService::METADATA_MODULE_KEY => 'esn_membership_manager',
            'application_id' => '42',
          ],
        ],
      ],
    ]);

    $this->applicationStorage->expects($this->never())->method('load');
    $this->markApplicationAsPaid->expects($this->never())->method('execute');

    $event = new StripeWebhookEvent(StripeWebhookEventType::CheckoutSessionCompleted, $stripeEvent);
    $subscriber = $this->createSubscriber();
    $subscriber->onCheckoutSessionCompleted($event);

    $this->assertSame([], $event->getHandledBy());
    $this->assertFalse($event->hasFailed());
  }

  public function testLogsWarningWhenApplicationNotFound(): void {
    $stripeEvent = Event::constructFrom([
      'id' => 'evt_not_found',
      'object' => 'event',
      'type' => Event::CHECKOUT_SESSION_COMPLETED,
      'data' => [
        'object' => [
          'id' => 'cs_test_missing',
          'object' => 'checkout.session',
          'payment_link' => 'plink_abc',
          'metadata' => [
            StripeService::METADATA_MODULE_KEY => 'esn_membership_manager',
            'application_id' => '999',
          ],
        ],
      ],
    ]);

    $this->applicationStorage->expects($this->once())
      ->method('load')
      ->with('999')
      ->willReturn(NULL);

    $this->logger->expects($this->once())
      ->method('warning')
      ->with(
        'Application matching the link was not found for session @session.',
        ['@session' => 'cs_test_missing'],
      );

    $this->markApplicationAsPaid->expects($this->never())->method('execute');

    $event = new StripeWebhookEvent(StripeWebhookEventType::CheckoutSessionCompleted, $stripeEvent);
    $subscriber = $this->createSubscriber();
    $subscriber->onCheckoutSessionCompleted($event);

    $this->assertSame([], $event->getHandledBy());
    $this->assertFalse($event->hasFailed());
  }

  public function testMarksApplicationAsPaidUsingApplicationId(): void {
    $stripeEvent = Event::constructFrom([
      'id' => 'evt_ok_id',
      'object' => 'event',
      'type' => Event::CHECKOUT_SESSION_COMPLETED,
      'data' => [
        'object' => [
          'id' => 'cs_test_ok',
          'object' => 'checkout.session',
          'payment_link' => 'plink_abc',
          'metadata' => [
            StripeService::METADATA_MODULE_KEY => 'esn_membership_manager',
            'application_id' => '42',
          ],
        ],
      ],
    ]);

    $application = $this->createMock(ApplicationInterface::class);
    $this->applicationStorage->expects($this->once())
      ->method('load')
      ->with('42')
      ->willReturn($application);

    $this->markApplicationAsPaid->expects($this->once())
      ->method('execute')
      ->with($application, FALSE);

    $event = new StripeWebhookEvent(StripeWebhookEventType::CheckoutSessionCompleted, $stripeEvent);
    $subscriber = $this->createSubscriber();
    $subscriber->onCheckoutSessionCompleted($event);

    $this->assertSame(['esn_membership_manager'], $event->getHandledBy());
    $this->assertFalse($event->hasFailed());
    $this->assertTrue($event->isPropagationStopped());
  }

  public function testLegacyPaymentLinkFallbackWithoutModuleOrApplicationId(): void {
    $stripeEvent = Event::constructFrom([
      'id' => 'evt_legacy',
      'object' => 'event',
      'type' => Event::CHECKOUT_SESSION_COMPLETED,
      'data' => [
        'object' => [
          'id' => 'cs_legacy',
          'object' => 'checkout.session',
          'payment_link' => 'plink_legacy_123',
          'metadata' => [],
        ],
      ],
    ]);

    $application = $this->createMock(ApplicationInterface::class);
    $this->applicationStorage->expects($this->once())
      ->method('getByPaymentLinkID')
      ->with('plink_legacy_123')
      ->willReturn($application);

    $this->markApplicationAsPaid->expects($this->once())
      ->method('execute')
      ->with($application, FALSE);

    $event = new StripeWebhookEvent(StripeWebhookEventType::CheckoutSessionCompleted, $stripeEvent);
    $subscriber = $this->createSubscriber();
    $subscriber->onCheckoutSessionCompleted($event);

    $this->assertSame(['esn_membership_manager'], $event->getHandledBy());
    $this->assertFalse($event->hasFailed());
    $this->assertTrue($event->isPropagationStopped());
  }

  public function testSetsFailureWhenMarkApplicationAsPaidThrows(): void {
    $stripeEvent = Event::constructFrom([
      'id' => 'evt_fail',
      'object' => 'event',
      'type' => Event::CHECKOUT_SESSION_COMPLETED,
      'data' => [
        'object' => [
          'id' => 'cs_fail',
          'object' => 'checkout.session',
          'payment_link' => 'plink_abc',
          'metadata' => [
            StripeService::METADATA_MODULE_KEY => 'esn_membership_manager',
            'application_id' => '42',
          ],
        ],
      ],
    ]);

    $application = $this->createMock(ApplicationInterface::class);
    $this->applicationStorage->expects($this->once())
      ->method('load')
      ->with('42')
      ->willReturn($application);

    $this->markApplicationAsPaid->expects($this->once())
      ->method('execute')
      ->with($application, FALSE)
      ->willThrowException(new Exception('Database lock timeout'));

    $event = new StripeWebhookEvent(StripeWebhookEventType::CheckoutSessionCompleted, $stripeEvent);
    $subscriber = $this->createSubscriber();
    $subscriber->onCheckoutSessionCompleted($event);

    $this->assertTrue($event->hasFailed());
    $this->assertSame(500, $event->getResponseStatus());
    $this->assertSame('Database lock timeout', $event->getErrorMessage());
    $this->assertSame([], $event->getHandledBy());
  }

  private function createSubscriber(): StripeWebhookSubscriber {
    return new StripeWebhookSubscriber(
      $this->actionManager,
      $this->entityTypeManager,
      $this->getLoggerFactoryMock($this->logger),
    );
  }

}
