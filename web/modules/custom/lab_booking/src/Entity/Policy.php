<?php

declare(strict_types=1);

namespace Drupal\lab_booking\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\lab_booking\Form\PolicyForm;
use Drupal\lab_booking\Policy\BookingLimits;
use Drupal\lab_booking\PolicyListBuilder;

/**
 * Defines the booking policy of one user role.
 *
 * The machine name is the role's ID, so deleting the role deletes its policy.
 */
#[ConfigEntityType(
  id: 'lab_policy',
  label: new TranslatableMarkup('Booking policy'),
  label_collection: new TranslatableMarkup('Booking policies'),
  label_singular: new TranslatableMarkup('booking policy'),
  label_plural: new TranslatableMarkup('booking policies'),
  config_prefix: 'policy',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
  ],
  handlers: [
    'list_builder' => PolicyListBuilder::class,
    'form' => [
      'default' => PolicyForm::class,
      'delete' => EntityDeleteForm::class,
    ],
    'route_provider' => ['html' => AdminHtmlRouteProvider::class],
  ],
  links: [
    'add-form' => '/admin/labres/policies/add',
    'edit-form' => '/admin/labres/policies/{lab_policy}',
    'delete-form' => '/admin/labres/policies/{lab_policy}/delete',
    'collection' => '/admin/labres/policies',
  ],
  admin_permission: 'administer lab resources',
  label_count: [
    'singular' => '@count booking policy',
    'plural' => '@count booking policies',
  ],
  config_export: [
    'id',
    'label',
    'max_advance_days',
    'min_notice_hours',
    'max_duration_hours',
    'weekly_hours',
    'cancel_hours',
    'auto_approve',
  ],
)]
class Policy extends ConfigEntityBase implements PolicyInterface {

  /**
   * The role ID.
   */
  protected ?string $id = NULL;

  /**
   * The role name, copied for listings.
   */
  protected ?string $label = NULL;

  /**
   * How many days ahead a reservation may start.
   */
  protected int $max_advance_days = 14;

  /**
   * How many hours before its start a reservation must be made.
   */
  protected int $min_notice_hours = 2;

  /**
   * The longest reservation in hours.
   */
  protected int $max_duration_hours = 4;

  /**
   * Hours a user may have booked per calendar week.
   */
  protected int $weekly_hours = 10;

  /**
   * Hours before the start until which a reservation can be cancelled.
   */
  protected int $cancel_hours = 2;

  /**
   * Whether reservations skip the manager's approval.
   */
  protected bool $auto_approve = FALSE;

  /**
   * {@inheritdoc}
   */
  public function toLimits(): BookingLimits {
    return new BookingLimits(
      $this->max_advance_days,
      $this->min_notice_hours,
      $this->max_duration_hours,
      $this->weekly_hours,
      $this->cancel_hours,
      $this->auto_approve,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function calculateDependencies() {
    parent::calculateDependencies();
    $this->addDependency('config', 'user.role.' . $this->id());
    return $this;
  }

}
