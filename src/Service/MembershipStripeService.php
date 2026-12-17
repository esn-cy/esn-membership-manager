<?php

namespace Drupal\esn_membership_manager\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\esn_membership_manager\Config\MembershipSettings;
use Drupal\omnia\Service\StripeService;
use Exception;
use Stripe\PaymentLink;

class MembershipStripeService extends StripeService {

  protected MembershipSettings $membershipSettings;

  public function __construct(
    ConfigFactoryInterface $configFactory,
    LoggerChannelFactoryInterface $loggerFactory,
  ) {
    parent::__construct($configFactory, $loggerFactory);
    $this->membershipSettings = new MembershipSettings($configFactory);
    $this->logger = $loggerFactory->get('esn_membership_manager');
  }

  /**
   * Create a Stripe payment link for the given application.
   *
   * @param int|string $applicationID The application ID.
   * @param bool $isESNer If the applicant deserves the ESNer price.
   *
   * @return PaymentLink|null The payment link URL or null on failure.
   *
   * @throws Exception
   */
  public function createApplicationPaymentLink(int|string $applicationID, bool $isESNer): ?PaymentLink {
    $priceIDs = $this->getPriceIDs($isESNer);

    if (empty($priceIDs['esncard'])) {
      $this->logger->error('Stripe Price ID for ESNcard is not configured.');
      return NULL;
    }

    $prices = [['price' => $priceIDs['esncard'], 'quantity' => 1]];

    if (!empty($priceIDs['processing'])) {
      $prices[] = ['price' => $priceIDs['processing'], 'quantity' => 1];
    }

    return $this->createPaymentLink($prices, 'esn_membership_manager', ['application_id' => (string) $applicationID]);
  }

  protected function getPriceIDs(bool $isESNer): array {
    $esnCardPriceID = $this->membershipSettings->getESNcardPriceID($isESNer);
    if (empty($esnCardPriceID)) {
      $esnCardPriceID = $this->membershipSettings->getESNcardPriceID(FALSE);
    }

    $processingFeePriceID = $this->membershipSettings->getProcessingPriceID($isESNer);
    if (empty($processingFeePriceID)) {
      $processingFeePriceID = $this->membershipSettings->getProcessingPriceID(FALSE);
    }

    return ['esncard' => $esnCardPriceID, 'processing' => $processingFeePriceID];
  }

  /**
   * Gets price amount from a given price ID.
   *
   * @param bool $isESNer If the applicant deserves the ESNer price.
   *
   * @throws Exception
   */
  public function getPriceAmount(bool $isESNer): ?float {
    $priceIDs = $this->getPriceIDs($isESNer);

    $esncardPrice = $this->getPrice($priceIDs['esncard']);
    if (empty($esncardPrice)) {
      return NULL;
    }

    $totalPrice = $esncardPrice->unit_amount / 100;

    if (!empty($priceIDs['processing'])) {
      $processingPrice = $this->getPrice($priceIDs['processing']);
      if (empty($processingPrice)) {
        return NULL;
      }

      $totalPrice += $processingPrice->unit_amount / 100;
    }

    return $totalPrice;
  }

}
