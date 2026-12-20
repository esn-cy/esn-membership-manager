<?php

namespace Drupal\esn_membership_manager\Entity\Application;

use Drupal\omnia\Entity\EnumBackedEntityStorageInterface;

/**
 * Defines the storage handler interface for Membership Application entities.
 *
 * @extends EnumBackedEntityStorageInterface<ApplicationInterface>
 */
interface ApplicationStorageInterface extends EnumBackedEntityStorageInterface {

  /**
   * Loads an application by either an ESNcard number or a pass token.
   *
   * @param string $identifier The ESNcard number or 32-character pass token.
   *
   * @return ApplicationInterface|null The matching application, or null if not found or invalid.
   */
  public function getByIdentifier(string $identifier): ApplicationInterface|null;

  /**
   * Loads an application by its ESNcard number.
   *
   * @param string $cardNumber The ESNcard number.
   *
   * @return ApplicationInterface|null The matching application, or null if not found.
   */
  public function getByESNcard(string $cardNumber): ApplicationInterface|null;

  /**
   * Loads an application by its pass token.
   *
   * @param string $passToken The pass token.
   *
   * @return ApplicationInterface|null The matching application, or null if not found.
   */
  public function getByPassToken(string $passToken): ApplicationInterface|null;

  /**
   * Loads an application by its Stripe payment link ID.
   *
   * @param string $paymentLinkID The Stripe payment link ID.
   *
   * @return ApplicationInterface|null The matching application, or null if not found.
   */
  public function getByPaymentLinkID(string $paymentLinkID): ApplicationInterface|null;

  /**
   * Loads an application by its applicant email address.
   *
   * @param string $email The email address.
   *
   * @return ApplicationInterface|null The matching application, or null if not found.
   */
  public function getByEmailAddress(string $email): ApplicationInterface|null;

  /**
   * Counts applications matching the given email address.
   *
   * @param string $email The email address to count.
   *
   * @return int The number of matching applications.
   */
  public function countByEmail(string $email): int;

  /**
   * Counts applications currently in the ESNcard backlog.
   *
   * @return int The number of backlogged applications.
   */
  public function countBacklogged(): int;

  /**
   * Searches and paginates applications with optional filters and sorting.
   *
   * @param string $search Free-text query matched against name, surname, email, ESNcard number, and pass token.
   * @param string|null $status Optional approval status filter.
   * @param string|null $esncard Non-empty to filter for applications with an ESNcard.
   * @param string|null $pass Non-empty to filter for Free Pass applications (when $esncard is empty).
   * @param string|null $sortOrder Sort direction ('ASC' or 'DESC').
   * @param string|null $sortBy Field to sort by ('created', 'date_paid', 'esncard_number').
   *
   * @return array<int|string, ApplicationInterface> Matching applications for the current page.
   */
  public function search(
    string $search,
    ?string $status,
    ?string $esncard,
    ?string $pass,
    ?string $sortOrder,
    ?string $sortBy,
  ): array;

  /**
   * Loads paid applications with a face photo whose ESNcards have not yet been issued.
   *
   * @return array<int|string, ApplicationInterface> Unproduced ESNcard applications ordered by ESNcard number.
   */
  public function getUnproducedESNcards(): array;

  /**
   * Loads selected applications that have a face photo, ordered by ESNcard number.
   *
   * @param array<int|string> $ids The application entity IDs to load.
   *
   * @return array<int|string, ApplicationInterface> The matching applications.
   */
  public function getSelectedESNcards(array $ids): array;

  /**
   * Loads applications currently in the ESNcard backlog, ordered by payment date.
   *
   * @return array<int|string, ApplicationInterface> Backlogged applications.
   */
  public function getBacklogged(): array;

  /**
   * Loads applications eligible for 2-week sensitive file deletion under GDPR.
   *
   * @return array<int|string, ApplicationInterface> Applications with sensitive files ready for deletion.
   */
  public function get2WeekDeletions(): array;

  /**
   * Loads applications eligible for 1-year anonymisation under GDPR.
   *
   * @return array<int|string, ApplicationInterface> Applications ready for anonymization.
   */
  public function get1YearDeletions(): array;

}
