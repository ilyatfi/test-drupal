<?php

declare(strict_types=1);

namespace Drupal\lab_booking;

use Drupal\Core\Entity\Display\EntityViewDisplayInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilderInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders a reservation with its time, status, action buttons and history.
 */
class ReservationViewBuilder extends EntityViewBuilder {

  /**
   * The reservation formatter.
   */
  protected ReservationFormatter $formatter;

  /**
   * The audit log, shown as the reservation's history.
   */
  protected AuditLog $auditLog;

  /**
   * The list builder, which knows the operations of a reservation.
   */
  protected EntityListBuilderInterface $listBuilder;

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    $builder = parent::createInstance($container, $entity_type);
    $builder->formatter = $container->get(ReservationFormatter::class);
    $builder->auditLog = $container->get(AuditLog::class);
    $builder->listBuilder = $container->get('entity_type.manager')->getListBuilder($entity_type->id());
    return $builder;
  }

  /**
   * {@inheritdoc}
   */
  protected function getBuildDefaults(EntityInterface $entity, $view_mode): array {
    $build = parent::getBuildDefaults($entity, $view_mode);
    // a list of facts, buttons and history needs no template of its own
    unset($build['#theme']);
    return $build + ['#type' => 'container', '#attributes' => ['class' => ['lab-reservation']]];
  }

  /**
   * {@inheritdoc}
   */
  protected function alterBuild(array &$build, EntityInterface $entity, EntityViewDisplayInterface $display, $view_mode): void {
    parent::alterBuild($build, $entity, $display, $view_mode);
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $entity */
    $resource = $entity->getResource();
    // units only matter for equipment pools, participants only for rooms
    if (!$resource || $resource->isRoom() || $resource->getQuantity() < 2) {
      unset($build['quantity']);
    }
    if (!$resource?->isRoom()) {
      unset($build['participants']);
    }
    $build['when'] = $this->fact($this->t('Time'), ['#plain_text' => $this->formatter->period($entity)], 1);
    $build['status'] = $this->fact($this->t('Status'), $this->formatter->status($entity), 2);

    $build['actions'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['lab-actions']],
      // no empty box once nothing can be done
      '#optional' => TRUE,
      '#weight' => 20,
    ];
    foreach ($this->listBuilder->getOperations($entity) as $key => $operation) {
      $build['actions'][$key] = [
        '#type' => 'link',
        '#title' => $operation['title'],
        '#url' => $operation['url'],
        '#attributes' => ['class' => ['button', 'button--small']],
      ];
    }
    // which buttons are shown depends on the clock
    $build['#cache']['max-age'] = 0;

    $build['history'] = [
      '#type' => 'details',
      '#title' => $this->t('History'),
      '#open' => TRUE,
      '#weight' => 30,
      'log' => $this->auditLog->table($this->auditLog->history((int) $entity->id())),
    ];
  }

  /**
   * Builds a labelled value that looks like the other fields.
   */
  protected function fact(\Stringable $label, array $value, int $weight): array {
    return [
      '#type' => 'item',
      '#title' => $label,
      '#weight' => $weight,
      '#wrapper_attributes' => ['class' => ['field--label-inline', 'lab-fact']],
      'value' => $value,
    ];
  }

}
