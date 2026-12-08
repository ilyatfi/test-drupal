<?php

declare(strict_types=1);

namespace Drupal\lab_notify;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\DestructableInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\Queue\QueueWorkerManagerInterface;
use Drupal\Core\Utility\Error;
use Drupal\lab_booking\Entity\ReservationInterface;
use Drupal\lab_booking\Event\ReservationEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Queues the e-mails about reservations and sends them after the response.
 *
 * The mails go into a database queue inside the transaction of the status
 * change (see ReservationWorkflow), so a change that is rolled back leaves
 * no mail behind. They are sent once the response is out; cron retries the
 * ones that failed.
 */
class Notifier implements EventSubscriberInterface, DestructableInterface {

  /**
   * The mail queue, also the ID of its worker plugin.
   */
  public const QUEUE = 'lab_notify_mail';

  /**
   * The key-value collection of sent reminders.
   */
  public const REMINDED = 'lab_notify.reminded';

  /**
   * Whether this request queued any mail.
   */
  protected bool $queued = FALSE;

  public function __construct(
    protected readonly QueueFactory $queueFactory,
    protected readonly QueueWorkerManagerInterface $queueWorkerManager,
    protected readonly EntityTypeManagerInterface $entityTypeManager,
    protected readonly KeyValueExpirableFactoryInterface $keyValueExpirable,
    protected readonly TimeInterface $time,
    #[Autowire(service: 'logger.channel.lab_notify')]
    protected readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [ReservationEvent::NAME => 'onReservation'];
  }

  /**
   * Queues the e-mails of a reservation event.
   */
  public function onReservation(ReservationEvent $event): void {
    $reservation = $event->reservation;
    $owner = (int) $reservation->getOwnerId();
    $actor = (int) $event->actor->id();
    foreach (NotificationRules::mails($event->action, $actor === $owner) as $key => $audience) {
      $recipients = $audience === NotificationRules::MANAGERS ? $reservation->getLab()?->getManagerIds() ?? [] : [$owner];
      foreach ($recipients as $uid) {
        $this->queue($key, $reservation, $uid, $actor, $event->note);
      }
    }
  }

  /**
   * Queues the reminders that are due; run by cron.
   *
   * @return int
   *   The number of queued reminders.
   */
  public function queueReminders(): int {
    $now = $this->time->getRequestTime();
    $storage = $this->entityTypeManager->getStorage('lab_reservation');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', ReservationInterface::APPROVED)
      ->condition('start', $now, '>')
      ->condition('start', $now + NotificationRules::REMINDER_AHEAD, '<=')
      ->execute();
    // the start each reminder was sent for, kept until the reservation ends
    $sent = $this->keyValueExpirable->get(self::REMINDED);
    $reminded = $sent->getMultiple($ids);
    $count = 0;
    /** @var \Drupal\lab_booking\Entity\ReservationInterface $reservation */
    foreach ($storage->loadMultiple($ids) as $id => $reservation) {
      $interval = $reservation->getInterval();
      if (NotificationRules::reminderDue($now, $interval->start, (int) $reservation->get('created')->value, $reminded[$id] ?? NULL)) {
        $this->queue('reminder', $reservation, (int) $reservation->getOwnerId());
        $sent->setWithExpire($id, $interval->start, $interval->end - $now);
        $count++;
      }
    }
    return $count;
  }

  /**
   * {@inheritdoc}
   *
   * Sends the queued mails; runs after the response has been sent.
   */
  public function destruct(): void {
    if (!$this->queued) {
      return;
    }
    $queue = $this->queueFactory->get(self::QUEUE);
    $worker = $this->queueWorkerManager->createInstance(self::QUEUE);
    while (is_object($item = $queue->claimItem())) {
      try {
        $worker->processItem($item->data);
        $queue->deleteItem($item);
      }
      catch (\Throwable $e) {
        // this one and the rest wait for cron
        $queue->releaseItem($item);
        Error::logException($this->logger, $e);
        return;
      }
    }
  }

  /**
   * Adds one e-mail to the queue.
   *
   * @param string $key
   *   The mail key, see ReservationMail::build().
   * @param \Drupal\lab_booking\Entity\ReservationInterface $reservation
   *   The reservation the mail is about.
   * @param int $uid
   *   The recipient.
   * @param int $actor
   *   Who caused the mail; 0 stands for the system.
   * @param string|null $note
   *   The note given with the action, if any.
   */
  protected function queue(string $key, ReservationInterface $reservation, int $uid, int $actor = 0, ?string $note = NULL): void {
    $this->queueFactory->get(self::QUEUE)->createItem([
      'key' => $key,
      'reservation' => (int) $reservation->id(),
      'to' => $uid,
      'actor' => $actor,
      'note' => $note,
    ]);
    $this->queued = TRUE;
  }

}
