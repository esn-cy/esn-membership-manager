<?php

/**
 * @noinspection PhpUnused
 */

namespace Drupal\esn_membership_manager\EventSubscriber;

use Drupal\Component\Plugin\Exception\PluginException;
use Drupal\Core\Action\ActionManager;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\esn_membership_manager\Entity\Application\Application;
use Drupal\esn_membership_manager\Plugin\Action\MarkApplicationAsPaid;
use Drupal\omnia\Event\StripeWebhookEvent;
use Drupal\omnia\Event\StripeWebhookEventType;
use Exception;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class StripeWebhookSubscriber implements EventSubscriberInterface {

  protected MarkApplicationAsPaid $markApplicationAsPaid;
  protected EntityTypeManagerInterface $entityTypeManager;
  protected LoggerChannelInterface $logger;

  /**
   * @throws PluginException
   */
  public function __construct(
    ActionManager $actionManager,
    EntityTypeManagerInterface $entityTypeManager,
    LoggerChannelFactoryInterface $loggerFactory,
  ) {
    /** @var MarkApplicationAsPaid $markApplicationAsPaid */
    $markApplicationAsPaid = $actionManager->createInstance('esn_membership_manager_mark_paid');

    $this->markApplicationAsPaid = $markApplicationAsPaid;
    $this->entityTypeManager = $entityTypeManager;
    $this->logger = $loggerFactory->get('esn_membership_manager');
  }

  /**
   * {@inheritDoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      StripeWebhookEventType::CheckoutSessionCompleted->value => 'onCheckoutSessionCompleted',
    ];
  }

  public function onCheckoutSessionCompleted(StripeWebhookEvent $event): void {
    $source = $event->getSourceModule();
    if (!empty($source) && $source !== 'esn_membership_manager') {
      return;
    }

    $object = $event->getObject();
    $applicationID = $object->metadata->application_id ?? NULL;
    $linkID = $object->payment_link ?? NULL;

    if (empty($linkID)) {
      return;
    }

    if (empty($applicationID)) {
      $application = Application::storage($this->entityTypeManager)->getByPaymentLinkID($linkID);
    }
    else {
      $application = Application::storage($this->entityTypeManager)->load($applicationID);
    }

    if (empty($application)) {
      $this->logger->warning(
        'Application matching the link was not found for session @session.',
        ['@session' => $object->id],
      );
      return;
    }

    try {
      $this->markApplicationAsPaid->execute($application, FALSE);
    }
    catch (Exception $e) {
      $event->setFailure($e->getMessage());
      return;
    }

    $event->markHandled('esn_membership_manager');
    $event->stopPropagation();
  }

}
