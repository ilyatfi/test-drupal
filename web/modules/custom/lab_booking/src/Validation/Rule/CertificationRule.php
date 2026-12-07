<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Validation\Rule;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_booking\Schedule\ScheduleRepository;
use Drupal\lab_booking\Validation\ReservationRequest;
use Drupal\lab_booking\Validation\ReservationRuleInterface;

/**
 * Requires a valid certification for equipment types that need one.
 *
 * Applies to everyone, administrators and lab managers included: the
 * certification is about safety, not about booking limits.
 */
class CertificationRule implements ReservationRuleInterface {

  use StringTranslationTrait;

  public function __construct(
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly ScheduleRepository $schedule,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function check(ReservationRequest $request): array {
    $type = $request->resource->getEquipmentType();
    if (!$type?->requiresCertification()) {
      return [];
    }
    // the certification must still be valid on the day the reservation starts
    $day = (new \DateTimeImmutable('@' . $request->interval->start))->setTimezone($this->schedule->timezone())->format('Y-m-d');
    $storage = $this->entityTypeManager->getStorage('lab_certification');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('user', $request->account->id())
      ->condition('equipment_type', $type->id())
      ->execute();
    /** @var \Drupal\lab_core\Entity\Certification $certification */
    foreach ($storage->loadMultiple($ids) as $certification) {
      if ($certification->isValidOn($day)) {
        return [];
      }
    }
    return [$this->t('Booking %type requires a valid certification. Ask the lab manager about training.', ['%type' => $type->label()])];
  }

}
