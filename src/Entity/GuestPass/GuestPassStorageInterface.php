<?php

namespace Drupal\esn_membership_manager\Entity\GuestPass;

use Drupal\omnia\Entity\EnumBackedEntityStorageInterface;
use Exception;

/**
 * Defines the storage handler interface for Membership Guest Pass entities.
 *
 * @extends EnumBackedEntityStorageInterface<GuestPassInterface>
 */
interface GuestPassStorageInterface extends EnumBackedEntityStorageInterface {

  /**
   * Loads a guest pass by its pass token.
   *
   * @param string $passToken The pass token.
   *
   * @return GuestPassInterface|null The matching guest pass, or null if not found.
   */
  public function getByPassToken(string $passToken): ?GuestPassInterface;

  /**
   * Loads all guest passes referred by the given application ID.
   *
   * @param string|int $referrerID The referring application entity ID.
   *
   * @return GuestPassInterface[] Guest passes associated with the referrer.
   */
  public function getByReferrerID(string|int $referrerID): array;

  /**
   * Loads all currently active (Pending or non-expired Approved) guest passes.
   *
   * @param string $interval Validity period as a PHP DateInterval string (defaults to 'P7D').
   *
   * @return GuestPassInterface[] Active guest passes.
   *
   * @throws Exception If the provided $interval string is not a valid DateInterval format.
   */
  public function getActive(string $interval = 'P7D'): array;

  /**
   * Loads all currently active (Pending or non-expired Approved) guest passes for a referrer.
   *
   * @param string|int $referrerID The referring application entity ID.
   *
   * @return GuestPassInterface[] Active guest passes for the referrer.
   *
   * @throws Exception If computing the approval status fails.
   */
  public function getActiveByReferrerID(string|int $referrerID): array;

  /**
   * Counts existing guest passes matching the given name/surname or email address.
   *
   * @param string|null $name Optional guest first name.
   * @param string|null $surname Optional guest surname.
   * @param string|null $email Optional guest email address.
   *
   * @return int The number of matching duplicate guest passes.
   */
  public function countDuplicates(?string $name, ?string $surname, ?string $email): int;

  /**
   * Searches and paginates guest passes with optional status filtering and sorting.
   *
   * @param string $search Free-text query matched against name, surname, email, and pass token.
   * @param string $status Approval status filter ('Pending', 'Approved', 'Expired', 'Redeemed', or empty).
   * @param string $sortOrder Sort direction ('ASC' or 'DESC').
   * @param string $sortBy Field to sort by ('created', 'approved', 'redeemed').
   *
   * @return GuestPassInterface[] Matching guest passes for the current page.
   */
  public function search(string $search, string $status, string $sortOrder, string $sortBy): array;

}
