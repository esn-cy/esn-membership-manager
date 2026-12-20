<?php

namespace Drupal\esn_membership_manager\Entity\Application;

use Drupal;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\esn_membership_manager\Config\MembershipSettings;
use Drupal\esn_membership_manager\Entity\GuestPass\GuestPass;
use Drupal\esn_membership_manager\Service\FileService;
use Drupal\esn_membership_manager\Service\GoogleService;
use Drupal\esn_membership_manager\Service\MembershipStripeService;
use Drupal\esn_membership_manager\Utility\ApprovalStatuses;
use Drupal\file\FileInterface;
use Drupal\omnia\Attribute\EnumBackedEntity;
use Drupal\omnia\Entity\EnumBackedEntityBase;
use Exception;

/**
 * @ContentEntityType(
 * id = "membership_application",
 * label = @Translation("Membership Application"),
 * base_table = "membership_application",
 * entity_keys = {
 *  "id" = "id",
 * },
 * handlers = {
 * "storage" = "Drupal\esn_membership_manager\Entity\Application\ApplicationStorage",
 * "access" = "Drupal\esn_membership_manager\Entity\Application\ApplicationAccess",
 * },
 * fieldable = TRUE,
 * )
 */
#[EnumBackedEntity(
  id: 'membership_application',
  label: new TranslatableMarkup('Membership Application'),
  handlers: [
    'storage' => ApplicationStorage::class,
    'access' => ApplicationAccess::class,
  ]
)]
class Application extends EnumBackedEntityBase implements ApplicationInterface {

  public static function storage(
    EntityTypeManagerInterface|null $entityTypeManager = NULL,
  ): ApplicationStorageInterface {
    $storage = parent::storage($entityTypeManager);
    assert($storage instanceof ApplicationStorageInterface);
    return $storage;
  }

  /**
   * {@inheritDoc}
   * @throws Exception
   */
  public static function postDelete(EntityStorageInterface $storage, array $entities): void {
    parent::postDelete($storage, $entities);

    $membershipSettings = new MembershipSettings(Drupal::configFactory());
    $database = Drupal::database();
    $guestPassStorage = GuestPass::storage();
    /** @var LoggerChannelInterface $logger */
    $logger = Drupal::service('logger.factory')->get('esn_membership_manager');
    /** @var FileService $fileService */
    $fileService = Drupal::service('esn_membership_manager.file_service');
    /** @var MembershipStripeService $stripeService */
    $stripeService = Drupal::service('esn_membership_manager.stripe_service');
    /** @var GoogleService $googleService */
    $googleService = Drupal::service('esn_membership_manager.google_service');

    /** @var ApplicationInterface $application */
    foreach ($entities as $application) {
      if ($proof = $application->getStatusDocument()) {
        $fileService->deleteApplicationFile($proof->id(), $application->id());
      }
      if ($idDocument = $application->getIDDocument()) {
        $fileService->deleteApplicationFile($idDocument->id(), $application->id());
      }
      if ($facePhoto = $application->getFacePhoto()) {
        $fileService->deleteApplicationFile($facePhoto->id(), $application->id());
      }
      if ($fileService->isDirectoryEmpty('membership://' . $application->id())) {
        $fileService->deleteDirectory('membership://' . $application->id());
      }

      $guestPasses = $guestPassStorage->getByReferrerID($application->id());
      foreach ($guestPasses as $guestPass) {
        try {
          $guestPass->delete();
        }
        catch (Exception) {
        }
      }

      if ($paymentLinkID = $application->getValue(ApplicationField::PaymentLinkID)) {
        $stripeService->disablePaymentLink($paymentLinkID);
      }

      if ($membershipSettings->getGoogleWalletSwitch()) {
        if ($application->getValue(ApplicationField::HasESNcard)) {
          $googleService->deleteApplicationObject($application->id(), 'card');
        }
        $googleService->deleteApplicationObject($application->id(), 'pass');
      }

      if ($membershipSettings->getAppleWalletSwitch()) {
        $database->delete('esn_membership_manager_apple_wallet_registrations')
          ->condition('application_id', $application->id())
          ->execute();
      }

      $database->delete('esn_membership_manager_authentication')
        ->condition('email', $application->getValue(ApplicationField::Email))
        ->execute();

      $logger->notice('Deleted application @id', ['@id' => $application->id()]);
    }
  }

  /**
   * {@inheritDoc}
   */
  public function getStatusDocument(): ?FileInterface {
    return $this->getFile(ApplicationField::StatusProofFileID);
  }

  /**
   * {@inheritDoc}
   */
  public function getIDDocument(): ?FileInterface {
    return $this->getFile(ApplicationField::IdentityDocumentFileID);
  }

  /**
   * {@inheritDoc}
   */
  public function getFacePhoto(): ?FileInterface {
    return $this->getFile(ApplicationField::FacePhotoFileID);
  }

  protected static function getFieldEnumClass(): string {
    return ApplicationField::class;
  }

  /**
   * {@inheritDoc}
   */
  public function updateLastScanned(): self {
    $this->set(ApplicationField::DateLastScanned->value, (new DrupalDateTime())->format('Y-m-d\TH:i:s'));
    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getFullName(): string {
    return "{$this->getValue(ApplicationField::Name)} {$this->getValue(ApplicationField::Surname)}";
  }

  /**
   * {@inheritDoc}
   */
  public function getApprovalStatus(): string {
    return ApprovalStatuses::getDominantStatus($this->getValue(ApplicationField::ApprovalStatus))->status;
  }

  public function addApprovalStatus(string $status): bool|string {
    $currentStatus = $this->getValue(ApplicationField::ApprovalStatus);

    if (
      in_array($status, ApprovalStatuses::PaidStatuses) &&
      !$this->getValue(ApplicationField::HasESNcard)
    ) {
      return 'This status cannot be applied as this application does not have an ESNcard.';
    }

    $issue = ApprovalStatuses::canAddStatus($currentStatus, $status);
    if (!empty($issue)) {
      return $issue;
    }

    $newStatus = ApprovalStatuses::addStatus($currentStatus, $status);
    $this->setValue(ApplicationField::ApprovalStatus, $newStatus);
    return TRUE;
  }

  public function removeApprovalStatus(string $status): void {
    $currentStatus = $this->getValue(ApplicationField::ApprovalStatus);
    $newStatus = ApprovalStatuses::removeStatus($currentStatus, $status);

    $this->setValue(ApplicationField::ApprovalStatus, $newStatus);
  }

  /**
   * {@inheritDoc}
   */
  public function getAllReasons(): ?array {
    $rawStatus = $this->getValue(ApplicationField::ApprovalStatus);
    $statuses = ApprovalStatuses::getStatuses($rawStatus);
    return array_filter($statuses, function ($status) {
      return !empty($status->category) || !empty($status->issue);
    });
  }

  /**
   * {@inheritDoc}
   */
  public function getPendingReasons(): ?array {
    $reasons = $this->getAllReasons();
    return array_filter($reasons, function ($reason) {
      return $reason->status === ApprovalStatuses::Pending;
    });
  }

  /**
   * {@inheritDoc}
   */
  public function clearPendingStatuses(): void {
    $reasons = $this->getPendingReasons();
    if (!empty($reasons)) {
      foreach ($reasons as $reason) {
        $this->removeApprovalStatus($reason->toString());
      }
    }
    $this->removeApprovalStatus('Pending');
  }

  /**
   * {@inheritDoc}
   */
  public function getRejectionReasons(): ?array {
    $reasons = $this->getAllReasons();
    return array_filter($reasons, function ($reason) {
      return $reason->status === ApprovalStatuses::Rejected;
    });
  }

  public function isApproved(): bool {
    return in_array($this->getApprovalStatus(), ApprovalStatuses::PositiveStatuses);
  }

  public function isPaid(): bool {
    return in_array($this->getApprovalStatus(), ApprovalStatuses::PaidStatuses);
  }

  public function isRejected(): bool {
    return in_array($this->getApprovalStatus(), ApprovalStatuses::NegativeStatuses, TRUE);
  }

  public function isPending(): bool {
    return in_array($this->getApprovalStatus(), ApprovalStatuses::PendingStatuses, TRUE);
  }

  public function isBlacklisted(): bool {
    return $this->getApprovalStatus() == ApprovalStatuses::Blacklisted;
  }

  /**
   * {@inheritDoc}
   */
  public function getDateOfBirth(): ?DrupalDateTime {
    return $this->getDateTimeValue(ApplicationField::DateOfBirth);
  }

  /**
   * {@inheritDoc}
   */
  public function getDateCreated(): ?DrupalDateTime {
    return $this->getDateTimeValue(ApplicationField::DateCreated);
  }

  /**
   * {@inheritDoc}
   */
  public function getDateApproved(): ?DrupalDateTime {
    return $this->getDateTimeValue(ApplicationField::DateApproved);
  }

  /**
   * {@inheritDoc}
   */
  public function getDatePaid(): ?DrupalDateTime {
    return $this->getDateTimeValue(ApplicationField::DatePaid);
  }

  /**
   * {@inheritDoc}
   */
  public function getDateLastScanned(): ?DrupalDateTime {
    return $this->getDateTimeValue(ApplicationField::DateLastScanned);
  }

  /**
   * {@inheritDoc}
   */
  public function getDateLastModified(): ?DrupalDateTime {
    return $this->getDateTimeValue(ApplicationField::DateLastModified);
  }

  /**
   * {@inheritDoc}
   */
  public function save(): void {
    $this->setValue(ApplicationField::DateLastModified, (new DrupalDateTime())->format('Y-m-d\TH:i:s'));
    parent::save();
  }

}
