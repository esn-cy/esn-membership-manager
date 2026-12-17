<?php

/**
 * @noinspection PhpUnused
 */

namespace Drupal\esn_membership_manager\EventSubscriber;

use Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException;
use Drupal\Component\Plugin\Exception\PluginException;
use Drupal\Component\Plugin\Exception\PluginNotFoundException;
use Drupal\Core\Action\ActionManager;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\esn_membership_manager\Entity\Application\ApplicationStorage;
use Drupal\esn_membership_manager\Plugin\Action\MarkApplicationAsPaid;
use Drupal\omnia\Event\StripeWebhookEvent;
use Drupal\omnia\Event\StripeWebhookEventType;
use Exception;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class StripeWebhookSubscriber implements EventSubscriberInterface {

  protected MarkApplicationAsPaid $markApplicationAsPaid;
  protected ApplicationStorage $applicationStorage;
  protected LoggerChannelInterface $logger;

  /**
   * @throws InvalidPluginDefinitionException
   * @throws PluginException
   * @throws PluginNotFoundException
   */
  public function __construct(
    ActionManager $actionManager,
    EntityTypeManagerInterface $entityTypeManager,
    LoggerChannelFactoryInterface $loggerFactory,
  ) {
    /** @var MarkApplicationAsPaid $markApplicationAsPaid */
    $markApplicationAsPaid = $actionManager->createInstance('esn_membership_manager_mark_paid');

    /** @var ApplicationStorage $applicationStorage */
    $applicationStorage = $entityTypeManager->getStorage('membership_application');

    $this->markApplicationAsPaid = $markApplicationAsPaid;
    $this->applicationStorage = $applicationStorage;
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
      $application = $this->applicationStorage->getByPaymentLinkID($linkID);
    }
    else {
      $application = $this->applicationStorage->load($applicationID);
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
