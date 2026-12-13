<?php

declare(strict_types=1);

namespace Drupal\lab_notify;

use Drupal\Component\Render\PlainTextOutput;
use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\lab_booking\ReservationFormatter;

/**
 * Writes the reservation e-mails in the recipient's language.
 */
class ReservationMail {

  use StringTranslationTrait;

  public function __construct(
    protected readonly ReservationFormatter $formatter,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly LanguageManagerInterface $languageManager,
    protected readonly EntityRepositoryInterface $entityRepository,
  ) {}

  /**
   * Fills in the subject and the body of a message, see hook_mail().
   *
   * @param string $key
   *   The mail key, one of NotificationRules::mails() or "reminder".
   * @param array $message
   *   The message to fill in.
   * @param array $params
   *   The reservation, the recipient's account, the actor's user ID and the
   *   note, as queued by the Notifier.
   */
  public function build(string $key, array &$message, array $params): void {
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $reservation */
    $reservation = $params['reservation'];
    $options = ['langcode' => $message['langcode']];
    // the names of the resource and its lab, as translated for the recipient
    [$resource, $lab] = array_map(
      fn($entity) => $entity ? $this->entityRepository->getTranslationFromContext($entity, $message['langcode']) : NULL,
      [$reservation->getResource(), $reservation->getLab()],
    );
    $args = [
      '@resource' => $resource?->label(),
      '@time' => $this->formatter->period($reservation),
      '@requester' => $reservation->getOwner()->getDisplayName(),
      '@actor' => $this->actorName((int) $params['actor'], $options),
    ];
    [$subject, $lead] = match ($key) {
      'new_request' => [
        $this->t('New reservation request: @resource', $args, $options),
        $this->t('@requester has requested a reservation that waits for your decision.', $args, $options),
      ],
      'changed_request' => [
        $this->t('Changed reservation request: @resource', $args, $options),
        $this->t('@requester has changed a reservation, so it waits for your decision again.', $args, $options),
      ],
      'auto_approved' => [
        $this->t('Reservation confirmed: @resource', $args, $options),
        $this->t('Your reservation is confirmed without waiting for a lab manager.', $args, $options),
      ],
      'approved' => [
        $this->t('Reservation approved: @resource', $args, $options),
        $this->t('@actor has approved your reservation.', $args, $options),
      ],
      'rejected' => [
        $this->t('Reservation rejected: @resource', $args, $options),
        $this->t('@actor has rejected your reservation.', $args, $options),
      ],
      'cancelled' => [
        $this->t('Reservation cancelled: @resource', $args, $options),
        $this->t('@actor has cancelled your reservation.', $args, $options),
      ],
      'resubmitted' => [
        $this->t('Reservation waits for approval again: @resource', $args, $options),
        $this->t('You changed your reservation, so a lab manager has to approve it again.', $args, $options),
      ],
      'reminder' => [
        $this->t('Reminder: @resource, @time', $args, $options),
        $this->t('Your reservation starts within 24 hours.', $args, $options),
      ],
      default => throw new \InvalidArgumentException(sprintf('Unknown mail key "%s".', $key)),
    };
    // a decision comes with a reason, an approval perhaps with a note
    $note_label = $key === 'approved' ? $this->t('Note', [], $options) : $this->t('Reason', [], $options);
    $facts = array_filter([
      (string) $this->t('Resource', [], $options) => $args['@resource'],
      (string) $this->t('Laboratory', [], $options) => $lab?->label(),
      (string) $this->t('Time', [], $options) => $args['@time'],
      (string) $this->t('Units', [], $options) => $reservation->getQuantity() > 1 ? $reservation->getQuantity() : NULL,
      (string) $this->t('Participants', [], $options) => $reservation->get('participants')->value,
      (string) $this->t('Purpose', [], $options) => $reservation->label(),
      (string) $note_label => $params['note'],
    ]);
    $lines = array_map(fn($label) => "$label: $facts[$label]", array_keys($facts));
    $url = $reservation->toUrl('canonical', [
      'absolute' => TRUE,
      'language' => $this->languageManager->getLanguage($message['langcode']),
    ]);

    $message['subject'] = PlainTextOutput::renderFromHtml((string) $subject);
    // one escaped part, which every mail plugin turns into the same plain text
    $message['body'][] = Markup::create(implode("\n\n", [
      $this->t('Hello @name,', ['@name' => $params['account']->getDisplayName()], $options),
      $lead,
      Html::escape(implode("\n", $lines)),
      $this->t('Open the reservation: @url', ['@url' => $url->toString()], $options),
    ]));
  }

  /**
   * Returns the name of the user who acted, or "System" for cron.
   */
  protected function actorName(int $uid, array $options): string {
    if (!$uid) {
      return (string) $this->t('System', [], $options);
    }
    return $this->entityTypeManager->getStorage('user')->load($uid)?->getDisplayName()
      ?? (string) $this->t('Deleted user', [], $options);
  }

}
